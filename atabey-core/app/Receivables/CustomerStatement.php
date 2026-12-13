<?php

namespace App\Receivables;

use App\Models\Customer;
use App\Models\CustomerPaymentAllocation;
use App\Models\Sale;
use App\Numbering\DocumentType;
use Brick\Math\BigDecimal;

/**
 * What a customer was invoiced on credit, what they paid and what they still owe over a date
 * range (ATB-11.3).
 *
 * Sales are in pesos, so there is one running balance. A voided invoice or collection never
 * appears, and neither do cash sales (paid at the till). A collection is listed once per invoice
 * it paid, on the day it was made.
 */
final class CustomerStatement
{
    /**
     * @return array{opening: string, invoiced: string, paid: string, closing: string, lines: list<array<string, mixed>>}
     */
    public function for(Customer $customer, ?string $from, ?string $to): array
    {
        $from ??= '0000-01-01';
        $to ??= '9999-12-31';

        $balance = BigDecimal::zero();
        $opening = BigDecimal::zero();
        $invoiced = BigDecimal::zero();
        $paid = BigDecimal::zero();
        $lines = [];

        foreach ($this->events($customer) as $event) {
            $balance = $balance->plus($event['charge'])->minus($event['payment']);

            if ($event['date'] < $from) {
                $opening = $balance;
            } elseif ($event['date'] <= $to) {
                $invoiced = $invoiced->plus($event['charge']);
                $paid = $paid->plus($event['payment']);
                $lines[] = [
                    'date' => $event['date'],
                    'type' => $event['type'],
                    'document' => $event['document'],
                    'reference' => $event['reference'],
                    'charge' => (string) $event['charge']->toScale(2),
                    'payment' => (string) $event['payment']->toScale(2),
                    'balance' => (string) $balance->toScale(2),
                ];
            }
        }

        return [
            'opening' => (string) $opening->toScale(2),
            'invoiced' => (string) $invoiced->toScale(2),
            'paid' => (string) $paid->toScale(2),
            'closing' => (string) $opening->plus($invoiced)->minus($paid)->toScale(2),
            'lines' => $lines,
        ];
    }

    /**
     * Every credit invoice and collection of the customer in order of date.
     *
     * @return list<array{date: string, type: string, document: string, reference: string|null, charge: BigDecimal, payment: BigDecimal, order: int}>
     */
    private function events(Customer $customer): array
    {
        $events = [];

        $sales = Sale::query()->where('customer_id', $customer->id)->where('payment_type', 'credit')->whereNull('voided_at')->get();
        foreach ($sales as $sale) {
            $events[] = [
                'date' => $sale->sold_on->toDateString(),
                'type' => 'invoice',
                'document' => DocumentType::Invoice->reference($sale->number),
                'reference' => null,
                'charge' => BigDecimal::of($sale->total),
                'payment' => BigDecimal::zero(),
                'order' => 0,
            ];
        }

        $allocations = CustomerPaymentAllocation::query()
            ->whereHas('payment', fn ($q) => $q->where('customer_id', $customer->id)->whereNull('sale_id')->whereNull('voided_at'))
            ->with('payment')->get();
        foreach ($allocations as $allocation) {
            $events[] = [
                'date' => $allocation->payment->paid_on->toDateString(),
                'type' => 'payment',
                'document' => $allocation->payment->reference(),
                'reference' => $allocation->payment->reference,
                'charge' => BigDecimal::zero(),
                'payment' => BigDecimal::of($allocation->applied),
                'order' => 1,
            ];
        }

        // Invoices before collections of the same day, so a same-day collection never goes below zero.
        usort($events, fn (array $a, array $b): int => [$a['date'], $a['order']] <=> [$b['date'], $b['order']]);

        return $events;
    }
}

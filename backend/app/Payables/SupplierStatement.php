<?php

namespace App\Payables;

use App\Models\Payable;
use App\Models\Supplier;
use App\Models\SupplierPaymentAllocation;
use Brick\Math\BigDecimal;

/**
 * What a supplier was invoiced, what was paid and what is still owed over a date range (ATB-10.3).
 *
 * Debts stay in the currency of their invoice, so each currency has its own running balance. A
 * cancelled debt or a voided payment never appears. A payment is listed once per debt it paid,
 * on the day it was made.
 */
final class SupplierStatement
{
    /**
     * @return array{currencies: list<array{currency: string, opening: string, invoiced: string, paid: string, closing: string}>, lines: list<array<string, mixed>>}
     */
    public function for(Supplier $supplier, ?string $from, ?string $to): array
    {
        $events = $this->events($supplier);
        $from ??= '0000-01-01';
        $to ??= '9999-12-31';

        $running = [];
        $summary = [];
        $lines = [];
        foreach ($events as $event) {
            $currency = $event['currency'];
            $summary[$currency] ??= ['opening' => BigDecimal::zero(), 'invoiced' => BigDecimal::zero(), 'paid' => BigDecimal::zero()];
            $balance = $running[$currency] ?? BigDecimal::zero();
            $balance = $balance->plus($event['charge'])->minus($event['payment']);
            $running[$currency] = $balance;

            if ($event['date'] < $from) {
                $summary[$currency]['opening'] = $balance;
            } elseif ($event['date'] <= $to) {
                $summary[$currency]['invoiced'] = $summary[$currency]['invoiced']->plus($event['charge']);
                $summary[$currency]['paid'] = $summary[$currency]['paid']->plus($event['payment']);
                $lines[] = [
                    'date' => $event['date'],
                    'type' => $event['type'],
                    'document' => $event['document'],
                    'reference' => $event['reference'],
                    'currency' => $currency,
                    'charge' => (string) $event['charge']->toScale(2),
                    'payment' => (string) $event['payment']->toScale(2),
                    'balance' => (string) $balance->toScale(2),
                ];
            }
        }

        $currencies = [];
        foreach ($summary as $currency => $row) {
            $currencies[] = [
                'currency' => $currency,
                'opening' => (string) $row['opening']->toScale(2),
                'invoiced' => (string) $row['invoiced']->toScale(2),
                'paid' => (string) $row['paid']->toScale(2),
                'closing' => (string) $row['opening']->plus($row['invoiced'])->minus($row['paid'])->toScale(2),
            ];
        }

        return ['currencies' => $currencies, 'lines' => $lines];
    }

    /**
     * Every invoice and payment of the supplier in order of date.
     *
     * @return list<array{date: string, type: string, document: string|null, reference: string|null, currency: string, charge: BigDecimal, payment: BigDecimal, order: int}>
     */
    private function events(Supplier $supplier): array
    {
        $events = [];

        $payables = Payable::query()->where('supplier_id', $supplier->id)
            ->where('status', '!=', PayableStatus::Voided->value)->with('source')->get();
        foreach ($payables as $payable) {
            $events[] = [
                'date' => $payable->issued_on->toDateString(),
                'type' => 'invoice',
                'document' => $payable->source->reference(),
                'reference' => $payable->source->supplierDocument(),
                'currency' => $payable->currency,
                'charge' => BigDecimal::of($payable->amount),
                'payment' => BigDecimal::zero(),
                'order' => 0,
            ];
        }

        $allocations = SupplierPaymentAllocation::query()
            ->whereHas('payment', fn ($q) => $q->where('supplier_id', $supplier->id)->whereNull('voided_at'))
            ->with(['payment', 'payable'])->get();
        foreach ($allocations as $allocation) {
            $events[] = [
                'date' => $allocation->payment->paid_on->toDateString(),
                'type' => 'payment',
                'document' => $allocation->payment->reference(),
                'reference' => $allocation->payment->reference,
                'currency' => $allocation->payable->currency,
                'charge' => BigDecimal::zero(),
                'payment' => BigDecimal::of($allocation->applied),
                'order' => 1,
            ];
        }

        // Invoices before payments of the same day, so a same-day payment never goes below zero.
        usort($events, fn (array $a, array $b): int => [$a['date'], $a['order']] <=> [$b['date'], $b['order']]);

        return $events;
    }
}

<?php

namespace App\Sales;

use App\Accounting\SalePoster;
use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnLine;
use App\Models\Project;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Money\Scale;
use App\Numbering\DocumentNumbering;
use App\Numbering\DocumentType;
use App\Payments\PaymentMethod;
use App\Stock\MovementType;
use App\Stock\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records the goods a customer brings back from a sale, whole or in part (ATB-8.4). Each returned
 * quantity goes back into the batches the line took it from, last taken first, and is worth the
 * same share of the line's price, ITBIS and cost. What the customer gets back first takes down
 * what is still owed on the sale; the rest is handed back in money. The sale is not touched, so
 * its invoice stays what was issued.
 */
final class ReturnProcessor
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumbering $numbering,
        private readonly SalePoster $books,
    ) {}

    /**
     * @param  array{returned_on: string, reason: string, refund_method?: string|null, lines: list<array{sale_line_id: int, quantity: string|int|float}>}  $data  The validated request
     */
    public function process(Project $project, Sale $sale, ?int $userId, array $data): CustomerReturn
    {
        return DB::transaction(function () use ($project, $sale, $userId, $data): CustomerReturn {
            // Lock the sale so two returns of the same goods at once cannot both go through.
            $locked = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->isVoided(), 409, __('sales.return_voided'));
            if ($data['returned_on'] < $locked->sold_on->toDateString()) {
                throw ValidationException::withMessages(['returned_on' => __('sales.return_before_sale')]);
            }

            $locked->load('lines.product', 'lines.batches.batch', 'lines.batches.location');
            $return = new CustomerReturn([
                'sale_id' => $locked->id, 'customer_id' => $locked->customer_id, 'returned_on' => $data['returned_on'], 'reason' => trim($data['reason']),
                'number' => $this->numbering->next($project, DocumentType::SaleReturn),
            ]);
            $return->created_by = $userId;
            $return->forceFill(['subtotal' => '0', 'itbis_total' => '0', 'total' => '0', 'cost_total' => '0', 'balance_applied' => '0', 'refunded' => '0'])->save();

            $totals = ['net' => BigDecimal::zero(), 'itbis' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];
            $given = 0;
            foreach ($data['lines'] as $index => $input) {
                $quantity = BigDecimal::of((string) $input['quantity']);
                if (! $quantity->isPositive()) {
                    continue;
                }
                $given++;
                $line = $locked->lines->firstWhere('id', (int) $input['sale_line_id']);
                if (! $line instanceof SaleLine) {
                    throw ValidationException::withMessages(["lines.{$index}.sale_line_id" => __('sales.return_line')]);
                }
                $worth = $this->returnLine($return, $line, $quantity, $index, $userId, $data['reason']);
                $totals['net'] = $totals['net']->plus($worth['net']);
                $totals['itbis'] = $totals['itbis']->plus($worth['itbis']);
                $totals['cost'] = $totals['cost']->plus($worth['cost']);
            }
            if ($given === 0) {
                throw ValidationException::withMessages(['lines' => __('sales.return_nothing')]);
            }

            $this->settle($return, $locked, $totals, $data['refund_method'] ?? null);
            $this->books->postReturn($return->refresh(), $userId);

            return $return->refresh()->load('lines.saleLine.product', 'lines.saleLine.packaging');
        });
    }

    /**
     * Puts one line back: stock into its batches and the line of the return.
     *
     * @return array{net: BigDecimal, itbis: BigDecimal, cost: BigDecimal}
     */
    private function returnLine(CustomerReturn $return, SaleLine $line, BigDecimal $quantity, int $index, ?int $userId, string $reason): array
    {
        $before = $this->alreadyReturned($line);
        $remaining = BigDecimal::of($line->quantity)->minus($before['quantity']);
        if ($quantity->isGreaterThan($remaining)) {
            throw ValidationException::withMessages(["lines.{$index}.quantity" => __('sales.return_too_much', [
                'product' => $line->product->name, 'remaining' => (string) $remaining->toScale(Scale::QUANTITY),
            ])]);
        }

        // The last of a line takes what is left of it, so the shares always add up to the line.
        $all = $quantity->isEqualTo($remaining);
        $share = $all ? null : $quantity->dividedBy($line->quantity, 12, RoundingMode::HalfUp);
        $base = $all ? BigDecimal::of($line->base_quantity)->minus($before['base']) : $this->scaled($line->base_quantity, $share, Scale::QUANTITY);
        $amounts = [
            'net_amount' => $all ? BigDecimal::of($line->net_amount)->minus($before['net']) : $this->scaled($line->net_amount, $share, Scale::TOTAL),
            'itbis_amount' => $all ? BigDecimal::of($line->itbis_amount)->minus($before['itbis']) : $this->scaled($line->itbis_amount, $share, Scale::TOTAL),
        ];

        $cost = $this->putBack($line, $base, $userId, $reason);

        $return->lines()->save((new CustomerReturnLine)->forceFill([
            'sale_line_id' => $line->id, 'quantity' => (string) $quantity, 'base_quantity' => (string) $base,
            'net_amount' => (string) $amounts['net_amount'], 'itbis_amount' => (string) $amounts['itbis_amount'],
            'total' => (string) $amounts['net_amount']->plus($amounts['itbis_amount']), 'cost' => (string) $cost,
        ]));

        return ['net' => $amounts['net_amount'], 'itbis' => $amounts['itbis_amount'], 'cost' => $cost];
    }

    /**
     * Gives `$base` units back to the batches of the line, last taken first, each up to what it
     * gave. Returns what they cost.
     */
    private function putBack(SaleLine $line, BigDecimal $base, ?int $userId, string $reason): BigDecimal
    {
        $left = $base;
        $cost = BigDecimal::zero();
        foreach ($line->batches->reverse() as $taken) {
            if ($left->isZero()) {
                break;
            }
            $room = BigDecimal::of($taken->quantity)->minus($taken->returned_quantity);
            if (! $room->isPositive()) {
                continue;
            }
            $back = $left->isLessThan($room) ? $left : $room;
            $this->ledger->move($taken->batch, $taken->location, MovementType::CustomerReturn, (string) $back, $line->sale, $userId, $reason);
            $taken->forceFill(['returned_quantity' => (string) BigDecimal::of($taken->returned_quantity)->plus($back)])->save();
            $cost = $cost->plus($back->multipliedBy($taken->unit_cost));
            $left = $left->minus($back);
        }

        return $cost->toScale(Scale::TOTAL, RoundingMode::HalfUp);
    }

    /**
     * Takes the total off what the customer still owes on the sale, as far as it goes; the rest is
     * handed back in money.
     *
     * @param  array{net: BigDecimal, itbis: BigDecimal, cost: BigDecimal}  $totals
     */
    private function settle(CustomerReturn $return, Sale $sale, array $totals, ?string $method): void
    {
        $total = $totals['net']->plus($totals['itbis']);
        $owed = $sale->payment_type === 'credit' ? BigDecimal::of($sale->total)->minus($sale->amount_paid) : BigDecimal::zero();
        $applied = $owed->isPositive() ? ($total->isLessThan($owed) ? $total : $owed) : BigDecimal::zero();
        $refund = $total->minus($applied);
        if ($refund->isPositive() && $method === null) {
            throw ValidationException::withMessages(['refund_method' => __('sales.refund_needs_method')]);
        }
        if ($applied->isPositive()) {
            $sale->forceFill(['amount_paid' => (string) BigDecimal::of($sale->amount_paid)->plus($applied)->toScale(Scale::TOTAL)])->save();
        }

        $return->forceFill([
            'subtotal' => (string) $totals['net']->toScale(Scale::TOTAL), 'itbis_total' => (string) $totals['itbis']->toScale(Scale::TOTAL),
            'total' => (string) $total->toScale(Scale::TOTAL), 'cost_total' => (string) $totals['cost']->toScale(Scale::TOTAL),
            'balance_applied' => (string) $applied->toScale(Scale::TOTAL), 'refunded' => (string) $refund->toScale(Scale::TOTAL),
            'refund_method' => $refund->isPositive() ? PaymentMethod::from((string) $method)->value : null,
        ])->save();
    }

    /**
     * What earlier returns already took of a line.
     *
     * @return array{quantity: BigDecimal, base: BigDecimal, net: BigDecimal, itbis: BigDecimal}
     */
    private function alreadyReturned(SaleLine $line): array
    {
        $row = CustomerReturnLine::query()->where('sale_line_id', $line->id)
            ->selectRaw('COALESCE(SUM(quantity), 0) as q, COALESCE(SUM(base_quantity), 0) as b, COALESCE(SUM(net_amount), 0) as n, COALESCE(SUM(itbis_amount), 0) as i')->first();

        return [
            'quantity' => BigDecimal::of((string) ($row->q ?? '0')), 'base' => BigDecimal::of((string) ($row->b ?? '0')),
            'net' => BigDecimal::of((string) ($row->n ?? '0')), 'itbis' => BigDecimal::of((string) ($row->i ?? '0')),
        ];
    }

    private function scaled(string $amount, BigDecimal $share, int $scale): BigDecimal
    {
        return BigDecimal::of($amount)->multipliedBy($share)->toScale($scale, RoundingMode::HalfUp);
    }
}

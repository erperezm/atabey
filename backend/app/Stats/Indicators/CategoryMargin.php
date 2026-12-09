<?php

namespace App\Stats\Indicators;

use App\Stats\Period;
use App\Stats\ProfitFigures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Indicator 20: margin per category and its trend (ATB-14.7). Margin is the profit as a percent of
 * the amount sold (without ITBIS); each row gives it for a category in the period, in the period
 * before, and the change in points. The value is the margin of everything sold. Decision it
 * supports: which lines to grow or cut.
 */
final class CategoryMargin extends RowsIndicator
{
    public function __construct(private readonly ProfitFigures $figures) {}

    public function key(): string
    {
        return 'category_margin';
    }

    public function format(): string
    {
        return 'percent';
    }

    public function higherIsBetter(): ?bool
    {
        return true;
    }

    protected function columns(): array
    {
        return [
            ['key' => 'category', 'format' => 'text'], ['key' => 'net', 'format' => 'money'], ['key' => 'margin', 'format' => 'percent'],
            ['key' => 'previous_margin', 'format' => 'percent'], ['key' => 'change_points', 'format' => 'percent'],
        ];
    }

    protected function compute(Period $period): array
    {
        $now = $this->figures->byCategory($period);
        $before = $this->figures->byCategory($period->previous());

        $rows = [];
        $net = BigDecimal::zero();
        $cost = BigDecimal::zero();
        foreach ($now as $id => $row) {
            $net = $net->plus($row['net']);
            $cost = $cost->plus($row['cost']);
            $margin = $this->margin($row['net'], $row['cost']);
            $previous = isset($before[$id]) ? $this->margin($before[$id]['net'], $before[$id]['cost']) : null;
            $rows[] = [
                'category' => $row['name'], 'net' => (string) BigDecimal::of($row['net'])->toScale(2, RoundingMode::HalfUp),
                'margin' => $margin?->__toString(), 'previous_margin' => $previous?->__toString(),
                'change_points' => $margin !== null && $previous !== null ? (string) $margin->minus($previous) : null,
            ];
        }
        usort($rows, fn (array $a, array $b): int => BigDecimal::of($b['net'])->compareTo($a['net']));

        return ['value' => (string) ($this->margin((string) $net, (string) $cost) ?? BigDecimal::zero()->toScale(2)), 'rows' => $rows];
    }

    /** Profit as a percent of what was sold; null when nothing was sold. */
    private function margin(string $net, string $cost): ?BigDecimal
    {
        $net = BigDecimal::of($net);

        return $net->isPositive() ? $net->minus($cost)->multipliedBy(100)->dividedBy($net, 2, RoundingMode::HalfUp) : null;
    }
}

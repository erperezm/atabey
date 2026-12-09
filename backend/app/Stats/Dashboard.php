<?php

namespace App\Stats;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Builds the dashboard of one category for a period and the one before it (ATB-14.2): each
 * indicator with its value, the previous value and the change between them.
 */
class Dashboard
{
    public function __construct(private readonly AlertRules $alerts) {}

    /** The statistics categories, each with its permission `stats.<category>.view`. */
    public const CATEGORIES = ['sales', 'purchases', 'inventory', 'finance'];

    /**
     * @return array{category: string, period: array{from: string, to: string, days: int}, previous: array{from: string, to: string, days: int}, indicators: list<array<string, mixed>>}
     */
    public function build(string $category, Period $period): array
    {
        $previous = $period->previous();
        $indicators = [];
        foreach ($this->indicators($category) as $indicator) {
            $value = $indicator->value($period);
            $before = $indicator->value($previous);
            $indicators[] = [
                'key' => $indicator->key(),
                'format' => $indicator->format(),
                'higher_is_better' => $indicator->higherIsBetter(),
                'has_detail' => $indicator instanceof DetailedIndicator,
                'alert' => $this->alerts->raised($indicator->key(), $value),
                'value' => $value,
                'previous' => $before,
                'change' => $this->change($value, $before),
            ];
        }

        return ['category' => $category, 'period' => $period->toArray(), 'previous' => $previous->toArray(), 'indicators' => $indicators];
    }

    /** The indicator with a key, when it is one of the category. */
    public function find(string $category, string $key): ?Indicator
    {
        foreach ($this->indicators($category) as $indicator) {
            if ($indicator->key() === $key) {
                return $indicator;
            }
        }

        return null;
    }

    /**
     * The indicators of a category, as listed in the configuration.
     *
     * @return list<Indicator>
     */
    public function indicators(string $category): array
    {
        /** @var list<class-string<Indicator>> $classes */
        $classes = config("stats.indicators.{$category}", []);

        return array_map(fn (string $class): Indicator => app($class), $classes);
    }

    /** The change in percent of the value over the previous one; null when there is nothing to compare with. */
    private function change(string $value, string $previous): ?string
    {
        $before = BigDecimal::of($previous);
        if ($before->isZero()) {
            return null;
        }

        return BigDecimal::of($value)->minus($before)->multipliedBy(100)
            ->dividedBy($before->abs(), 1, RoundingMode::HalfUp)->__toString();
    }
}

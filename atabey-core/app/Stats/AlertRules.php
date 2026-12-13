<?php

namespace App\Stats;

use Brick\Math\BigDecimal;

/**
 * Tells when an indicator is a problem (ATB-14.8): the rule of each one is in `config/stats.php`,
 * a threshold above or below which its value is a red alert. Indicators without a rule never alert.
 */
class AlertRules
{
    /** Whether the value of an indicator is an alert. */
    public function raised(string $key, string $value): bool
    {
        /** @var array{when: string, threshold: string}|null $rule */
        $rule = config("stats.alerts.{$key}");
        if ($rule === null) {
            return false;
        }
        $number = BigDecimal::of($value);

        return $rule['when'] === 'below' ? $number->isLessThan($rule['threshold']) : $number->isGreaterThan($rule['threshold']);
    }
}

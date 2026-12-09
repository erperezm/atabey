<?php

namespace App\Stats;

/**
 * One number of the dashboard (ATB-14.2). Each indicator of E14 implements this and is listed in
 * `config/stats.php` under its category; the dashboard asks it for a period and for the one before.
 */
interface Indicator
{
    /** Stable key, also the key of its text in the app: `stats.indicators.<key>`. */
    public function key(): string;

    /** How the number is shown: `money`, `number` or `percent`. */
    public function format(): string;

    /** Whether a higher number is good news (`true`), bad news (`false`), or neither (`null`). */
    public function higherIsBetter(): ?bool;

    /** The value for the period of the current project, as a decimal string. */
    public function value(Period $period): string;
}

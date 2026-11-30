<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Carbon;

/**
 * Reads a `?month=YYYY-MM` query value, never past the current month.
 */
trait ReadsMonth
{
    private const MONTH_NAMES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    private function month(mixed $value): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }

        $month = Carbon::createFromFormat('Y-m-d', $value.'-01')?->startOfDay();

        return $month !== null && $month->lte(Carbon::today()) ? $month : null;
    }

    private function monthLabel(Carbon $month): string
    {
        return self::MONTH_NAMES[$month->month - 1].' '.$month->year;
    }
}

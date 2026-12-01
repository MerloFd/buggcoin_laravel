<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The month's spending limit: a fixed amount, independent of income.
 *
 * @property int $id
 * @property string $month YYYY-MM
 * @property int $limit_cents
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['month', 'limit_cents'])]
class Budget extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['limit_cents' => 'integer'];
    }

    public static function limitFor(Carbon $month): ?int
    {
        return self::query()->where('month', $month->format('Y-m'))->value('limit_cents');
    }
}

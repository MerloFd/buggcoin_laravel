<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reconciliation suggestion waiting for the owner's answer.
 *
 * @property int $id
 * @property string $kind duplicate | transfer
 * @property int $transaction_a_id duplicate: the manual entry; transfer: the outgoing one
 * @property int $transaction_b_id duplicate: the bank one; transfer: the incoming one
 * @property string $status pending | accepted | rejected
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Transaction|null $transactionA
 * @property-read Transaction|null $transactionB
 */
#[Fillable(['kind', 'transaction_a_id', 'transaction_b_id', 'status', 'decided_at'])]
class Reconciliation extends Model
{
    public const DUPLICATE = 'duplicate';

    public const TRANSFER = 'transfer';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transactionA(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_a_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transactionB(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_b_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }
}

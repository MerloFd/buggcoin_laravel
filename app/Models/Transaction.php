<?php

namespace App\Models;

use App\Actions\SuggestReconciliations;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Enums\TransactionStatus;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every money movement, from Pluggy or typed by hand.
 *
 * @property int $id
 * @property int $account_id
 * @property TransactionSource $source
 * @property string|null $pluggy_transaction_id
 * @property Direction $direction
 * @property int $amount_cents Always positive; the sign is `direction`. Foreign purchases: charged in BRL.
 * @property int|null $original_amount_cents Foreign purchases: the amount in original_currency.
 * @property string|null $original_currency
 * @property Carbon $occurred_on
 * @property string $description
 * @property string|null $category
 * @property string|null $operation_type Pluggy operationType (PIX, PAGAMENTO_FATURA, ESTORNO…)
 * @property TransactionStatus $status
 * @property int|null $installment_number
 * @property int|null $installment_total
 * @property bool $is_transfer Confirmed transfer between own accounts.
 * @property int|null $merged_into_id Confirmed duplicate: the bank transaction this manual entry is.
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Account $account
 */
#[Fillable([
    'account_id',
    'source',
    'pluggy_transaction_id',
    'direction',
    'amount_cents',
    'original_amount_cents',
    'original_currency',
    'occurred_on',
    'description',
    'category',
    'operation_type',
    'status',
    'installment_number',
    'installment_total',
    'is_transfer',
    'merged_into_id',
])]
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    /** Categories (pt-BR and en) used for money moving between own accounts. */
    public const TRANSFER_CATEGORIES = ['transferências', 'transferência', 'transfer', 'transfers', 'credit card payment'];

    /**
     * Card bill payments and transfers between own accounts: neither spending nor
     * income. Pluggy's operationType wins; the category is the fallback, since it
     * may come empty on Meu Pluggy; a transfer the owner confirmed counts too.
     */
    public function movesOwnMoney(): bool
    {
        return $this->is_transfer
            || $this->operation_type === 'PAGAMENTO_FATURA'
            || in_array(mb_strtolower((string) $this->category), self::TRANSFER_CATEGORIES, true);
    }

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'posted',
        'is_transfer' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => TransactionSource::class,
            'direction' => Direction::class,
            'status' => TransactionStatus::class,
            'installment_number' => 'integer',
            'installment_total' => 'integer',
            'is_transfer' => 'boolean',
            'amount_cents' => 'integer',
            'original_amount_cents' => 'integer',
            'occurred_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // A confirmed duplicate lives on as the bank transaction: the manual copy is out
        // of every list and total.
        static::addGlobalScope('not_merged', fn (Builder $query) => $query->whereNull('merged_into_id'));

        // "Dispara quando entra uma transação nova de qualquer origem" (data model doc);
        // an edited manual entry is looked at again.
        static::created(fn (Transaction $t) => app(SuggestReconciliations::class)->handle($t));
        static::updated(function (Transaction $t): void {
            if ($t->wasChanged(['amount_cents', 'occurred_on', 'direction'])) {
                app(SuggestReconciliations::class)->handle($t);
            }
        });
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Transactions that happened in the given month (default: the current one).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInMonth(Builder $query, ?Carbon $month = null): Builder
    {
        $month ??= Carbon::now();

        // whereDate: compares the day only, the same on MySQL and SQLite.
        return $query->whereDate('occurred_on', '>=', $month->copy()->startOfMonth()->toDateString())
            ->whereDate('occurred_on', '<=', $month->copy()->endOfMonth()->toDateString());
    }
}

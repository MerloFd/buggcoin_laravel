<?php

namespace App\Services\Pluggy;

use App\Enums\Direction;
use App\Enums\TransactionStatus;

/**
 * Turns a Pluggy transaction (GET /v2/transactions) into transaction attributes.
 *
 * - `type` DEBIT → out, CREDIT → in (Pluggy already normalizes credit cards).
 * - Amounts become positive integer cents.
 * - Foreign currency: amount_cents comes from `amountInAccountCurrency`.
 * - `date` keeps the bank's calendar day (first 10 characters), no timezone shift.
 */
class PluggyTransactionMapper
{
    private const ACCOUNT_CURRENCY = 'BRL';

    /**
     * Null when the transaction cannot be stored safely.
     *
     * @param  array<string, mixed>  $transaction
     * @return array{direction: Direction, amount_cents: int, original_amount_cents: int|null, original_currency: string|null, occurred_on: string, description: string, pluggy_category: string|null, status: TransactionStatus}|null
     */
    public function map(array $transaction): ?array
    {
        $direction = match ($transaction['type'] ?? null) {
            'DEBIT' => Direction::Out,
            'CREDIT' => Direction::In,
            default => null,
        };
        $status = match ($transaction['status'] ?? 'POSTED') {
            'PENDING' => TransactionStatus::Pending,
            default => TransactionStatus::Posted,
        };
        $date = $transaction['date'] ?? null;
        $amount = $transaction['amount'] ?? null;
        $currency = $transaction['currencyCode'] ?? self::ACCOUNT_CURRENCY;

        if ($direction === null || ! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}/', $date) !== 1 || ! is_numeric($amount)) {
            return null;
        }

        $original = null;

        if ($currency !== self::ACCOUNT_CURRENCY) {
            $converted = $transaction['amountInAccountCurrency'] ?? null;

            // Never sum dollars as reais.
            if (! is_numeric($converted) || ! is_string($currency)) {
                return null;
            }

            $original = ['cents' => $this->cents($amount), 'currency' => $currency];
            $amount = $converted;
        }

        $description = $transaction['description'] ?? null;
        $category = $transaction['category'] ?? null;

        return [
            'direction' => $direction,
            'amount_cents' => $this->cents($amount),
            'original_amount_cents' => $original['cents'] ?? null,
            'original_currency' => $original['currency'] ?? null,
            'occurred_on' => substr($date, 0, 10),
            'description' => is_string($description) && $description !== '' ? $description : 'Sem descrição',
            'pluggy_category' => is_string($category) && $category !== '' ? $category : null,
            'status' => $status,
        ];
    }

    private function cents(int|float|string $amount): int
    {
        return (int) round(abs((float) $amount) * 100);
    }
}

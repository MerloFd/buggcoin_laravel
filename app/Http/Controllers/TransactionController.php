<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Enums\TransactionSource;
use App\Models\BankConnection;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    private const MONTHS = ['JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];

    private const MONTH_NAMES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function index(Request $request): Response
    {
        $currentMonth = Carbon::today()->startOfMonth();
        $month = $this->month($request->query('month')) ?? $currentMonth;
        $source = in_array($request->query('source'), ['pluggy', 'manual'], true) ? $request->query('source') : 'all';

        $transactions = Transaction::query()
            ->inMonth($month)
            ->when($source !== 'all', fn ($query) => $query->where('source', $source))
            ->with('account.bankConnection')
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('transactions/Index', [
            'month' => $month->format('Y-m'),
            'monthLabel' => self::MONTH_NAMES[$month->month - 1].' '.$month->year,
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            // No future months: there is nothing settled to show there yet.
            'nextMonth' => $month->lt($currentMonth) ? $month->copy()->addMonth()->format('Y-m') : null,
            'source' => $source,
            'hasConnections' => BankConnection::query()->exists(),
            'days' => $transactions
                ->groupBy(fn (Transaction $transaction): string => $transaction->occurred_on->toDateString())
                ->map(fn ($items, string $date): array => [
                    'date' => $date,
                    'label' => $this->dayLabel(Carbon::parse($date)),
                    'items' => $items->map(fn (Transaction $transaction): array => $this->item($transaction))->values(),
                ])
                ->values(),
        ]);
    }

    private function month(mixed $value): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }

        $month = Carbon::createFromFormat('Y-m-d', $value.'-01')?->startOfDay();

        // Never past the current month.
        return $month !== null && $month->lte(Carbon::today()) ? $month : null;
    }

    private function dayLabel(Carbon $day): string
    {
        $date = $day->day.' '.self::MONTHS[$day->month - 1];

        return match (true) {
            $day->isToday() => 'HOJE · '.$date,
            $day->isYesterday() => 'ONTEM · '.$date,
            default => $date,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Transaction $transaction): array
    {
        $connection = $transaction->account->bankConnection;
        $isManual = $transaction->source === TransactionSource::Manual;

        return [
            'id' => $transaction->id,
            'description' => $transaction->description,
            'category' => $transaction->pluggy_category,
            'origin' => $isManual ? 'Manual' : ($connection->connector_name ?? 'Banco'),
            'accountType' => $transaction->account->type === AccountType::Manual ? null : $transaction->account->type->label(),
            'initials' => $isManual ? null : $this->initials($connection->connector_name ?? 'B'),
            'source' => $transaction->source->value,
            'direction' => $transaction->direction->value,
            'status' => $transaction->status->value,
            'amountCents' => $transaction->amount_cents,
            'original' => $transaction->original_currency !== null
                ? ['cents' => $transaction->original_amount_cents, 'currency' => $transaction->original_currency]
                : null,
        ];
    }

    private function initials(string $name): string
    {
        // "Banco 1" → "B1", "Banco Alfa" → "BA".
        $words = preg_split('/\s+/', trim($name)) ?: [$name];

        return mb_strtoupper(mb_substr(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), $words)), 0, 2));
    }
}

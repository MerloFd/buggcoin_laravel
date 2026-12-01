<?php

namespace App\Services\Pluggy;

use Illuminate\Support\Carbon;

/**
 * Simulated Pluggy for demos and local development (PLUGGY_FAKE=true, never in
 * production). Returns two fictional banks with realistic transactions dated
 * relative to today, in the same shape as the real API, so the real sync runs on it.
 */
class FakePluggyClient extends PluggyClient
{
    public const ITEM_ALFA = 'a1f0a1f0-0000-4000-8000-000000000001';

    public const ITEM_BETA = 'b2e0b2e0-0000-4000-8000-000000000002';

    private const ACCOUNTS = [
        self::ITEM_ALFA => [
            ['id' => 'fake-alfa-checking', 'type' => 'BANK', 'subtype' => 'CHECKING_ACCOUNT', 'name' => 'Conta Corrente', 'balance' => 4823.17],
            ['id' => 'fake-alfa-card', 'type' => 'CREDIT', 'subtype' => 'CREDIT_CARD', 'name' => 'Cartão Alfa Platinum', 'balance' => 1876.42, 'creditData' => ['creditLimit' => 8000]],
            ['id' => 'fake-alfa-savings', 'type' => 'BANK', 'subtype' => 'SAVINGS_ACCOUNT', 'name' => 'Poupança', 'balance' => 12000],
        ],
        self::ITEM_BETA => [
            ['id' => 'fake-beta-checking', 'type' => 'BANK', 'subtype' => 'CHECKING_ACCOUNT', 'name' => 'Conta Beta', 'balance' => 912.55],
        ],
    ];

    /**
     * Recurring entries: [day of month, description, category, amount, type, operationType?].
     */
    private const MONTHLY = [
        'fake-alfa-checking' => [
            [5, 'Salário', 'Salário', 7850.00, 'CREDIT'],
            [8, 'Aluguel', 'Moradia', 2200.00, 'DEBIT'],
            [12, 'Conta de luz', 'Moradia', 187.43, 'DEBIT'],
            [15, 'Internet fibra', 'Serviços', 119.90, 'DEBIT'],
            // No category, like on Meu Pluggy without the Pro plan: only operationType tells.
            [20, 'Pagamento de fatura', null, 1650.00, 'DEBIT', 'PAGAMENTO_FATURA'],
        ],
        'fake-alfa-card' => [
            [3, 'Netflix', 'Assinaturas', 55.90, 'DEBIT'],
            [7, 'Spotify', 'Assinaturas', 21.90, 'DEBIT'],
            [20, 'Pagamento recebido', null, 1650.00, 'CREDIT', 'PAGAMENTO_FATURA'],
        ],
        'fake-beta-checking' => [
            [10, 'Academia', 'Saúde', 109.90, 'DEBIT'],
            [25, 'Pix recebido · Freelance', 'Renda extra', 1200.00, 'CREDIT'],
        ],
    ];

    /**
     * Day-to-day spending drawn at random (fixed seed): [description, category, min, max].
     */
    private const DAILY = [
        'fake-alfa-card' => [
            ['iFood', 'Alimentação', 28, 89],
            ['Uber', 'Transporte', 14, 42],
            ['Mercado Pão de Açúcar', 'Mercado', 85, 340],
            ['Posto Shell', 'Transporte', 120, 230],
            ['Drogasil', 'Saúde', 18, 96],
            ['Restaurante Coco Bambu', 'Alimentação', 120, 260],
            ['Amazon', 'Compras', 49, 189],
            ['Padaria Real', 'Alimentação', 9, 34],
        ],
        'fake-beta-checking' => [
            ['Mercado Dia', 'Mercado', 32, 140],
            // A Pix to someone else is spending, not a transfer between own accounts.
            ['Pix enviado · Ana', 'Pix', 30, 150],
            ['Café da esquina', 'Alimentação', 8, 22],
        ],
    ];

    private const WINDOW_DAYS = 75;

    /**
     * Card purchases in installments: [description, category, installment amount, total, months ago, day of month].
     */
    /** This plan also gets its next installments ahead of time, as PENDING. */
    private const FUTURE_INSTALLMENTS_OF = 'iPhone 16';

    private const INSTALLMENT_PLANS = [
        ['Notebook Dell', 'Compras', 389.90, 10, 3, 12],
        ['Geladeira Brastemp', 'Moradia', 249.00, 12, 5, 3],
        ['iPhone 16', 'Compras', 899.00, 6, 1, 22],
    ];

    public function item(string $itemId): array
    {
        $names = [self::ITEM_ALFA => 'Banco Alfa', self::ITEM_BETA => 'Banco Beta'];

        if (! isset($names[$itemId])) {
            throw new PluggyException('Pluggy request failed with status 404.', 404, 'ITEM_NOT_FOUND');
        }

        return [
            'id' => $itemId,
            'status' => 'UPDATED',
            'connector' => ['id' => 0, 'name' => $names[$itemId], 'imageUrl' => null],
            // Beta's authorization ends soon, to show the warning on the Banks screen.
            'consentExpiresAt' => Carbon::today()->addDays($itemId === self::ITEM_BETA ? 20 : 300)->toIso8601ZuluString(),
        ];
    }

    public function accounts(string $itemId): array
    {
        // The open card bill is due on the next 10th.
        $due = Carbon::today()->day < 10 ? Carbon::today()->setDay(10) : Carbon::today()->addMonthNoOverflow()->setDay(10);

        return array_values(array_map(
            function (array $account) use ($itemId, $due): array {
                if (isset($account['creditData'])) {
                    $account['creditData']['balanceDueDate'] = $due->toDateString();
                }

                return $account + ['itemId' => $itemId, 'currencyCode' => 'BRL'];
            },
            self::ACCOUNTS[$itemId] ?? [],
        ));
    }

    public function transactions(string $accountId, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $today = Carbon::today();
        $transactions = [];

        for ($daysAgo = self::WINDOW_DAYS; $daysAgo >= 0; $daysAgo--) {
            $day = $today->copy()->subDays($daysAgo);

            foreach (self::MONTHLY[$accountId] ?? [] as $entry) {
                [$dayOfMonth, $description, $category, $amount, $type] = $entry;

                if ($day->day === $dayOfMonth) {
                    $transactions[] = $this->transaction($accountId, $day, $description, $category, $amount, $type, operationType: $entry[5] ?? null);
                }
            }
        }

        mt_srand(crc32($accountId));

        foreach (self::DAILY[$accountId] ?? [] as $index => [$description, $category, $min, $max]) {
            for ($daysAgo = self::WINDOW_DAYS; $daysAgo >= 0; $daysAgo--) {
                // About one purchase a week per place: a realistic month that ends positive.
                if (mt_rand(1, 100) > 14) {
                    continue;
                }

                $amount = mt_rand($min * 100, $max * 100) / 100;
                $transactions[] = $this->transaction($accountId, $today->copy()->subDays($daysAgo), $description, $category, $amount, 'DEBIT', $index);
            }
        }

        // Money between own accounts, with no category: reconciliation suggests a transfer.
        if ($accountId === 'fake-alfa-checking') {
            $transactions[] = $this->transaction($accountId, $today->copy()->subDays(6), 'TED enviada · Conta Beta', null, 800.00, 'DEBIT');
        }

        if ($accountId === 'fake-beta-checking') {
            $transactions[] = $this->transaction($accountId, $today->copy()->subDays(6), 'TED recebida · Banco Alfa', null, 800.00, 'CREDIT');
        }

        if ($accountId === 'fake-alfa-card') {
            // A purchase abroad: summed by what was charged in reais.
            $transactions[] = $this->transaction($accountId, $today->copy()->subDays(9), 'Apple.com/bill', 'Assinaturas', 9.99, 'DEBIT', currency: ['USD', 57.31]);

            // Purchases in installments: one charge per month, numbered like the bank does.
            foreach (self::INSTALLMENT_PLANS as [$description, $category, $amount, $total, $monthsAgo, $day]) {
                $purchase = $today->copy()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->addDays($day - 1);

                for ($n = 1; $n <= $total; $n++) {
                    $charge = $purchase->copy()->addMonthsNoOverflow($n - 1);
                    // Some banks already send future installments, PENDING and dated ahead.
                    $future = $charge->gt($today);

                    if (($future && $description !== self::FUTURE_INSTALLMENTS_OF)
                        || $charge->gt($today->copy()->addMonthsNoOverflow(3))
                        || $charge->lt($today->copy()->subDays(self::WINDOW_DAYS))) {
                        continue;
                    }

                    $transactions[] = array_merge(
                        $this->transaction($accountId, $charge, $description, $category, $amount, 'DEBIT', 90 + $n),
                        ['creditCardMetadata' => ['installmentNumber' => $n, 'totalInstallments' => $total]],
                        $future ? ['status' => 'PENDING'] : [],
                    );
                }
            }

            // A refund on the card: money back, not income.
            $transactions[] = $this->transaction($accountId, $today->copy()->subDays(6), 'Estorno Amazon', 'Compras', 129.90, 'CREDIT', operationType: 'ESTORNO');
        }

        mt_srand();

        return array_values(array_filter(
            $transactions,
            fn (array $transaction): bool => $dateFrom === null || substr($transaction['date'], 0, 10) >= $dateFrom,
        ));
    }

    /**
     * @param  array{0: string, 1: float}|null  $currency
     * @return array<string, mixed>
     */
    private function transaction(string $accountId, Carbon $day, string $description, ?string $category, float $amount, string $type, int $variant = 0, ?array $currency = null, ?string $operationType = null): array
    {
        $isCard = str_ends_with($accountId, 'card');
        $sign = $type === 'DEBIT' ? -1 : 1;

        return [
            'operationType' => $operationType,
            'id' => sprintf('%s-%s-%d-%s', $accountId, $day->format('Ymd'), $variant, substr(md5($description), 0, 6)),
            'accountId' => $accountId,
            'description' => $description,
            'category' => $category,
            'currencyCode' => $currency[0] ?? 'BRL',
            'amount' => $sign * $amount,
            'amountInAccountCurrency' => $currency !== null ? $sign * $currency[1] : null,
            'type' => $type,
            // Recent card purchases are still in the open bill.
            'status' => $isCard && $type === 'DEBIT' && $day->diffInDays(Carbon::today()) <= 2 ? 'PENDING' : 'POSTED',
            'date' => $day->format('Y-m-d').'T00:00:00.000Z',
        ];
    }
}

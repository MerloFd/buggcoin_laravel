<?php

use App\Enums\AccountType;
use App\Enums\ConnectionStatus;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Enums\TransactionStatus;
use App\Jobs\SyncBankConnection;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Services\Pluggy\PluggyException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const ACC_ID = '0d5a0de2-9c82-4ea2-af50-31643a632a33';

beforeEach(function () {
    config()->set('services.pluggy', [
        'base_url' => 'https://api.pluggy.ai',
        'client_id' => 'test-client-id',
        'client_secret' => 'test-client-secret',
    ]);
    $this->travelTo('2026-11-16 10:00:00');
    $GLOBALS['pluggy_faked'] = false;
});

/**
 * @param  list<array<string, mixed>>  $transactions
 * @param  list<array<string, mixed>>|null  $accounts
 */
function fakePluggy(array $transactions, ?array $accounts = null, array $item = []): void
{
    // Http::fake keeps the first matching stub, so later calls only swap what it returns.
    $GLOBALS['pluggy'] = [
        'item' => array_merge(['id' => 'item', 'status' => 'UPDATED'], $item),
        'accounts' => $accounts ?? [pluggyAccount()],
        'transactions' => $transactions,
    ];

    if ($GLOBALS['pluggy_faked'] ?? false) {
        return;
    }

    $GLOBALS['pluggy_faked'] = true;
    Http::fake([
        '*/auth' => Http::response(['apiKey' => 'key-1']),
        '*/items/*' => fn () => Http::response($GLOBALS['pluggy']['item']),
        '*/accounts*' => fn () => Http::response(['page' => 1, 'totalPages' => 1, 'results' => $GLOBALS['pluggy']['accounts']]),
        '*/v2/transactions*' => fn () => Http::response(['results' => $GLOBALS['pluggy']['transactions'], 'next' => null]),
    ]);
}

function pluggyAccount(array $overrides = []): array
{
    return array_merge([
        'id' => ACC_ID,
        'type' => 'CREDIT',
        'subtype' => 'CREDIT_CARD',
        'name' => 'Cartão Platinum',
        'balance' => 1234.56,
        'currencyCode' => 'BRL',
        'creditData' => ['creditLimit' => 5000],
    ], $overrides);
}

function pluggyTx(string $id, array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'accountId' => ACC_ID,
        'description' => 'iFood',
        'currencyCode' => 'BRL',
        'amount' => -52.9,
        'type' => 'DEBIT',
        'status' => 'POSTED',
        'date' => '2026-11-15T00:00:00.000Z',
        'category' => 'Alimentação',
    ], $overrides);
}

function syncedConnection(): BankConnection
{
    return BankConnection::factory()->create(['connector_name' => 'Banco 1']);
}

// --- Requirement: Sync idempotente de transações -------------------------

test('running the sync twice with the same 3 transactions keeps exactly 3', function () {
    fakePluggy([pluggyTx('tx-1'), pluggyTx('tx-2', ['amount' => -10]), pluggyTx('tx-3', ['amount' => -20])]);
    $connection = syncedConnection();

    SyncBankConnection::dispatchSync($connection);
    SyncBankConnection::dispatchSync($connection);

    expect(Transaction::query()->where('source', TransactionSource::Pluggy)->count())->toBe(3);
});

test('a pending transaction that comes back posted updates the same row', function () {
    $connection = syncedConnection();
    fakePluggy([pluggyTx('tx-1', ['status' => 'PENDING'])]);
    SyncBankConnection::dispatchSync($connection);

    fakePluggy([pluggyTx('tx-1', ['status' => 'POSTED'])]);
    SyncBankConnection::dispatchSync($connection);

    $transaction = Transaction::query()->sole();
    expect($transaction->status)->toBe(TransactionStatus::Posted)
        ->and($transaction->pluggy_transaction_id)->toBe('tx-1');
});

// --- Requirement: Conversão de valores para centavos ---------------------

test('a debit with cents is stored as positive cents going out', function () {
    // R$ 52,90
    fakePluggy([pluggyTx('tx-1', ['amount' => -52.9, 'type' => 'DEBIT'])]);
    SyncBankConnection::dispatchSync(syncedConnection());

    $transaction = Transaction::query()->sole();
    expect($transaction->amount_cents)->toBe(5290)
        ->and($transaction->direction)->toBe(Direction::Out);
});

test('a credit with binary rounding is stored as exact cents coming in', function () {
    // R$ 0,29
    fakePluggy([pluggyTx('tx-1', ['amount' => 0.29, 'type' => 'CREDIT'])]);
    SyncBankConnection::dispatchSync(syncedConnection());

    $transaction = Transaction::query()->sole();
    expect($transaction->amount_cents)->toBe(29)
        ->and($transaction->direction)->toBe(Direction::In);
});

// --- Requirement: Sync respeita o liga/desliga por conexão ---------------

test('the scheduled sync makes no call for a disabled connection', function () {
    fakePluggy([pluggyTx('tx-1')]);
    BankConnection::factory()->create(['pluggy_item_id' => 'item-on', 'connector_name' => 'Banco 1']);
    $off = BankConnection::factory()->syncDisabled()->create(['pluggy_item_id' => 'item-off', 'connector_name' => 'Banco 2']);
    $kept = Transaction::factory()->for(Account::factory()->for($off))->create();

    $this->artisan('bank:sync')->assertSuccessful();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'item-off'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'item-on'));
    expect($kept->fresh()->updated_at->equalTo($kept->updated_at))->toBeTrue();
});

// --- Requirement: Janela de busca ----------------------------------------

test('every sync reads the last 90 days with no end date', function () {
    fakePluggy([]);
    $connection = BankConnection::factory()->synced()->create(['last_synced_at' => '2026-11-15 08:00:00']);

    SyncBankConnection::dispatchSync($connection);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/v2/transactions')
        && $request['dateFrom'] === '2026-08-18'
        && ! isset($request['dateTo']));
});

// --- Requirement: Falha não apaga dados ----------------------------------

test('a 401 marks the connection as error and deletes nothing', function () {
    $connection = BankConnection::factory()->synced()->create(['last_synced_at' => '2026-11-15 08:00:00']);
    $kept = Transaction::factory()->for(Account::factory()->for($connection))->create();
    Http::fake(['*/auth' => Http::response(['code' => 401, 'message' => 'Client keys are invalid'], 401)]);

    expect(fn () => SyncBankConnection::dispatchSync($connection))->toThrow(PluggyException::class);

    $connection->refresh();
    expect($connection->status)->toBe(ConnectionStatus::Error)
        ->and($connection->last_error)->toBe('auth_failed')
        ->and($connection->last_synced_at?->toDateTimeString())->toBe('2026-11-15 08:00:00');
    $this->assertModelExists($kept);
});

test('the job retries three times with backoff', function () {
    $job = new SyncBankConnection(syncedConnection());

    expect($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([30, 120]);
});

// --- Requirement: Transação que muda de id -------------------------------

test('a pending transaction recreated as posted with a new id keeps a single row', function () {
    $connection = syncedConnection();
    fakePluggy([pluggyTx('old-id', ['status' => 'PENDING', 'description' => 'iFood'])]);
    SyncBankConnection::dispatchSync($connection);

    fakePluggy([pluggyTx('new-id', ['status' => 'POSTED', 'description' => 'IFOOD *RESTAURANTE'])]);
    SyncBankConnection::dispatchSync($connection);

    $transaction = Transaction::query()->sole();
    expect($transaction->pluggy_transaction_id)->toBe('new-id')
        ->and($transaction->status)->toBe(TransactionStatus::Posted);
});

test('two equal purchases on the same day stay two rows', function () {
    // Two R$ 10,00 at the bakery.
    fakePluggy([
        pluggyTx('tx-a', ['description' => 'Padaria', 'amount' => -10]),
        pluggyTx('tx-b', ['description' => 'Padaria', 'amount' => -10]),
    ]);
    $connection = syncedConnection();

    SyncBankConnection::dispatchSync($connection);
    SyncBankConnection::dispatchSync($connection);

    expect(Transaction::query()->count())->toBe(2);
});

test('a posted row never goes back to pending through a new id', function () {
    $connection = syncedConnection();
    fakePluggy([pluggyTx('posted-id', ['status' => 'POSTED'])]);
    SyncBankConnection::dispatchSync($connection);

    fakePluggy([pluggyTx('posted-id'), pluggyTx('pending-id', ['status' => 'PENDING'])]);
    SyncBankConnection::dispatchSync($connection);

    expect(Transaction::query()->where('pluggy_transaction_id', 'posted-id')->sole()->status)
        ->toBe(TransactionStatus::Posted);
});

// --- Requirement: Moeda estrangeira em reais -----------------------------

test('a dollar purchase is summed by the amount charged in reais', function () {
    fakePluggy([pluggyTx('tx-1', ['amount' => -10, 'currencyCode' => 'USD', 'amountInAccountCurrency' => -57.31])]);
    SyncBankConnection::dispatchSync(syncedConnection());

    $transaction = Transaction::query()->sole();
    expect($transaction->amount_cents)->toBe(5731)
        ->and($transaction->original_amount_cents)->toBe(1000)
        ->and($transaction->original_currency)->toBe('USD');
});

test('a foreign purchase without the converted amount is skipped and the sync is partial', function () {
    fakePluggy([pluggyTx('tx-ok'), pluggyTx('tx-usd', ['currencyCode' => 'USD'])]);
    $connection = syncedConnection();

    SyncBankConnection::dispatchSync($connection);

    expect(Transaction::query()->pluck('pluggy_transaction_id')->all())->toBe(['tx-ok'])
        ->and($connection->fresh()->status)->toBe(ConnectionStatus::Synced)
        ->and($connection->fresh()->last_error)->toBe('partial');
});

// --- Requirement: Data do banco ------------------------------------------

test('a midnight UTC date keeps the bank day', function () {
    fakePluggy([pluggyTx('tx-1', ['date' => '2026-11-15T00:00:00.000Z'])]);
    SyncBankConnection::dispatchSync(syncedConnection());

    expect(Transaction::query()->sole()->occurred_on->toDateString())->toBe('2026-11-15');
});

// --- Accounts and connection state ---------------------------------------

test('syncs checking and card accounts, skips savings, keeps a signed balance', function () {
    fakePluggy([], [
        pluggyAccount(),
        pluggyAccount(['id' => 'acc-checking', 'type' => 'BANK', 'subtype' => 'CHECKING_ACCOUNT', 'name' => 'Conta Corrente', 'balance' => -152.3, 'creditData' => null]),
        pluggyAccount(['id' => 'acc-savings', 'type' => 'BANK', 'subtype' => 'SAVINGS_ACCOUNT', 'name' => 'Poupança']),
    ]);

    SyncBankConnection::dispatchSync(syncedConnection());

    $card = Account::query()->where('pluggy_account_id', ACC_ID)->sole();
    $checking = Account::query()->where('pluggy_account_id', 'acc-checking')->sole();
    expect(Account::query()->count())->toBe(2)
        ->and($card->type)->toBe(AccountType::CreditCard)
        ->and($card->balance_cents)->toBe(123456)
        ->and($card->credit_limit_cents)->toBe(500000)
        ->and($checking->type)->toBe(AccountType::Checking)
        ->and($checking->balance_cents)->toBe(-15230);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'acc-savings'));
});

test('a successful sync records the time and clears the error', function () {
    fakePluggy([], null, ['consentExpiresAt' => '2027-11-01T03:00:00.000Z']);
    $connection = BankConnection::factory()->create(['status' => ConnectionStatus::Error, 'last_error' => 'provider_error']);

    SyncBankConnection::dispatchSync($connection);

    $connection->refresh();
    expect($connection->status)->toBe(ConnectionStatus::Synced)
        ->and($connection->last_error)->toBeNull()
        ->and($connection->last_synced_at?->toDateTimeString())->toBe('2026-11-16 10:00:00')
        ->and($connection->consent_expires_at?->toDateString())->toBe('2027-11-01');
});

test('an expired consent stops before reading empty lists', function () {
    fakePluggy([pluggyTx('tx-1')], null, ['consentExpiresAt' => '2026-11-01T03:00:00.000Z']);
    $connection = syncedConnection();

    expect(fn () => SyncBankConnection::dispatchSync($connection))->toThrow(PluggyException::class);

    expect($connection->fresh()->last_error)->toBe('consent_expired');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/accounts'));
});

test('a rate limit is recorded as such', function () {
    Http::fake([
        '*/auth' => Http::response(['apiKey' => 'key-1']),
        '*/items/*' => Http::response(['code' => 429], 429),
    ]);
    $connection = syncedConnection();

    expect(fn () => SyncBankConnection::dispatchSync($connection))->toThrow(PluggyException::class);

    expect($connection->fresh()->last_error)->toBe('rate_limited');
});

test('a user edit-free upsert never touches manual transactions', function () {
    $connection = syncedConnection();
    $manual = Transaction::factory()->manual()->create(['description' => 'Barbeiro']);
    fakePluggy([pluggyTx('tx-1')]);

    SyncBankConnection::dispatchSync($connection);

    expect($manual->fresh()->description)->toBe('Barbeiro');
});

test('installments and the bill due date come from the bank', function () {
    fakePluggy(
        [pluggyTx('tx-1', ['creditCardMetadata' => ['installmentNumber' => 3, 'totalInstallments' => 10]])],
        [pluggyAccount(['creditData' => ['creditLimit' => 5000, 'balanceDueDate' => '2026-12-10T00:00:00.000Z']])],
    );

    SyncBankConnection::dispatchSync(syncedConnection());

    $transaction = Transaction::query()->sole();
    expect($transaction->installment_number)->toBe(3)
        ->and($transaction->installment_total)->toBe(10)
        ->and(Account::query()->sole()->bill_due_on?->toDateString())->toBe('2026-12-10');
});

test('the operation type comes from the bank', function () {
    fakePluggy([pluggyTx('tx-1', ['category' => null, 'operationType' => 'PAGAMENTO_FATURA'])]);

    SyncBankConnection::dispatchSync(syncedConnection());

    $transaction = Transaction::query()->sole();
    expect($transaction->operation_type)->toBe('PAGAMENTO_FATURA')
        ->and($transaction->category)->toBeNull()
        ->and($transaction->movesOwnMoney())->toBeTrue();
});

<?php

use App\Enums\ConnectionStatus;
use App\Jobs\SyncBankConnection;
use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const NEW_ITEM = 'd0f8a8c0-e8e3-41e9-b210-d663bd873d93';

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->actingAs(User::factory()->create());
    config()->set('services.pluggy', [
        'base_url' => 'https://api.pluggy.ai',
        'client_id' => 'test-client-id',
        'client_secret' => 'test-client-secret',
    ]);
});

test('lists each connection with accounts, status and last sync', function () {
    $connection = BankConnection::factory()->synced()->create([
        'connector_name' => 'Banco 1',
        'last_synced_at' => '2026-11-15 10:00:00',
        'consent_expires_at' => '2026-11-27 12:00:00',
    ]);
    $card = Account::factory()->creditCard()->for($connection)->create();
    Account::factory()->for($connection)->create();
    Transaction::factory()->for($card)->count(2)->create(['occurred_on' => '2026-11-10']);

    $this->get('/banks')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('banks/Index')
        ->where('connections.0.name', 'Banco 1')
        ->where('connections.0.accounts', 'Conta corrente + cartão')
        ->where('connections.0.status', 'synced')
        ->where('connections.0.lastSyncedHuman', 'há 2 horas')
        ->where('connections.0.consentDaysLeft', 12)
        ->where('connections.0.monthCount', 2));
});

test('Sincronizar agora queues one job per enabled connection and shows it as syncing', function () {
    Queue::fake();
    $on = BankConnection::factory()->create();
    $off = BankConnection::factory()->syncDisabled()->create();

    $this->post('/banks/sync')->assertRedirect('/banks');

    Queue::assertPushed(SyncBankConnection::class, 1);
    Queue::assertPushed(SyncBankConnection::class, fn (SyncBankConnection $job) => $job->bankConnection->is($on));
    expect($on->fresh()->status)->toBe(ConnectionStatus::Syncing)
        ->and($off->fresh()->status)->toBe(ConnectionStatus::Pending);
});

test('one bank can be synced on its own', function () {
    Queue::fake();
    $connection = BankConnection::factory()->create();

    $this->post("/banks/{$connection->id}/sync")->assertRedirect('/banks');

    Queue::assertPushed(SyncBankConnection::class, 1);
});

test('turning a bank off keeps its transactions', function () {
    $connection = BankConnection::factory()->create();
    $transaction = Transaction::factory()->for(Account::factory()->for($connection))->create();

    $this->patch("/banks/{$connection->id}", ['sync_enabled' => false])->assertRedirect('/banks');

    expect($connection->fresh()->sync_enabled)->toBeFalse();
    $this->assertModelExists($transaction);
});

test('adding a bank by item id connects it and starts a sync', function () {
    Queue::fake();
    Http::fake([
        '*/auth' => Http::response(['apiKey' => 'key-1']),
        '*/items/*' => Http::response(['id' => NEW_ITEM, 'connector' => ['id' => 1, 'name' => 'Banco 2']]),
    ]);

    $this->post('/banks', ['item_id' => NEW_ITEM])->assertRedirect('/banks')->assertSessionHasNoErrors();

    expect(BankConnection::query()->sole()->connector_name)->toBe('Banco 2');
    Queue::assertPushed(SyncBankConnection::class, 1);
});

test('adding a bank already connected shows the message and creates nothing', function () {
    BankConnection::factory()->create(['pluggy_item_id' => NEW_ITEM]);

    $this->post('/banks', ['item_id' => NEW_ITEM])
        ->assertSessionHasErrors(['item_id' => 'Este banco já está conectado.']);

    expect(BankConnection::query()->count())->toBe(1);
});

test('adding an unknown item shows the message and creates nothing', function () {
    Http::fake([
        '*/auth' => Http::response(['apiKey' => 'key-1']),
        '*/items/*' => Http::response(['code' => 404, 'codeDescription' => 'ITEM_NOT_FOUND'], 404),
    ]);

    $this->post('/banks', ['item_id' => NEW_ITEM])
        ->assertSessionHasErrors(['item_id' => 'O Pluggy não encontrou este item ID.']);

    $this->assertDatabaseEmpty('bank_connections');
});

test('a Pluggy outage while adding becomes a friendly message', function () {
    Http::fake(['*/auth' => Http::response(['code' => 500], 500)]);

    $this->post('/banks', ['item_id' => NEW_ITEM])
        ->assertSessionHasErrors(['item_id' => 'Não foi possível consultar o Pluggy agora. Tente de novo.']);
});

test('no Pluggy credentials ever reach the page', function () {
    BankConnection::factory()->synced()->create();
    config()->set('services.pluggy.client_secret', 'super-secret-value');

    $this->get('/banks')->assertDontSee('super-secret-value')->assertDontSee('test-client-id');
    $this->get('/transactions')->assertDontSee('super-secret-value');
});

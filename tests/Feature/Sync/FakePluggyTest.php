<?php

use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Services\Pluggy\FakePluggyClient;
use App\Services\Pluggy\PluggyClient;
use Illuminate\Support\Facades\Http;

test('the fake is used only when PLUGGY_FAKE is on', function () {
    expect(app(PluggyClient::class))->not->toBeInstanceOf(FakePluggyClient::class);

    config()->set('services.pluggy.fake', true);

    expect(app(PluggyClient::class))->toBeInstanceOf(FakePluggyClient::class);
});

test('the fake refuses to run in production', function () {
    config()->set('services.pluggy.fake', true);
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(PluggyClient::class))->toThrow(RuntimeException::class);
});

test('bank:demo connects two banks through the real sync, idempotently', function () {
    config()->set('services.pluggy.fake', true);
    Http::fake();

    $this->artisan('bank:demo')->assertSuccessful();
    $first = Transaction::query()->count();
    $this->artisan('bank:demo')->assertSuccessful();

    expect(BankConnection::query()->pluck('connector_name')->all())->toBe(['Banco Alfa', 'Banco Beta'])
        ->and(Account::query()->whereNotNull('bank_connection_id')->count())->toBe(3) // savings stays out
        // One TED between the two banks and one purchase also typed by hand: one suggestion each.
        ->and(Reconciliation::query()->pluck('kind')->sort()->values()->all())->toBe(['duplicate', 'transfer'])
        ->and($first)->toBeGreaterThan(40)
        ->and(Transaction::query()->count())->toBe($first)
        ->and(Transaction::query()->where('original_currency', 'USD')->sole()->amount_cents)->toBe(5731);
    Http::assertNothingSent();
});

test('bank:demo refuses to run without the fake', function () {
    $this->artisan('bank:demo')->assertFailed();

    $this->assertDatabaseEmpty('bank_connections');
});

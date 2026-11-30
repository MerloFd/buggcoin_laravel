<?php

use App\Models\Account;
use App\Models\BankConnection;
use App\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->actingAs(User::factory()->create());
});

test('guests are sent to login', function () {
    auth()->logout();

    $this->get('/transactions')->assertRedirect('/login');
});

test('a card purchase shows under today with bank, account type and signed amount', function () {
    // iFood, R$ 52,90, card of Banco 1.
    $card = Account::factory()->creditCard()
        ->for(BankConnection::factory()->state(['connector_name' => 'Banco 1']))
        ->create();
    Transaction::factory()->for($card)->create([
        'description' => 'iFood',
        'amount_cents' => 5290,
        'direction' => 'out',
        'occurred_on' => '2026-11-15',
        'pluggy_category' => 'Alimentação',
    ]);

    $this->get('/transactions')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('transactions/Index')
        ->where('monthLabel', 'Novembro 2026')
        ->where('days.0.label', 'HOJE · 15 NOV')
        ->where('days.0.items.0.description', 'iFood')
        ->where('days.0.items.0.origin', 'Banco 1')
        ->where('days.0.items.0.accountType', 'cartão')
        ->where('days.0.items.0.initials', 'B1')
        ->where('days.0.items.0.amountCents', 5290)
        ->where('days.0.items.0.direction', 'out'));
});

test('days are grouped newest first', function () {
    $account = Account::factory()->create();
    Transaction::factory()->for($account)->create(['occurred_on' => '2026-11-03']);
    Transaction::factory()->for($account)->create(['occurred_on' => '2026-11-14']);

    $this->get('/transactions')->assertInertia(fn (Assert $page) => $page
        ->where('days.0.label', 'ONTEM · 14 NOV')
        ->where('days.1.label', '3 NOV'));
});

test('an empty month has no days', function () {
    BankConnection::factory()->create();

    $this->get('/transactions')->assertInertia(fn (Assert $page) => $page
        ->where('days', [])
        ->where('hasConnections', true));
});

test('the source filter shows only bank transactions and stays in the URL', function () {
    Transaction::factory()->create(['description' => 'Do banco']);
    Transaction::factory()->manual()->create(['description' => 'À mão']);

    $this->get('/transactions?source=pluggy')->assertInertia(fn (Assert $page) => $page
        ->where('source', 'pluggy')
        ->has('days.0.items', 1)
        ->where('days.0.items.0.description', 'Do banco'));
});

test('the previous month is reachable and the future is not', function () {
    Transaction::factory()->create(['occurred_on' => '2026-10-20']);

    $this->get('/transactions?month=2026-10')->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-10')
        ->where('previousMonth', '2026-09')
        ->where('nextMonth', '2026-11')
        ->has('days', 1));

    $this->get('/transactions?month=2027-01')->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-11')
        ->where('nextMonth', null));
});

test('a foreign purchase carries its original amount', function () {
    Transaction::factory()->create([
        'amount_cents' => 5731,
        'original_amount_cents' => 999,
        'original_currency' => 'USD',
    ]);

    $this->get('/transactions')->assertInertia(fn (Assert $page) => $page
        ->where('days.0.items.0.original', ['cents' => 999, 'currency' => 'USD']));
});

test('search and category filters narrow the list and stay in the URL', function () {
    Transaction::factory()->create(['description' => 'iFood *Restaurante', 'pluggy_category' => 'Alimentação']);
    Transaction::factory()->create(['description' => 'Uber', 'pluggy_category' => 'Transporte']);
    Transaction::factory()->create(['description' => '100% off', 'pluggy_category' => 'Compras']);

    $this->get('/transactions?q=ifood')->assertInertia(fn (Assert $page) => $page
        ->where('search', 'ifood')
        ->has('days.0.items', 1)
        ->where('days.0.items.0.description', 'iFood *Restaurante'));

    $this->get('/transactions?category=Transporte')->assertInertia(fn (Assert $page) => $page
        ->where('category', 'Transporte')
        ->where('days.0.items.0.description', 'Uber'));

    // "%" is matched literally, not as a wildcard.
    $this->get('/transactions?q=%25')->assertInertia(fn (Assert $page) => $page
        ->has('days.0.items', 1));
});

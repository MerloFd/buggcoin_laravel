<?php

use App\Enums\AccountType;
use App\Enums\Direction;
use App\Enums\TransactionSource;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('a manual expense is stored in cents in the wallet account', function (string $typed, int $cents) {
    $this->post('/transactions', [
        'direction' => 'out',
        'amount' => $typed,
        'description' => 'Barbeiro',
        'category' => 'Cuidados',
        'occurred_on' => '2026-11-15',
    ])->assertSessionHasNoErrors();

    $entry = Transaction::query()->sole();
    expect($entry->amount_cents)->toBe($cents)
        ->and($entry->direction)->toBe(Direction::Out)
        ->and($entry->source)->toBe(TransactionSource::Manual)
        ->and($entry->category)->toBe('Cuidados')
        ->and($entry->account->type)->toBe(AccountType::Manual)
        ->and($entry->account->name)->toBe('Carteira');
})->with([
    'vírgula' => ['45,00', 4500],
    'centavos' => ['52,9', 5290],
    'milhar' => ['1.234,56', 123456],
    'com R$' => ['R$ 10', 1000],
    'ponto decimal' => ['10.5', 1050],
]);

test('manual entries share one wallet account', function () {
    foreach (['10,00', '20,00'] as $amount) {
        $this->post('/transactions', ['direction' => 'in', 'amount' => $amount, 'description' => 'Pix', 'occurred_on' => '2026-11-15']);
    }

    expect(Account::query()->where('type', AccountType::Manual)->count())->toBe(1)
        ->and(Transaction::query()->count())->toBe(2);
});

test('zero, empty or missing fields are refused', function (array $data, string $field) {
    $this->post('/transactions', array_merge([
        'direction' => 'out', 'amount' => '10,00', 'description' => 'Café', 'occurred_on' => '2026-11-15',
    ], $data))->assertSessionHasErrors($field);

    $this->assertDatabaseEmpty('transactions');
})->with([
    'valor zero' => [['amount' => '0,00'], 'amount'],
    'valor vazio' => [['amount' => ''], 'amount'],
    'sem descrição' => [['description' => ''], 'description'],
    'direção inválida' => [['direction' => 'sideways'], 'direction'],
    'data inválida' => [['occurred_on' => '15/11/2026'], 'occurred_on'],
]);

test('a manual entry can be deleted, a bank transaction cannot', function () {
    $manual = Transaction::factory()->manual()->create();
    $bank = Transaction::factory()->create();

    $this->delete("/transactions/{$manual->id}")->assertRedirect();
    $this->delete("/transactions/{$bank->id}")->assertForbidden();

    $this->assertModelMissing($manual);
    $this->assertModelExists($bank);
});

<?php

// To review by the owner: cases written from the data model doc, word for word.
//   Duplicata: origem oposta, mesma direção, valor dentro de 1 centavo ou 2% (o que for
//   maior), data a até 3 dias. "É o mesmo" → merged_into_id; "São diferentes" → nunca de novo.
//   Transferência: saída numa conta e entrada em outra, mesmo valor exato, até 1 dia.
//   Confirmada → is_transfer, sai dos totais. Nada muda nos totais até você responder.
// Project rule: the owner writes the business-rule cases; change any number here and
// the code follows.

use App\Actions\MonthSummary;
use App\Models\Account;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-11-20 12:00:00');
    $this->actingAs(User::factory()->create());
    $this->card = Account::factory()->creditCard()->create();
    $this->checking = Account::factory()->create();
    $this->savings = Account::factory()->create(['name' => 'Conta Beta']);
});

function bankEntry(Account $account, int $cents, string $date, string $direction = 'out'): Transaction
{
    return Transaction::factory()->for($account)->create([
        'amount_cents' => $cents, 'occurred_on' => $date, 'direction' => $direction, 'category' => 'Mercado',
    ]);
}

function typedEntry(string $amount, string $date, string $direction = 'out'): Transaction
{
    test()->post('/transactions', ['direction' => $direction, 'amount' => $amount, 'description' => 'Feira', 'occurred_on' => $date])
        ->assertSessionHasNoErrors();

    return Transaction::query()->where('source', 'manual')->latest('id')->firstOrFail();
}

function spentInNovember(): int
{
    return app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'))['expenseCents'];
}

test('a manual entry close to a bank one is suggested as a duplicate', function (string $typed, string $date) {
    $bank = bankEntry($this->card, 10000, '2026-11-15'); // R$ 100,00
    $manual = typedEntry($typed, $date);

    expect(Reconciliation::query()->sole())->toMatchArray([
        'kind' => 'duplicate', 'transaction_a_id' => $manual->id, 'transaction_b_id' => $bank->id, 'status' => 'pending',
    ]);
})->with([
    'same amount, same day' => ['100,00', '2026-11-15'],
    '2% above, 3 days later' => ['102,00', '2026-11-18'],
    '2% below, 3 days before' => ['98,00', '2026-11-12'],
]);

test('a duplicate also fires when the bank entry arrives after the manual one', function () {
    $manual = typedEntry('52,90', '2026-11-14');
    $bank = bankEntry($this->card, 5290, '2026-11-15');

    expect(Reconciliation::query()->sole())->toMatchArray(['transaction_a_id' => $manual->id, 'transaction_b_id' => $bank->id]);
});

test('small amounts get the 1 cent floor', function () {
    bankEntry($this->card, 30, '2026-11-15'); // R$ 0,30: 2% is less than a cent
    typedEntry('0,31', '2026-11-15');
    typedEntry('0,32', '2026-11-15');

    expect(Reconciliation::query()->count())->toBe(1);
});

test('outside the rule nothing is suggested', function (string $typed, string $date, string $direction) {
    bankEntry($this->card, 10000, '2026-11-15');
    typedEntry($typed, $date, $direction);

    expect(Reconciliation::query()->where('kind', 'duplicate')->count())->toBe(0);
})->with([
    'more than 2% apart' => ['102,01', '2026-11-15', 'out'],
    '4 days apart' => ['100,00', '2026-11-19', 'out'],
    'other direction' => ['100,00', '2026-11-15', 'in'],
]);

test('a withdrawal typed into the wallet is a transfer, not income', function () {
    // Out of the checking account, into the "Carteira" by hand: same amount, same day.
    bankEntry($this->checking, 20000, '2026-11-15');
    typedEntry('200,00', '2026-11-15', 'in');

    expect(Reconciliation::query()->sole()->kind)->toBe('transfer');
});

test('two bank entries are never a duplicate of each other', function () {
    bankEntry($this->card, 10000, '2026-11-15');
    bankEntry($this->card, 10000, '2026-11-15');

    expect(Reconciliation::query()->where('kind', 'duplicate')->count())->toBe(0);
});

test('nothing changes in the totals until the owner answers', function () {
    bankEntry($this->card, 10000, '2026-11-15');
    typedEntry('100,00', '2026-11-15');

    expect(spentInNovember())->toBe(20000);
});

test('"É o mesmo": the manual entry points to the bank one and leaves the totals', function () {
    $bank = bankEntry($this->card, 10000, '2026-11-15');
    $manual = typedEntry('101,00', '2026-11-14');

    $this->post('/reconciliations/'.Reconciliation::query()->sole()->id.'/accept')->assertRedirect();

    expect(Transaction::withoutGlobalScopes()->find($manual->id)->merged_into_id)->toBe($bank->id)
        ->and(Transaction::query()->count())->toBe(1)
        ->and(spentInNovember())->toBe(10000)
        ->and(Reconciliation::query()->sole()->status)->toBe('accepted');
});

test('"São diferentes": both stay and the pair is never suggested again', function () {
    bankEntry($this->card, 10000, '2026-11-15');
    $manual = typedEntry('100,00', '2026-11-15');
    $this->post('/reconciliations/'.Reconciliation::query()->sole()->id.'/reject');

    // Editing the entry looks for candidates again: the rejected pair stays rejected.
    $this->patch("/transactions/{$manual->id}", ['direction' => 'out', 'amount' => '100,50', 'description' => 'Feira', 'occurred_on' => '2026-11-15']);

    expect(Reconciliation::query()->sole()->status)->toBe('rejected')
        ->and(spentInNovember())->toBe(20050);
});

test('an out in one account and the same in in another, a day apart, is a transfer', function () {
    $out = bankEntry($this->checking, 50000, '2026-11-10');
    $in = bankEntry($this->savings, 50000, '2026-11-11', 'in');

    expect(Reconciliation::query()->sole())->toMatchArray([
        'kind' => 'transfer', 'transaction_a_id' => $out->id, 'transaction_b_id' => $in->id,
    ]);
});

test('a transfer needs the exact amount, another account and at most 1 day', function (int $inCents, string $inDate, bool $sameAccount) {
    bankEntry($this->checking, 50000, '2026-11-10');
    bankEntry($sameAccount ? $this->checking : $this->savings, $inCents, $inDate, 'in');

    expect(Reconciliation::query()->where('kind', 'transfer')->count())->toBe(0);
})->with([
    'one cent off' => [50001, '2026-11-10', false],
    '2 days apart' => [50000, '2026-11-12', false],
    'same account' => [50000, '2026-11-10', true],
]);

test('a confirmed transfer leaves both totals', function () {
    bankEntry($this->checking, 900000, '2026-11-05', 'in');
    bankEntry($this->checking, 50000, '2026-11-10');
    bankEntry($this->savings, 50000, '2026-11-10', 'in');

    $summary = fn () => app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'));
    expect($summary()['expenseCents'])->toBe(50000)->and($summary()['incomeCents'])->toBe(950000);

    $this->post('/reconciliations/'.Reconciliation::query()->sole()->id.'/accept');

    expect($summary()['expenseCents'])->toBe(0)
        ->and($summary()['incomeCents'])->toBe(900000)
        ->and(Transaction::query()->where('is_transfer', true)->count())->toBe(2);
});

test('a decided suggestion cannot be answered again', function () {
    bankEntry($this->card, 10000, '2026-11-15');
    typedEntry('100,00', '2026-11-15');
    $id = Reconciliation::query()->sole()->id;

    $this->post("/reconciliations/{$id}/reject");
    $this->post("/reconciliations/{$id}/accept")->assertConflict();
});

test('the Transactions screen lists the open suggestions', function () {
    bankEntry($this->card, 10000, '2026-11-15');
    typedEntry('100,00', '2026-11-15');

    $this->get('/transactions')->assertInertia(fn (Assert $page) => $page
        ->has('reconciliations', 1)
        ->where('reconciliations.0.kind', 'duplicate')
        ->where('reconciliations.0.a.source', 'manual')
        ->where('reconciliations.0.b.source', 'pluggy'));
});

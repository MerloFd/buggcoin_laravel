<?php

// To review by the owner: cases written from the data model doc, word for word.
//   livre = entradas do mês − saídas do mês − compromissos ainda a pagar no mês
//   Por dia = livre ÷ dias restantes, contando hoje.
//   Compromissos a pagar = parcelas e contas do mês que ainda não apareceram como transação.
// Project rule: the owner writes the business-rule cases; change any number here and
// the code follows.

use App\Actions\FreeToSpend;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->checking = Account::factory()->create();
    $this->card = Account::factory()->creditCard()->create(['balance_cents' => 187642, 'bill_due_on' => '2026-11-25']);
});

function entry(Account $account, int $cents, string $date, string $direction = 'out', array $extra = []): Transaction
{
    return Transaction::factory()->for($account)->create(array_merge([
        'amount_cents' => $cents,
        'occurred_on' => $date,
        'direction' => $direction,
        'status' => 'posted',
        'category' => 'Compras',
    ], $extra));
}

function freeNow(): array
{
    return app(FreeToSpend::class)->handle(Carbon::parse('2026-11-01'));
}

test('free = income − spending − what is still to pay this month', function () {
    entry($this->checking, 785000, '2026-11-05', 'in', ['category' => 'Salário']); // R$ 7.850,00 in
    entry($this->checking, 220000, '2026-11-08');                                   // R$ 2.200,00 out
    entry($this->card, 5290, '2026-11-14');                                         // R$ 52,90 out
    // Notebook 10x R$ 389,90: 3/10 charged in October, 4/10 still to come on Nov 20.
    entry($this->card, 38990, '2026-10-20', extra: ['description' => 'Notebook', 'installment_number' => 3, 'installment_total' => 10]);

    $free = freeNow();

    expect($free['toPayCents'])->toBe(38990)
        ->and($free['toPay'][0])->toMatchArray(['description' => 'Notebook', 'date' => '2026-11-20', 'kind' => 'installment'])
        ->and($free['freeCents'])->toBe(785000 - 220000 - 5290 - 38990); // R$ 5.207,20
});

test('per day = free ÷ days left, counting today', function () {
    entry($this->checking, 160000, '2026-11-05', 'in'); // R$ 1.600,00 free, 16 days (15 to 30)

    $free = freeNow();

    expect($free['remainingDays'])->toBe(16)
        ->and($free['perDayCents'])->toBe(10000); // R$ 100,00 a day
});

test('the open card bill is not subtracted again', function () {
    // Its purchases were already counted when made; paying it moves own money.
    entry($this->checking, 100000, '2026-11-05', 'in');
    entry($this->card, 30000, '2026-11-10');

    expect(freeNow()['freeCents'])->toBe(70000);
});

test('transfers and bill payments are out of the totals', function () {
    entry($this->checking, 100000, '2026-11-05', 'in');
    entry($this->checking, 187642, '2026-11-10', extra: ['category' => null, 'operation_type' => 'PAGAMENTO_FATURA']);

    expect(freeNow()['freeCents'])->toBe(100000);
});

test('when spending passes income there is nothing per day', function () {
    entry($this->checking, 10000, '2026-11-05', 'in');
    entry($this->checking, 25000, '2026-11-06');

    $free = freeNow();

    expect($free['freeCents'])->toBe(-15000)
        ->and($free['perDayCents'])->toBe(0);
});

test('a closed month has no days left and nothing to pay', function () {
    entry($this->checking, 50000, '2026-10-05', 'in');
    entry($this->checking, 20000, '2026-10-06');

    $free = app(FreeToSpend::class)->handle(Carbon::parse('2026-10-01'));

    expect($free)->toMatchArray(['isCurrent' => false, 'remainingDays' => 0, 'toPayCents' => 0, 'freeCents' => 30000]);
});

test('the limit is a fixed amount for the month, independent of income', function () {
    $this->actingAs(User::factory()->create());
    entry($this->card, 120000, '2026-11-10');

    $this->put('/budget', ['month' => '2026-11', 'amount' => '3.000,00'])->assertSessionHasNoErrors();

    $free = freeNow();
    expect(Budget::limitFor(Carbon::parse('2026-11-01')))->toBe(300000)
        ->and($free['limitCents'])->toBe(300000)
        ->and($free['limitLeftCents'])->toBe(180000);

    $this->put('/budget', ['month' => '2026-11', 'amount' => '']);
    expect(Budget::query()->count())->toBe(0);
});

test('the Início page carries free to spend', function () {
    $this->actingAs(User::factory()->create());
    entry($this->checking, 160000, '2026-11-05', 'in');

    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('free.freeCents', 160000)
        ->where('free.perDayCents', 10000)
        ->where('free.limitCents', null));
});

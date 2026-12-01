<?php

// To review: the installment rules come from the data model doc ("parcela paga quando a
// transação do mês existe"; "total devido = parcelas restantes + fatura aberta"). The owner
// writes the business-rule cases; these cover the reading as implemented.

use App\Actions\Commitments;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->card = Account::factory()->creditCard()->create([
        'name' => 'Cartão Alfa',
        'balance_cents' => 187642, // R$ 1.876,42 open bill
        'bill_due_on' => '2026-12-10',
    ]);
});

function installment(int $number, int $total, string $date, int $cents = 38990, string $description = 'Notebook Dell'): Transaction
{
    return Transaction::factory()->for(test()->card)->create([
        'description' => $description,
        'amount_cents' => $cents,
        'occurred_on' => $date,
        'installment_number' => $number,
        'installment_total' => $total,
        'category' => 'Compras',
    ]);
}

test('a plan progresses to the last installment the bank reported', function () {
    // Notebook 10x R$ 389,90: 3rd and 4th charges seen.
    installment(3, 10, '2026-10-12');
    installment(4, 10, '2026-11-12');

    $plan = app(Commitments::class)->handle()['plans'][0];

    expect($plan)->toMatchArray([
        'description' => 'Notebook Dell',
        'paid' => 4,
        'total' => 10,
        'remaining' => 6,
        'remainingCents' => 233940, // 6 × R$ 389,90
        'nextOn' => '2026-12-12',
        'endsOn' => '2027-05-12',
    ]);
});

test('total owed is the open bill plus every remaining installment', function () {
    installment(4, 10, '2026-11-12');                          // 6 × 38990 = 233940
    installment(2, 6, '2026-11-22', 89900, 'iPhone 16');       // 4 × 89900 = 359600

    expect(app(Commitments::class)->handle()['totalOwedCents'])->toBe(187642 + 233940 + 359600);
});

test('months ahead put the bill in its due month and each installment in its month', function () {
    installment(9, 10, '2026-11-12'); // one left: December

    $months = app(Commitments::class)->handle()['months'];

    expect($months)->toHaveCount(6)
        ->and($months[0])->toBe(['month' => '2026-11', 'installmentsCents' => 0, 'billsCents' => 0, 'totalCents' => 0])
        ->and($months[1])->toBe(['month' => '2026-12', 'installmentsCents' => 38990, 'billsCents' => 187642, 'totalCents' => 226632])
        ->and($months[2]['totalCents'])->toBe(0);
});

test('a finished plan owes nothing', function () {
    installment(10, 10, '2026-11-12');

    $plan = app(Commitments::class)->handle()['plans'][0];

    expect($plan['remaining'])->toBe(0)
        ->and($plan['remainingCents'])->toBe(0)
        ->and($plan['nextOn'])->toBeNull();
});

test('the Compromissos page renders the commitments', function () {
    $this->actingAs(User::factory()->create());
    installment(4, 10, '2026-11-12');

    $this->get('/commitments')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('commitments/Index')
        ->where('bills.0.account', 'Cartão Alfa')
        ->where('bills.0.dueOn', '2026-12-10')
        ->where('plans.0.paid', 4));
});

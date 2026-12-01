<?php

// Cases from the adversarial review of "quanto gastei / quanto devo": each one used to
// produce a wrong number.

use App\Actions\Commitments;
use App\Actions\MonthSummary;
use App\Actions\UpcomingItems;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->checking = Account::factory()->create();
    $this->card = Account::factory()->creditCard()->create(['balance_cents' => 0]);
});

function row(Account $account, array $attributes): Transaction
{
    return Transaction::factory()->for($account)->create(array_merge([
        'occurred_on' => '2026-11-10',
        'category' => 'Compras',
        'direction' => 'out',
        'status' => 'posted',
    ], $attributes));
}

function november(): array
{
    return app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'));
}

test('a bill payment with no category is not spending twice', function () {
    // R$ 500,00 bought on the card, then paid from checking: spending is R$ 500,00.
    row($this->card, ['amount_cents' => 50000]);
    row($this->checking, ['amount_cents' => 50000, 'category' => null, 'operation_type' => 'PAGAMENTO_FATURA', 'description' => 'PAG FATURA']);
    row($this->card, ['amount_cents' => 50000, 'category' => null, 'operation_type' => 'PAGAMENTO_FATURA', 'direction' => 'in', 'description' => 'Pagamento recebido']);

    $summary = november();

    expect($summary['expenseCents'])->toBe(50000)
        ->and($summary['incomeCents'])->toBe(0);
});

test('a refund on the card lowers spending and is not income', function () {
    // R$ 300,00 at Amazon, R$ 200,00 refunded: spent R$ 100,00 in Compras.
    row($this->card, ['amount_cents' => 30000, 'description' => 'Amazon']);
    row($this->card, ['amount_cents' => 20000, 'direction' => 'in', 'operation_type' => 'ESTORNO', 'description' => 'Estorno Amazon']);

    $summary = november();

    expect($summary['expenseCents'])->toBe(10000)
        ->and($summary['incomeCents'])->toBe(0)
        ->and($summary['categories'][0])->toBe(['name' => 'Compras', 'cents' => 10000, 'share' => 100]);
});

test('money coming into checking is still income', function () {
    row($this->checking, ['amount_cents' => 785000, 'direction' => 'in', 'category' => 'Salário']);

    expect(november()['incomeCents'])->toBe(785000);
});

test('a Pix to someone else is spending', function () {
    row($this->checking, ['amount_cents' => 4500, 'category' => 'Pix', 'operation_type' => 'PIX', 'description' => 'Pix enviado · Ana']);

    expect(november()['expenseCents'])->toBe(4500);
});

test('entries dated after today are not spent yet', function () {
    row($this->checking, ['amount_cents' => 10000]);
    row($this->checking, ['amount_cents' => 220000, 'occurred_on' => '2026-11-28', 'status' => 'pending', 'description' => 'Aluguel agendado']);

    expect(november()['expenseCents'])->toBe(10000);
});

test('pending purchases are spending, also reported apart', function () {
    row($this->card, ['amount_cents' => 10000]);
    row($this->card, ['amount_cents' => 2500, 'status' => 'pending']);

    $summary = november();

    expect($summary['expenseCents'])->toBe(12500)
        ->and($summary['pending'])->toBe(['count' => 1, 'cents' => 2500]);
});

test('installments sent ahead for later months are still owed', function () {
    // iPhone 6x R$ 899,00: the bank already sent 3/6 and 4/6 for December and January.
    foreach ([[1, '2026-10-22'], [2, '2026-11-22'], [3, '2026-12-22'], [4, '2027-01-22']] as [$n, $date]) {
        row($this->card, ['amount_cents' => 89900, 'description' => 'iPhone 16', 'installment_number' => $n, 'installment_total' => 6, 'occurred_on' => $date, 'status' => $date > '2026-11-30' ? 'pending' : 'posted']);
    }

    $plan = app(Commitments::class)->handle()['plans'][0];

    expect($plan)->toMatchArray([
        'paid' => 2,
        'remaining' => 4,
        'remainingCents' => 359600, // 4 × R$ 899,00
        'nextOn' => '2026-12-22',
        'endsOn' => '2027-03-22',
    ]);
});

test('a future installment is listed once in what is coming', function () {
    row($this->card, ['amount_cents' => 89900, 'description' => 'iPhone 16', 'installment_number' => 2, 'installment_total' => 6, 'occurred_on' => '2026-11-10']);
    row($this->card, ['amount_cents' => 89900, 'description' => 'iPhone 16', 'installment_number' => 3, 'installment_total' => 6, 'occurred_on' => '2026-12-10', 'status' => 'pending']);

    $iphone = collect(app(UpcomingItems::class)->handle())->where('description', 'iPhone 16');

    expect($iphone)->toHaveCount(1)
        ->and($iphone->first())->toMatchArray(['kind' => 'installment', 'installment' => '3 de 6', 'date' => '2026-12-10']);
});

<?php

use App\Actions\MonthSummary;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->account = Account::factory()->create();
});

function spend(int $cents, string $date, ?string $category = 'Alimentação', string $description = 'iFood', string $direction = 'out', string $status = 'posted'): Transaction
{
    return Transaction::factory()->for(test()->account)->create([
        'amount_cents' => $cents,
        'occurred_on' => $date,
        'pluggy_category' => $category,
        'description' => $description,
        'direction' => $direction,
        'status' => $status,
    ]);
}

test('income, spending and balance of the month, in cents', function () {
    spend(785000, '2026-11-05', 'Salário', 'Salário', 'in'); // R$ 7.850,00 in
    spend(220000, '2026-11-08', 'Moradia', 'Aluguel');       // R$ 2.200,00 out
    spend(5290, '2026-11-15');                                // R$ 52,90 out

    $summary = app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'));

    expect($summary['incomeCents'])->toBe(785000)
        ->and($summary['expenseCents'])->toBe(225290)
        ->and($summary['balanceCents'])->toBe(559710)
        // R$ 2.252,90 over 15 days = R$ 150,19 a day.
        ->and($summary['dailyAverageCents'])->toBe(15019);
});

test('transfers and card bill payments stay out of every total', function () {
    spend(165000, '2026-11-10', 'Transferências', 'Pagamento de fatura');             // checking out
    spend(165000, '2026-11-10', 'Transferências', 'Pagamento recebido', 'in');        // card in
    spend(10000, '2026-11-10');

    $summary = app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'));

    expect($summary['expenseCents'])->toBe(10000)
        ->and($summary['incomeCents'])->toBe(0);
});

test('compares with the same day of the previous month', function () {
    spend(10000, '2026-10-10');  // counts: before Oct 15
    spend(50000, '2026-10-20');  // after the 15th: left out
    spend(12000, '2026-11-12');  // R$ 120,00 vs R$ 100,00 → +20%

    $summary = app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'));

    expect($summary['comparison'])->toBe([
        'day' => 15,
        'currentCents' => 12000,
        'previousCents' => 10000,
        'percent' => 20,
    ]);
});

test('no previous spending means no percentage', function () {
    spend(1000, '2026-11-02');

    expect(app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'))['comparison']['percent'])->toBeNull();
});

test('categories are ranked with their share and the rest grouped', function () {
    foreach (['A' => 5000, 'B' => 2000, 'C' => 1000, 'D' => 800, 'E' => 700, 'F' => 300, 'G' => 200] as $category => $cents) {
        spend($cents, '2026-11-03', $category);
    }

    $categories = app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'))['categories'];

    expect(array_column($categories, 'name'))->toBe(['A', 'B', 'C', 'D', 'E', 'Outras'])
        ->and($categories[0])->toBe(['name' => 'A', 'cents' => 5000, 'share' => 50])
        ->and($categories[5])->toBe(['name' => 'Outras', 'cents' => 500, 'share' => 5]);
});

test('places, biggest expense and pending purchases', function () {
    spend(3000, '2026-11-02', 'Alimentação', 'iFood');
    spend(4000, '2026-11-03', 'Alimentação', 'iFood');
    spend(26000, '2026-11-04', 'Alimentação', 'Coco Bambu');
    spend(1500, '2026-11-14', 'Transporte', 'Uber', status: 'pending');

    $summary = app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'));

    expect($summary['places'][0])->toBe(['name' => 'Coco Bambu', 'cents' => 26000, 'count' => 1])
        ->and($summary['places'][1])->toBe(['name' => 'iFood', 'cents' => 7000, 'count' => 2])
        ->and($summary['biggestExpense'])->toBe(['description' => 'Coco Bambu', 'cents' => 26000, 'date' => '2026-11-04'])
        ->and($summary['pending'])->toBe(['count' => 1, 'cents' => 1500]);
});

test('the daily series runs every day of the month with running totals', function () {
    spend(1000, '2026-11-01');
    spend(500, '2026-11-03');
    spend(700, '2026-10-02');

    $daily = app(MonthSummary::class)->handle(Carbon::parse('2026-11-01'))['daily'];

    expect($daily)->toHaveCount(30)
        ->and($daily[2])->toBe(['day' => 3, 'outCents' => 500, 'inCents' => 0, 'cumulativeCents' => 1500, 'previousCumulativeCents' => 700]);
});

test('a past month is compared as a whole', function () {
    spend(10000, '2026-09-25');
    spend(30000, '2026-10-28');

    $summary = app(MonthSummary::class)->handle(Carbon::parse('2026-10-01'));

    expect($summary['isCurrent'])->toBeFalse()
        ->and($summary['elapsedDays'])->toBe(31)
        ->and($summary['comparison']['percent'])->toBe(200);
});

test('the Início page renders the summary and the recent list', function () {
    $this->actingAs(User::factory()->create());
    spend(5290, '2026-11-15');

    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('monthLabel', 'Novembro 2026')
        ->where('summary.expenseCents', 5290)
        ->where('summary.hasData', true)
        ->where('recent.0.description', 'iFood')
        ->where('nextMonth', null));
});

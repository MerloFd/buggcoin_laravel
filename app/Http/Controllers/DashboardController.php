<?php

namespace App\Http\Controllers;

use App\Actions\FreeToSpend;
use App\Actions\MonthSummary;
use App\Actions\UpcomingItems;
use App\Http\Controllers\Concerns\ReadsMonth;
use App\Models\BankConnection;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use ReadsMonth;

    public function index(Request $request, MonthSummary $summary, UpcomingItems $upcoming, FreeToSpend $free): Response
    {
        $currentMonth = Carbon::today()->startOfMonth();
        $month = $this->month($request->query('month')) ?? $currentMonth;

        return Inertia::render('Dashboard', [
            'month' => $month->format('Y-m'),
            'monthLabel' => $this->monthLabel($month),
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->lt($currentMonth) ? $month->copy()->addMonth()->format('Y-m') : null,
            'hasConnections' => BankConnection::query()->exists(),
            'summary' => $summary->handle($month),
            'free' => $free->handle($month),
            // Only meaningful while looking at the current month.
            'upcoming' => $month->isSameMonth($currentMonth) ? $upcoming->handle() : [],
            'recent' => Transaction::query()
                ->inMonth($month)
                ->orderByDesc('occurred_on')
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->map(fn (Transaction $t): array => [
                    'id' => $t->id,
                    'description' => $t->description,
                    'category' => $t->category,
                    'date' => $t->occurred_on->format('d/m'),
                    'direction' => $t->direction->value,
                    'amountCents' => $t->amount_cents,
                    'status' => $t->status->value,
                ]),
        ]);
    }
}

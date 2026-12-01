<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Support\TypedAmount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BudgetController extends Controller
{
    /**
     * Sets (or clears, with an empty amount) the limit of a month.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['nullable', 'string', 'max:20'],
        ]);

        if (trim((string) ($data['amount'] ?? '')) === '') {
            Budget::query()->where('month', $data['month'])->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Limite removido.']);

            return back();
        }

        Budget::query()->updateOrCreate(
            ['month' => $data['month']],
            ['limit_cents' => TypedAmount::toCents((string) $data['amount'])],
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Limite do mês salvo.']);

        return back();
    }
}

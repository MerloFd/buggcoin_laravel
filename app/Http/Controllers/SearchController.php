<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quick transaction lookup for the command palette (Ctrl+K).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = mb_substr(trim($request->string('q')->value()), 0, 60);

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $results = Transaction::query()
            ->whereRaw("description like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%'])
            ->orderByDesc('occurred_on')
            ->limit(8)
            ->get()
            ->map(fn (Transaction $t): array => [
                'id' => $t->id,
                'description' => $t->description,
                'category' => $t->pluggy_category,
                'date' => $t->occurred_on->format('d/m/Y'),
                'month' => $t->occurred_on->format('Y-m'),
                'direction' => $t->direction->value,
                'amountCents' => $t->amount_cents,
            ]);

        return response()->json(['results' => $results]);
    }
}

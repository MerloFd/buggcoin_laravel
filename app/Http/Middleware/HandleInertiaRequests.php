<?php

namespace App\Http\Middleware;

use App\Models\Account;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Simulated bank data (PLUGGY_FAKE): the layout shows a visible notice.
            'demo' => (bool) config('services.pluggy.fake'),
            // Desktop sidebar: every account with its balance. Lazy, only for the owner.
            'accounts' => fn (): array => $request->user() === null ? [] : Account::query()
                ->with('bankConnection')
                ->orderBy('bank_connection_id')
                ->orderBy('type')
                ->get()
                ->map(fn (Account $account): array => [
                    'id' => $account->id,
                    'name' => $account->name,
                    'bank' => $account->bankConnection->connector_name ?? 'Manual',
                    'type' => $account->type->value,
                    'balanceCents' => $account->balance_cents,
                ])
                ->all(),
        ];
    }
}

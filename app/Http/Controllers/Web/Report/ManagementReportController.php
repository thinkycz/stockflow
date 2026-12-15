<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Report;

use App\Domain\Reports\InventoryVarianceReadService;
use App\Domain\Reports\OperationalExceptionReadService;
use App\Domain\Reports\StoreComparisonReadService;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

final class ManagementReportController
{
    /**
     * Render administrator reports without changing the session store.
     */
    public function __invoke(
        Request $request,
        InventoryVarianceReadService $variance,
        StoreComparisonReadService $comparison,
        OperationalExceptionReadService $exceptions,
    ): Response {
        $user = User::mustAuth();
        $request->validate([
            'period' => ['nullable', 'date_format:Y-m', 'before_or_equal:' . Carbon::now()->format('Y-m')],
            'location' => ['nullable', 'integer', 'min:1'],
            'item' => ['nullable', 'integer', 'min:1'],
        ]);
        $start = Carbon::parse(
            ($request->filled('period')
                ? $request->string('period')->toString()
                : Carbon::now()->format('Y-m')) . '-01',
        )->startOfMonth();
        $query = Store::query();
        Store::scopeForUser($query, $user);
        $stores = $query->orderBy('name')->orderBy('id')->get();
        $location = $request->integer('location');
        if ($location !== 0 && !$stores->contains($location)) {
            \abort(404);
        }
        $selected = $stores
            ->filter(
                static fn(Store $s): bool => $location !== 0
                    ? $location === $s->getKey()
                    : $s->isActive() || $request->boolean('inactive'),
            )
            ->values();
        $props = [
            'stores' => $stores
                ->map(
                    static fn(Store $s): array => [
                        'id' => $s->getKey(),
                        'name' => $s->getName(),
                        'active' => $s->isActive(),
                        'warehouse' => $s->isWarehouse(),
                    ],
                )
                ->all(),
            'period' => $start->format('Y-m'),
            'today' => Carbon::now()->toDateString(),
            'location' => $location,
            'inactive' => $request->boolean('inactive'),
            'item' => $request->integer('item'),
        ];
        if ($request->routeIs('reports.stores')) {
            return Inertia::render(
                'reports/Stores',
                $props + [
                    'rows' => $comparison->rows($user, $selected->all(), $start),
                    'previous' => $comparison->rows($user, $selected->all(), $start->copy()->subMonth()),
                ],
            );
        }
        if ($request->routeIs('reports.exceptions')) {
            return Inertia::render(
                'reports/Exceptions',
                $props + ['rows' => $exceptions->rows($user, $selected->all())],
            );
        }
        $ids = $selected->map(static fn(Store $s): int => $s->getKey())->all();
        $cutoff = $start->copy()->endOfMonth()->min(Carbon::now());

        return Inertia::render(
            'reports/Variance',
            $props + [
                'trend' => $variance->trend($user, $ids, $start, 6),
                'rows' => $variance->rows($user, $ids, $start, $cutoff),
                'previous' => $variance->rows(
                    $user,
                    $ids,
                    $start->copy()->subMonth(),
                    $start->copy()->subSecond(),
                    false,
                ),
            ],
        );
    }
}

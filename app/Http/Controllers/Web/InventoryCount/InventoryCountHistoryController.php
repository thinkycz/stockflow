<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\InventoryCount;

use App\Domain\Inventory\InventoryReadService;
use App\Http\Validation\InventoryCountValidity;
use App\Models\Item;
use App\Models\Store;
use App\Models\User;
use App\Support\ActiveStoreResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Typer;

class InventoryCountHistoryController
{
    public const int TAKE = 50;

    /**
     * Default lookback window for the history page.
     */
    public const int DEFAULT_HISTORY_DAYS = 90;

    /**
     * Render the stock-count history page.
     */
    public function __invoke(Request $request, InventoryReadService $service): Response
    {
        $user = User::mustAuth();

        if (!$user->isAdmin() && $user->getAssignedStoreId() === null) {
            \abort(403);
        }

        $scopeUser = $user->resolveScopeUser();

        $itemsQuery = Item::query();
        Item::scopeForUser($itemsQuery, $scopeUser);
        $items = $itemsQuery->orderBy('title')->get(['id', 'title']);

        $store = ActiveStoreResolver::resolveIncludingInactive($request, $user);

        $request->validate([
            ...InventoryCountValidity::historyDates($request->filled('from')),
            'item_id' => ['nullable', 'integer', Rule::in($items->modelKeys())],
        ]);
        $itemId = Typer::parseNullableInt($request->query('item_id'));
        $item = $itemId === null ? null : $items->find($itemId);

        $now = Carbon::now();
        $fromParam = Typer::parseNullableString($request->query('from'));
        $toParam = Typer::parseNullableString($request->query('to'));

        $from = $fromParam !== null ? Carbon::parse($fromParam)->startOfDay() : $now->copy()->subDays(self::DEFAULT_HISTORY_DAYS)->startOfDay();
        $to = $toParam !== null ? Carbon::parse($toParam)->endOfDay() : $now->copy()->endOfDay();

        $history = ['rows' => [], 'pagination' => ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => self::TAKE]];

        if ($store instanceof Store) {
            $history = $service->historyPage($scopeUser, $store, $item, $from, $to, self::TAKE);
        }

        return Inertia::render('inventory-counts/History', [
            'store' => $store instanceof Store ? [
                'id' => $store->getKey(),
                'name' => $store->getName(),
            ] : null,
            'items' => \array_map(static fn(Item $item): array => [
                'id' => $item->getKey(),
                'title' => $item->getTitle(),
            ], $items->all()),
            ...$history,
            'filters' => [
                'store_id' => $store?->getKey(),
                'item_id' => $item?->getKey(),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'is_admin' => $user->isAdmin(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Item;

use App\Models\Item;
use App\Models\Store;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\ActiveStoreResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Thinkycz\LaravelCore\Support\Typer;

class ItemSearchController
{
    /**
     * Maximum number of items returned per search request.
     */
    public const int TAKE = 20;

    /**
     * Search the authenticated user's items for the combobox.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = User::mustAuth();
        $term = Typer::parseNullableString($request->query('q')) ?? '';
        $term = \mb_trim($term);

        $activeStore = ActiveStoreResolver::resolve($request, $user);
        $activeStoreId = $activeStore instanceof Store ? $activeStore->getKey() : null;

        $owner = $user->resolveScopeUser();
        $ids = Typer::parseNullableString($request->query('ids')) ?? '';
        if ($ids !== '' && (1 !== \preg_match('/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D', $ids) || \mb_substr_count($ids, ',') >= self::TAKE)) {
            return new JsonResponse(['items' => []], 422);
        }
        $items = $term === '' && $ids === '' ? [] : $this->search($owner, $term, $activeStoreId, $user->isAdmin(), $ids);

        return new JsonResponse(['items' => $items]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function search(User $user, string $term, int|null $activeStoreId, bool $isAdmin, string $ids): array
    {
        $itemsQuery = Item::query();
        Item::scopeForUser($itemsQuery, $user);
        if ($ids !== '') {
            $itemsQuery->whereIn('id', \explode(',', $ids));
        } else {
            $itemsQuery->where(static function (Builder $query) use ($term): void {
                $query->where('title', 'like', '%' . $term . '%')
                    ->orWhere('sku', 'like', '%' . $term . '%');
            });
        }

        $items = $itemsQuery
            ->orderBy('title')
            ->limit(self::TAKE)
            ->get();

        if ($items->isEmpty()) {
            return [];
        }

        $itemIds = $items->map(static fn(Item $item): int => $item->getKey())->all();

        $defaultWarehouse = $user->warehouse();
        $defaultWarehouseId = (string) $defaultWarehouse->getKey();

        $storeQuantitiesByItem = [];
        $storeItemRows = StoreItem::query()
            ->select(['id', 'store_id', 'item_id', 'quantity'])
            ->whereIn('item_id', $itemIds)
            ->when(!$isAdmin, static function (Builder $query) use ($activeStoreId): void {
                $query->where('store_id', $activeStoreId ?? 0);
            })
            ->whereHas('store', static function (Builder $query) use ($user): void {
                $query->where('user_id', $user->getKey());
            })
            ->get();

        foreach ($storeItemRows as $storeItemRow) {
            $storeQuantitiesByItem[$storeItemRow->getItemId()][(string) $storeItemRow->getStoreId()]
                = (float) $storeItemRow->getQuantity();
        }

        return $items->map(static function (Item $item) use ($storeQuantitiesByItem, $defaultWarehouseId, $activeStoreId, $isAdmin): array {
            $byStore = $storeQuantitiesByItem[$item->getKey()] ?? [];

            if (!$isAdmin) {
                return [
                    'id' => $item->getKey(),
                    'title' => $item->getTitle(),
                    'sku' => $item->getSku(),
                    'unit' => $item->getUnit(),
                    'available_quantity' => $activeStoreId === null
                        ? 0
                        : ($byStore[(string) $activeStoreId] ?? 0),
                ];
            }

            return [
                'id' => $item->getKey(),
                'title' => $item->getTitle(),
                'sku' => $item->getSku(),
                'unit' => $item->getUnit(),
                'warehouse_quantity' => $byStore[$defaultWarehouseId] ?? 0,
                'store_quantity' => $activeStoreId !== null
                    ? ($byStore[(string) $activeStoreId] ?? 0)
                    : null,
                'quantities_by_store' => $byStore,
                'purchase_price' => $item->getPurchasePrice(),
            ];
        })->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Item;

use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\ItemValidity;
use App\Models\Item;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ItemIndexController
{
    use ValidatesWebRequests;

    /**
     * Default page size.
     */
    public const int TAKE = 20;

    /**
     * Show the inventory list.
     *
     * Items are user-scoped (not store-scoped), so all items are listed with
     * their total quantity across every store.
     */
    public function __invoke(Request $request): Response
    {
        $user = User::mustAuth();
        $itemValidity = ItemValidity::inject($user->getKey());

        $validated = $this->validateRequest($request, [
            'search' => $itemValidity->search()->nullable()->toArray(),
            'page' => $itemValidity->baseValidity->page()->nullable()->toArray(),
        ]);

        $search = $validated->assertNullableString('search') ?? '';

        $baseQuery = Item::query();
        Item::scopeForUser($baseQuery, $user);
        $descending = $request->query('sort') === 'desc';
        $query = Item::querySelect($baseQuery)->orderBy('title', $descending ? 'desc' : 'asc');

        if ($search !== '') {
            Item::scopeSearch($query, $search);
        }

        $paginator = $query->paginate(self::TAKE)->withQueryString();

        $items = $paginator->getCollection()->map(static fn(Item $item): array => [
            'id' => $item->getKey(),
            'title' => $item->getTitle(),
            'sku' => $item->getSku(),
            'unit' => $item->getUnit(),
            'purchase_price' => $item->getPurchasePrice(),
            'total_quantity' => $item->getTotalQuantity(),
        ])->all();

        return Inertia::render('items/Index', [
            'items' => $items,
            'search' => $search,
            'sort' => $descending ? 'desc' : 'asc',
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}

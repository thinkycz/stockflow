<?php

declare(strict_types=1);

use App\Models\Item;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\Store;
use App\Models\StoreItem;

\test('authenticated user can view item details with movement history', function (): void {
    [$user, $warehouse] = \createIsolatedUserWithWarehouse();
    $item = Item::factory()->create(['user_id' => $user->getKey()]);
    $otherItem = Item::factory()->create(['user_id' => $user->getKey()]);
    $movement = StockMovement::factory()->incoming()->create([
        'user_id' => $user->getKey(),
        'created_by' => $user->getKey(),
        'store_id' => $warehouse->getKey(),
        'total_value' => 30,
    ]);

    StockMovementItem::query()->create([
        'stock_movement_id' => $movement->getKey(),
        'item_id' => $item->getKey(),
        'quantity' => 10,
        'total' => 10,
        'quantity_before' => 0,
        'quantity_after' => 10,
        'quantity_difference' => 10,
        'adjustment_reason' => null,
    ]);
    StockMovementItem::query()->create([
        'stock_movement_id' => $movement->getKey(),
        'item_id' => $otherItem->getKey(),
        'quantity' => 20,
        'total' => 20,
        'quantity_before' => 0,
        'quantity_after' => 20,
        'quantity_difference' => 20,
        'adjustment_reason' => null,
    ]);

    $response = $this->be($user, 'users')->get("/items/{$item->getKey()}", $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('component', 'items/Show');
    $response->assertJsonPath('props.item.id', $item->getKey());
    $response->assertJsonCount(1, 'props.movements');
    \expect($response->json('props.item'))->not->toHaveKey('status');
    \expect($response->json('props.movements.0'))->not->toHaveKey('total_value');
});

\test('item show exposes the outgoing display label for warehouse dispatches', function (): void {
    [$user, $warehouse] = \createIsolatedUserWithWarehouse();
    $retail = Store::factory()->create(['user_id' => $user->getKey(), 'is_warehouse' => false]);
    $item = Item::factory()->create(['user_id' => $user->getKey()]);
    $movement = StockMovement::factory()->transfer($retail)->create([
        'user_id' => $user->getKey(),
        'source_store_id' => $warehouse->getKey(),
    ]);
    StockMovementItem::factory()->create([
        'stock_movement_id' => $movement->getKey(),
        'item_id' => $item->getKey(),
    ]);

    $response = $this->be($user, 'users')->get("/items/{$item->getKey()}", $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('props.movements.0.display_label_key', 'outgoing');
});

\test('item show includes movements from all stores', function (): void {
    [$user, $warehouse] = \createIsolatedUserWithWarehouse();
    $retail = Store::factory()->create(['user_id' => $user->getKey(), 'is_warehouse' => false]);
    $item = Item::factory()->create(['user_id' => $user->getKey()]);

    // Movement at the warehouse
    $warehouseMovement = StockMovement::factory()->incoming()->create([
        'user_id' => $user->getKey(),
        'created_by' => $user->getKey(),
        'store_id' => $warehouse->getKey(),
    ]);
    StockMovementItem::query()->create([
        'stock_movement_id' => $warehouseMovement->getKey(),
        'item_id' => $item->getKey(),
        'quantity' => 5,
        'total' => 5,
        'quantity_before' => 0,
        'quantity_after' => 5,
        'quantity_difference' => 5,
        'adjustment_reason' => null,
    ]);

    // Movement at the retail store
    $retailMovement = StockMovement::factory()->incoming()->create([
        'user_id' => $user->getKey(),
        'created_by' => $user->getKey(),
        'store_id' => $retail->getKey(),
    ]);
    StockMovementItem::query()->create([
        'stock_movement_id' => $retailMovement->getKey(),
        'item_id' => $item->getKey(),
        'quantity' => 3,
        'total' => 3,
        'quantity_before' => 0,
        'quantity_after' => 3,
        'quantity_difference' => 3,
        'adjustment_reason' => null,
    ]);

    $this->withSession(\activeStoreSession($retail));

    $response = $this->be($user, 'users')->get("/items/{$item->getKey()}", $this->inertiaHeaders());

    $response->assertOk();
    $movements = $response->json('props.movements');
    \expect($movements)->toHaveCount(2);
    \expect(\array_column($movements, 'store_id'))->toContain($warehouse->getKey(), $retail->getKey());
});

\test('item show includes total quantity across all stores', function (): void {
    [$user, $warehouse] = \createIsolatedUserWithWarehouse();
    $retail = Store::factory()->create(['user_id' => $user->getKey(), 'is_warehouse' => false]);
    $item = Item::factory()->create(['user_id' => $user->getKey()]);

    StoreItem::query()->create([
        'store_id' => $warehouse->getKey(),
        'item_id' => $item->getKey(),
        'quantity' => 4,
    ]);
    StoreItem::query()->create([
        'store_id' => $retail->getKey(),
        'item_id' => $item->getKey(),
        'quantity' => 15,
    ]);

    $this->withSession(\activeStoreSession($retail));

    $response = $this->be($user, 'users')->get("/items/{$item->getKey()}", $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('props.item.total_quantity', 19);
    $response->assertJsonPath('props.active_store.id', $retail->getKey());
    $response->assertJsonPath('props.active_store.name', $retail->getName());
    \expect($response->json('props.active_store'))->not->toHaveKey('quantity');
});

\test('item detail preserves fractional movement quantities and signed differences', function (): void {
    [$user, $warehouse] = \createIsolatedUserWithWarehouse();
    $item = Item::factory()->create(['user_id' => $user->getKey()]);
    $movement = StockMovement::factory()->create(['user_id' => $user->getKey(), 'store_id' => $warehouse->getKey(), 'type' => 'adjustment']);
    StockMovementItem::factory()->create([
        'stock_movement_id' => $movement->getKey(), 'item_id' => $item->getKey(),
        'quantity' => '0.125', 'quantity_before' => '1.375', 'quantity_after' => '1.25', 'quantity_difference' => '-0.125',
    ]);
    $this->be($user, 'users')->get('/items/' . $item->getKey(), $this->inertiaHeaders())
        ->assertOk()->assertJsonPath('props.movements.0.quantity', 0.125)
        ->assertJsonPath('props.movements.0.quantity_before', 1.375)
        ->assertJsonPath('props.movements.0.quantity_after', 1.25)
        ->assertJsonPath('props.movements.0.quantity_difference', -0.125);
});

\test('movement filters apply before pagination for tied timestamps', function (): void {
    [$user, $store] = \createIsolatedUserWithWarehouse();
    $item = Item::factory()->create(['user_id' => $user->getKey()]);
    $movements = StockMovement::factory()->incoming()->count(51)->create(['user_id' => $user->getKey(), 'store_id' => $store->getKey(), 'created_at' => '2026-03-01 09:00:00']);
    foreach ($movements as $movement) {
        StockMovementItem::query()->create(['stock_movement_id' => $movement->getKey(), 'item_id' => $item->getKey(), 'quantity' => 0.125, 'total' => 1]);
    }
    $url = '/items/' . $item->getKey();
    $this->be($user, 'users')->get($url . '?page=2&type=incoming&from=2026-03-01&to=2026-03-01', $this->inertiaHeaders())->assertOk()->assertJsonCount(1, 'props.movements')->assertJsonPath('props.movements.0.id', $movements->firstOrFail()->getKey());
    $this->get($url . '?type=adjustment', $this->inertiaHeaders())->assertJsonPath('props.pagination.total', 0);
    $this->get($url . '?from=2026-03-02', $this->inertiaHeaders())->assertJsonPath('props.pagination.total', 0);
});

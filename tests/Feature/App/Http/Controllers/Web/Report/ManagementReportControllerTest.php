<?php

declare(strict_types=1);

use App\Domain\Inventory\InventorySessionService;
use App\Models\BankStatement;
use App\Models\FinancialReport;
use App\Models\InventorySession;
use App\Models\InventorySessionItem;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\Store;
use App\Models\StoreItem;
use Database\Factories\UserFactory;
use Illuminate\Support\Carbon;

\test('management reports are available to administrators', function (string $page): void {
    [$admin] = \createIsolatedUserWithWarehouse();
    $this->be($admin, 'users')
        ->get('/reports/' . $page, $this->inertiaHeaders())
        ->assertOk()
        ->assertJsonStructure(['props' => ['rows', 'stores']]);
})->with(['variance', 'stores', 'exceptions']);

\test('management reports reject limited users and foreign locations', function (string $page): void {
    [$admin] = \createIsolatedUserWithWarehouse();
    $store = Store::factory()->create(['user_id' => $admin->getKey()]);
    $limited = UserFactory::new()->limited($store)->createOne();
    [, $foreign] = \createIsolatedUserWithWarehouse();
    $this->be($limited, 'users')
        ->get('/reports/' . $page, $this->inertiaHeaders())
        ->assertRedirect(\route('dashboard'));
    $this->be($admin, 'users')
        ->get('/reports/' . $page . '?location=' . $foreign->getKey(), $this->inertiaHeaders())
        ->assertNotFound();
})->with(['variance', 'stores', 'exceptions']);

\test(
    'variance preserves fractional costs and excludes normal consumption and reversed lines at cutoff',
    function (): void {
        [$admin, $store] = \createIsolatedUserWithWarehouse();
        $item = Item::factory()->create(['user_id' => $admin->getKey()]);
        foreach (['missing', 'damaged', 'consumption', 'stolen', 'other'] as $i => $reason) {
            $date = Carbon::parse('2026-03-01')->addDays($i);
            $session = InventorySession::factory()
                ->forStore($store)
                ->byUser($admin)
                ->create(['counted_at' => $date]);
            $count = InventorySessionItem::factory()->create([
                'session_id' => $session->getKey(),
                'item_id' => $item->getKey(),
                'quantity' => 0.875,
                'expected_quantity' => 1,
                'quantity_difference' => -0.125,
                'classification' => $reason,
            ]);
            $movement = StockMovement::factory()->create([
                'user_id' => $admin->getKey(),
                'store_id' => $store->getKey(),
                'type' => 'inventory_reconciliation',
                'occurred_at' => $date,
                'reversed_at' => match ($reason) {
                    'stolen' => '2026-03-20',
                    'damaged' => '2026-04-01',
                    default => null,
                },
            ]);
            StockMovementItem::query()->create([
                'stock_movement_id' => $movement->getKey(),
                'item_id' => $item->getKey(),
                'quantity_difference' => -0.125,
                'total' => 1.25,
                'unit_cost' => $reason === 'other' ? null : 10,
                'classification' => $reason,
                'inventory_session_item_id' => $count->getKey(),
            ]);
        }
        $this->be($admin, 'users')
            ->get('/reports/variance?period=2026-03', $this->inertiaHeaders())
            ->assertOk()
            ->assertJsonCount(3, 'props.rows')
            ->assertJsonPath('props.rows.0.value', null)
            ->assertJsonPath('props.rows.0.loss', false)
            ->assertJsonPath('props.rows.1.value', -1.25)
            ->assertJsonPath('props.rows.1.percent', -12.5)
            ->assertJsonPath('props.rows.1.recurring', true)
            ->assertJsonPath('props.trend.5.value', 2.5);
        $this->get('/reports/stores?period=2026-03', $this->inertiaHeaders())
            ->assertOk()
            ->assertJsonPath('props.rows.0.loss', 2.5);
    },
);

\test('comparison preserves closed snapshots and resolved stock exceptions disappear', function (): void {
    [$admin] = \createIsolatedUserWithWarehouse();
    $store = Store::factory()->create(['user_id' => $admin->getKey()]);
    $item = Item::factory()->create(['user_id' => $admin->getKey()]);
    $stock = StoreItem::factory()->create([
        'store_id' => $store->getKey(),
        'item_id' => $item->getKey(),
        'quantity' => 0,
    ]);
    FinancialReport::query()->create([
        'user_id' => $admin->getKey(),
        'store_id' => $store->getKey(),
        'year' => 2026,
        'month' => 3,
        'status' => 'closed',
        'snapshot' => [
            'totals' => ['profit' => 77, 'income' => 100, 'expenses' => 23],
            'expense_rows' => [['source_type' => 'wage', 'effective_amount' => 23]],
            'income_rows' => [],
        ],
    ]);
    $this->be($admin, 'users')
        ->get('/reports/stores?period=2026-03&location=' . $store->getKey(), $this->inertiaHeaders())
        ->assertOk()
        ->assertJsonPath('props.rows.0.profit', 77)
        ->assertJsonPath('props.rows.0.wages', 23)
        ->assertJsonPath('props.rows.0.rate', null);
    $this->get('/reports/exceptions', $this->inertiaHeaders())
        ->assertOk()
        ->assertJsonPath('props.rows.0.category', 'out');
    $stock->update(['quantity' => 2]);
    $this->get('/reports/exceptions', $this->inertiaHeaders())->assertJsonCount(0, 'props.rows');
});

\test('admin attention links to the affected store without moving the active store', function (): void {
    [$admin, $warehouse] = \createIsolatedUserWithWarehouse();
    $store = Store::factory()->create(['user_id' => $admin->getKey()]);
    $scope = ['user_id' => $admin->getKey(), 'store_id' => $store->getKey()];
    $bank = BankStatement::factory()->create(
        $scope + ['uploaded_by_user_id' => $admin->getKey(), 'status' => 'failed'],
    );
    $draft = \app(InventorySessionService::class)->startDraft($admin, $store);
    $this->be($admin, 'users')->withSession(\activeStoreSession($warehouse));
    $this->get('/reports/exceptions', $this->inertiaHeaders())
        ->assertOk()
        ->assertJsonPath(
            'props.rows.0.href',
            \route('bank-statements.show', [
                'bankStatement' => $bank->getKey(),
                'store_id' => $store->getKey(),
            ]),
        )
        ->assertJsonPath(
            'props.rows.1.href',
            \route('inventory-counts.index', ['store_id' => $store->getKey()]),
        );
    $this->get('/dashboard', $this->inertiaHeaders())
        ->assertOk()
        ->assertJsonPath('props.active_store.id', $warehouse->getKey());
    $partial = $this->inertiaHeaders() + [
        'X-Inertia-Partial-Component' => 'Dashboard',
        'X-Inertia-Partial-Data' => 'company_attention',
    ];
    $this->get('/dashboard', $partial)->assertOk()->assertJsonPath('props.company_attention.total', 2);
    \app(InventorySessionService::class)->cancelDraft($admin, $draft);
    $this->get('/dashboard', $partial)->assertOk()->assertJsonPath('props.company_attention.total', 1);
});

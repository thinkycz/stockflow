<?php

declare(strict_types=1);

use App\Models\AttendanceSession;
use App\Models\BankStatement;
use App\Models\Store;
use App\Models\Worker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Thinkycz\LaravelCore\Support\Resolver;

\test('movement lines have a lookup index for their parent movement', function (): void {
    \expect(Resolver::resolveSchemaBuilder()->hasIndex('stock_movement_items', ['stock_movement_id']))->toBeTrue();
});

\test(
    'management query budgets hold with a thousand items and ten thousand movement lines',
    function (): void {
        [$user] = \createIsolatedUserWithWarehouse();
        $store = Store::factory()->create(['user_id' => $user->getKey()]);
        $this->be($user, 'users')->withSession(\activeStoreSession($store));
        $scope = ['user_id' => $user->getKey(), 'store_id' => $store->getKey()];
        $bank = BankStatement::factory()->create($scope + ['uploaded_by_user_id' => $user->getKey()]);
        $now = Carbon::now()->toDateTimeString();
        $items = [];
        for ($i = 0; $i < 1000; ++$i) {
            $items[] = ['user_id' => $user->getKey(), 'title' => 'Fixture ' . $i, 'purchase_price' => 2];
        }
        DB::table('items')->insert($items);
        $ids = DB::table('items')->where('user_id', $user->getKey())->pluck('id')->all();
        DB::table('store_items')->insert(
            \array_map(
                static fn($id): array => ['item_id' => $id, 'store_id' => $store->getKey(), 'quantity' => 10],
                $ids,
            ),
        );
        for ($batch = 0; $batch < 20; ++$batch) {
            $movements = [];
            for ($i = 0; $i < 500; ++$i) {
                $movements[] = $scope + [
                    'number' => 'TEST-' . $batch . '-' . $i,
                    'type' => 'adjustment',
                    'occurred_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'total_quantity' => 1,
                    'total_value' => 2,
                ];
            }
            DB::table('stock_movements')->insert($movements);
        }
        $lines = [];
        foreach (
            DB::table('stock_movements')->where('store_id', $store->getKey())->pluck('id') as $index => $id
        ) {
            $lines[] = [
                'stock_movement_id' => $id,
                'item_id' => $ids[$index % 1000],
                'quantity_difference' => -1,
                'quantity_before' => 11,
                'quantity_after' => 10,
                'unit_cost' => 2,
                'total' => 2,
                'classification' => 'missing',
            ];
            if (\count($lines) === 500) {
                DB::table('stock_movement_items')->insert($lines);
                $lines = [];
            }
        }
        foreach (
            [
                '/dashboard' => 40,
                '/shifts' => 30,
                '/attendance/report' => 30,
                '/bank-statements/' . $bank->getKey() => 40,
                '/inventory-counts/history' => 20,
                '/reports/variance' => 20,
                '/reports/stores' => 85,
                '/reports/exceptions' => 30,
            ] as $path => $budget
        ) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = \hrtime(true);
            $response = $this->get($path, $this->inertiaHeaders())->assertOk();
            $queries = \count(DB::getQueryLog());
            DB::disableQueryLog();
            if ($path === '/reports/variance') {
                $response->assertJsonCount(10000, 'props.rows');
            }
            if ($path === '/reports/stores') {
                $response->assertJsonFragment(['loss' => 20000]);
            }
            \expect($queries)->toBeLessThanOrEqual($budget, "{$path} executed {$queries} queries");
            if (\defined('STDERR') && \in_array('--debug', $_SERVER['argv'] ?? [], true)) {
                \fwrite(
                    \STDERR,
                    \sprintf("%s %d queries %.1f ms\n", $path, $queries, (\hrtime(true) - $start) / 1e6),
                );
            }
        }
    },
);

\test('attendance and store comparisons batch breaks across workers', function (): void {
    [$user] = \createIsolatedUserWithWarehouse();
    $store = Store::factory()->create(['user_id' => $user->getKey()]);
    $this->be($user, 'users')->withSession(\activeStoreSession($store));
    $workers = Worker::factory()
        ->count(32)
        ->create(['user_id' => $user->getKey()]);
    foreach ($workers as $worker) {
        AttendanceSession::query()->create([
            'user_id' => $user->getKey(),
            'store_id' => $store->getKey(),
            'worker_id' => $worker->getKey(),
            'created_by_user_id' => $user->getKey(),
            'started_at' => '2026-03-15 09:00:00',
            'ended_at' => '2026-03-15 13:00:00',
            'hourly_rate' => 100,
        ]);
    }
    foreach (
        ['/attendance/report?month=2026-03' => 15, '/reports/stores?period=2026-03' => 85] as $path => $limit
    ) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get($path, $this->inertiaHeaders())->assertOk();
        $queries = \count(DB::getQueryLog());
        DB::disableQueryLog();
        if (\str_starts_with($path, '/attendance/')) {
            $response->assertJsonCount(32, 'props.report.rows');
        }
        \expect($queries)->toBeLessThanOrEqual($limit);
    }
});

<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Workforce\AttendanceReportService;
use App\Domain\Workforce\AttendanceService;
use App\Models\AttendanceSession;
use App\Models\BankStatement;
use App\Models\ChecklistDay;
use App\Models\InventorySession;
use App\Models\ShiftRequest;
use App\Models\Store;
use App\Models\StoreItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Support\Resolver;

final class OperationalExceptionReadService
{
    /**
     * Resolve open issues from their owning workflows.
     */
    public function __construct(
        private readonly AttendanceReportService $attendance,
        private readonly InventoryVarianceReadService $variance,
    ) {}

    /** @param array<int,Store> $stores
     * @return list<array{store_id:int,category:string,record:string,date:string|null,href:string,severity:string}>
     */
    public function rows(User $user, array $stores): array
    {
        $rows = [];
        $ids = \array_map(static fn(Store $store): int => $store->getKey(), $stores);
        if ($ids === []) {
            return [];
        }
        $url = Resolver::resolveUrlGenerator();
        $add = static function (
            int $store,
            string $category,
            string $record,
            string|null $date,
            string $href,
        ) use (&$rows): void {
            $rows[] = [
                'store_id' => $store,
                'category' => $category,
                'record' => $record,
                'date' => $date,
                'href' => $href,
                'severity' => \in_array($category, ['failed', 'stale', 'out', 'recurring'], true)
                    ? 'urgent'
                    : 'review',
            ];
        };
        foreach (
            BankStatement::query()
                ->where('user_id', $user->getKey())
                ->whereIn('store_id', $ids)
                ->whereIn('status', ['failed', 'review'])
                ->get(['id', 'store_id', 'status', 'original_name', 'created_at']) as $bank
        ) {
            $add(
                $bank->getStoreId(),
                $bank->getStatus()->value,
                $bank->getOriginalName(),
                $bank->getCreatedAt()->toDateString(),
                $url->route('bank-statements.show', [
                    'bankStatement' => $bank->getKey(),
                    'store_id' => $bank->getStoreId(),
                ]),
            );
        }
        foreach (
            InventorySession::query()
                ->where('user_id', $user->getKey())
                ->whereIn('store_id', $ids)
                ->where('status', 'draft')
                ->get(['id', 'store_id', 'created_at']) as $draft
        ) {
            $add(
                $draft->getStoreId(),
                'draft',
                '#' . $draft->getKey(),
                $draft->getCreatedAt()->toDateString(),
                $url->route('inventory-counts.index', ['store_id' => $draft->getStoreId()]),
            );
        }
        foreach (
            ShiftRequest::query()->where('user_id', $user->getKey())->whereIn('store_id', $ids)->get() as $request
        ) {
            $date = Carbon::parse($request->getDate());
            $add(
                $request->getStoreId(),
                'request',
                $request->getDate() . ' · #' . $request->getKey(),
                $request->getCreatedAt()->toDateString(),
                $url->route('shifts.index', [
                    'store_id' => $request->getStoreId(),
                    'year' => $date->year,
                    'month' => $date->month,
                ]),
            );
        }
        foreach (
            StoreItem::query()
                ->whereIn('store_id', $ids)
                ->where('quantity', '<=', 0)
                ->whereHas('item', fn($q) => $q->where('user_id', $user->getKey()))
                ->with('item')
                ->get() as $item
        ) {
            $add(
                $item->getStoreId(),
                'out',
                $item->getItem()->getTitle(),
                null,
                $url->route('stores.show', ['store' => $item->getStoreId(), 'stock' => 'out']) . '#inventory',
            );
        }
        $today = Carbon::now(AttendanceService::BUSINESS_TIMEZONE)->startOfDay();
        foreach (
            ChecklistDay::query()
                ->whereIn('store_id', $ids)
                ->whereNull('excused_at')
                ->where('date', '<=', $today->toDateString())
                ->whereHas('items', fn($q) => $q->whereNull('completed_at'))
                ->get() as $day
        ) {
            $add(
                $day->getStoreId(),
                'checklist',
                '#' . $day->getKey(),
                $day->getDate()->toDateString(),
                $day->getDate()->toDateString() === $today->toDateString()
                    ? $url->route('dashboard', ['store_id' => $day->getStoreId()]) . '#checklists'
                    : $url->route('checklists.index', [
                        'store_id' => $day->getStoreId(),
                        'tab' => 'history',
                        'day_id' => $day->getKey(),
                    ]),
            );
        }
        foreach ($stores as $store) {
            if ($store->isWarehouse()) {
                continue;
            }
            $id = $store->getKey();
            $sessions = AttendanceSession::query()
                ->where('user_id', $user->getKey())
                ->where('store_id', $id)
                ->whereNull('voided_at')
                ->where(fn($q) => $q->whereNull('ended_at')->orWhereNotNull('shift_id'))
                ->get(['id', 'worker_id', 'shift_id', 'started_at', 'ended_at', 'voided_at']);
            foreach ($sessions as $session) {
                if ($session->getEndedAt() === null && $session->getStartedAt()->lt($today)) {
                    $date = $session->getStartedAt()->setTimezone(AttendanceService::BUSINESS_TIMEZONE);
                    $add(
                        $id,
                        'stale',
                        '#' . $session->getKey(),
                        $date->toDateString(),
                        $url->route('attendance.report', [
                            'store_id' => $id,
                            'month' => $date->format('Y-m'),
                            'worker_id' => $session->getWorkerId(),
                        ]),
                    );
                }
            }
            foreach ($this->attendance->deviations($user, $store, $sessions) as $deviation) {
                if ($deviation['status'] === 'pending') {
                    $add(
                        $id,
                        'deviation',
                        '#' . $deviation['shift_id'],
                        \mb_substr($deviation['actual_started_at'], 0, 10),
                        $url->route('attendance.report', [
                            'store_id' => $id,
                            'month' => \mb_substr($deviation['actual_started_at'], 0, 7),
                        ]),
                    );
                }
            }
        }
        foreach ($this->variance->recurring($user, $ids, Carbon::now()) as $storeId => $items) {
            foreach ($items as $itemId => $line) {
                $href = $url->route('reports.variance', [
                    'location' => $storeId,
                    'item' => $itemId,
                    'period' => \mb_substr($line['date'], 0, 7),
                ]);
                $add($storeId, 'recurring', $line['title'], \mb_substr($line['date'], 0, 10), $href);
            }
        }

        return $rows;
    }
}

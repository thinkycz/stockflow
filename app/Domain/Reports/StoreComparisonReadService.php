<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Finance\FinancialReportReadService;
use App\Domain\Inventory\InventoryReportService;
use App\Domain\Statements\StatementService;
use App\Domain\Workforce\AttendanceReportService;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Support\Typer;

final class StoreComparisonReadService
{
    /**
     * Use the same calculations as individual store reports.
     */
    public function __construct(
        private readonly FinancialReportReadService $finance,
        private readonly InventoryReportService $inventory,
        private readonly StatementService $statements,
        private readonly AttendanceReportService $attendance,
        private readonly InventoryVarianceReadService $variance,
    ) {}

    /** @param array<int,Store> $stores
     * @return list<array<string,mixed>>
     */
    public function rows(User $user, array $stores, Carbon $start): array
    {
        $cutoff = $start->copy()->endOfMonth()->min(Carbon::now());
        $ids = \array_map(static fn(Store $store): int => $store->getKey(), $stores);
        $losses = $this->variance->losses($user, $ids, $start);
        $rows = [];
        foreach ($stores as $store) {
            $id = $store->getKey();
            $inventory = $this->inventory->build($user, $store, $start, $cutoff);
            $base = [
                'store_id' => $id,
                'warehouse' => $store->isWarehouse(),
                'loss' => $losses[$id]['value'] ?? 0.0,
                'unvalued' => $losses[$id]['unvalued'] ?? false,
                'consumption' => Typer::assertArray($inventory['consumption'])['value'],
                'inventory' => Typer::assertArray($inventory['current_inventory'])['value'],
                'out' => Typer::assertArray($inventory['risk'])['out'],
            ];
            if ($store->isWarehouse()) {
                $rows[] = $base;

                continue;
            }

            $statement = $this->statements->buildReport($user, $id, $start->year, $start->month);
            $financial = $this->finance->build($user, $store, $start->year, $start->month);
            $wages = 0.0;
            foreach (Typer::assertArray($financial['expense_rows']) as $row) {
                $expense = Typer::assertArray($row);
                if (($expense['source_type'] ?? null) === 'wage') {
                    $wages += Typer::parseFloat($expense['effective_amount']);
                }
            }
            $attendance = $this->attendance->build($user, $store, $start->format('Y-m'), null);
            $issues =
                \count(
                    \array_filter(
                        $attendance['rows'],
                        static fn(array $r): bool => $r['stale'] && !$r['voided'],
                    ),
                ) +
                \count(
                    \array_filter(
                        $attendance['deviations'],
                        static fn(array $r): bool => $r['status'] === 'pending',
                    ),
                );
            $revenue = $statement['totals']['total_revenue'];
            $rows[] = $base +
                Typer::assertStringKeyArray(Typer::assertArray($financial['totals'])) + [
                    'closed' => Typer::assertArray($financial['report'])['status'] === 'closed',
                    'partial' => $start->isCurrentMonth() || $start->daysInMonth > \count($statement['daily']),
                    'revenue' => $revenue,
                    'margin' => $statement['totals']['gross_margin'],
                    'wages' => \round($wages, 2),
                    'rate' => $revenue > 0 ? \round((100 * $wages) / $revenue, 2) : null,
                    'attendance' => $issues,
                ];
        }

        return $rows;
    }
}

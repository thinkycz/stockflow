<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Enums\StockMovementTypeEnum;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Thinkycz\LaravelCore\Support\Typer;

final class InventoryVarianceReadService
{
    /**
     * Classifications which represent an actual stock loss.
     */
    private const array LOSSES = ['damaged', 'missing', 'stolen'];

    /**
     * Aggregate monetary losses without loading all the detail lines for comparisons.
     *
     * @param array<int,int> $stores
     *
     * @return array<int,array{value:float,unvalued:bool}>
     */
    public function losses(User $user, array $stores, Carbon $start): array
    {
        $totals = [];
        $cutoff = $start->copy()->endOfMonth()->min(Carbon::now());
        $query = $this->changes($user, $stores, $start, $cutoff)
            ->whereIn('l.classification', self::LOSSES)
            ->where('l.quantity_difference', '<', 0)
            ->groupBy('m.store_id')
            ->select('m.store_id')
            ->selectRaw('SUM(CASE WHEN l.unit_cost IS NOT NULL THEN ABS(l.total) ELSE 0 END) AS amount')
            ->selectRaw('COUNT(*) - COUNT(l.unit_cost) AS unvalued');
        foreach ($query->get() as $row) {
            $totals[Typer::parseInt($row->store_id)] = [
                'value' => \round(Typer::parseFloat($row->amount), 2),
                'unvalued' => Typer::parseInt($row->unvalued) > 0,
            ];
        }

        return $totals;
    }

    /**
     * Each month uses its own reversal cutoff, including the previous month.
     *
     * @param array<int,int> $stores
     *
     * @return list<array{label:string,value:float,unvalued:bool}>
     */
    public function trend(User $user, array $stores, Carbon $start, int $months): array
    {
        $trend = [];
        for ($offset = $months - 1; $offset >= 0; --$offset) {
            $period = $start->copy()->subMonths($offset);
            $losses = $this->losses($user, $stores, $period);
            $trend[] = [
                'label' => $period->format('Y-m'),
                'value' => \round(\array_sum(\array_column($losses, 'value')), 2),
                'unvalued' => \in_array(true, \array_column($losses, 'unvalued'), true),
            ];
        }

        return $trend;
    }

    /** @param array<int,int> $stores
     * @return list<array{store_id:int,item_id:int,title:string,unit:string|null,date:string,classification:string,expected:float|null,counted:float|null,difference:float,percent:float|null,value:float|null,estimated:bool,loss:bool,movement_id:int,session_id:int|null,recurring:bool}>
     */
    public function rows(User $user, array $stores, Carbon $start, Carbon $cutoff, bool $detect = true): array
    {
        if ($stores === []) {
            return [];
        }
        $flags = $detect ? $this->recurring($user, $stores, $cutoff) : [];
        $lines = $this->changes($user, $stores, $start, $cutoff)
            ->leftJoin('inventory_session_items as c', 'c.id', '=', 'l.inventory_session_item_id')
            ->orderByDesc('m.occurred_at')
            ->orderByDesc('l.id')
            ->get([
                'm.id',
                'm.store_id',
                'm.occurred_at',
                'l.item_id',
                'i.title',
                'i.unit',
                'c.session_id',
                'c.expected_quantity',
                'c.quantity',
                'l.quantity_before',
                'l.quantity_after',
                'l.quantity_difference',
                'l.unit_cost',
                'l.unit_cost_estimated',
                'l.total',
                'l.classification',
            ]);
        $rows = [];
        foreach ($lines as $line) {
            $store = Typer::parseInt($line->store_id);
            $item = Typer::parseInt($line->item_id);
            $expected = Typer::parseNullableFloat($line->expected_quantity ?? $line->quantity_before);
            $difference = Typer::parseFloat($line->quantity_difference);
            $classification = Typer::assertString($line->classification);
            $rows[] = [
                'store_id' => $store,
                'item_id' => $item,
                'title' => Typer::assertString($line->title),
                'unit' => Typer::assertNullableString($line->unit),
                'date' => Typer::assertString($line->occurred_at),
                'classification' => $classification,
                'expected' => $expected,
                'counted' => Typer::parseNullableFloat($line->quantity ?? $line->quantity_after),
                'difference' => $difference,
                'percent' => $expected === null || $expected === 0.0
                        ? null
                        : \round((100 * $difference) / $expected, 2),
                'value' => $line->unit_cost === null
                        ? null
                        : ($difference < 0 ? -1 : 1) * \abs(Typer::parseFloat($line->total)),
                'estimated' => (bool) $line->unit_cost_estimated,
                'loss' => $difference < 0 && \in_array($classification, self::LOSSES, true),
                'movement_id' => Typer::parseInt($line->id),
                'session_id' => Typer::parseNullableInt($line->session_id),
                'recurring' => isset($flags[$store][$item]),
            ];
        }

        return $rows;
    }

    /**
     * Include clean counts in the last three observations and ignore reversed counts.
     *
     * @param array<int,int> $stores
     *
     * @return array<int,array<int,array{title:string,date:string}>>
     */
    public function recurring(User $user, array $stores, Carbon $cutoff): array
    {
        $counts = DB::table('inventory_session_items as c')
            ->join('inventory_sessions as s', 's.id', '=', 'c.session_id')
            ->join('items as i', 'i.id', '=', 'c.item_id')
            ->leftJoin('stock_movement_items as l', 'l.inventory_session_item_id', '=', 'c.id')
            ->leftJoin('stock_movements as m', 'm.id', '=', 'l.stock_movement_id')
            ->where('s.user_id', $user->getKey())
            ->where('i.user_id', $user->getKey())
            ->whereIn('s.store_id', $stores)
            ->where('s.status', 'closed')
            ->where('s.counted_at', '<=', $cutoff)
            ->where(
                static fn(Builder $q) => $q
                    ->whereNull('m.reversed_at')
                    ->orWhere('m.reversed_at', '>', $cutoff),
            )
            ->select([
                's.store_id',
                'c.item_id',
                'i.title',
                'c.classification',
                'c.quantity_difference',
                'm.occurred_at',
            ])
            ->selectRaw(
                'ROW_NUMBER() OVER (PARTITION BY s.store_id,c.item_id ORDER BY s.counted_at DESC,s.id DESC) AS position_in_history',
            );
        $flagged = DB::query()
            ->fromSub($counts, 'observations')
            ->where('position_in_history', '<=', 3)
            ->where('quantity_difference', '<', 0)
            ->whereNotIn('classification', ['consumption', 'initial_stock'])
            ->whereNotNull('occurred_at')
            ->groupBy('store_id', 'item_id', 'title')
            ->havingRaw('COUNT(*) >= 2')
            ->select(['store_id', 'item_id', 'title'])
            ->selectRaw('MAX(occurred_at) AS latest');
        $flags = [];
        foreach ($flagged->get() as $row) {
            $flags[Typer::parseInt($row->store_id)][Typer::parseInt($row->item_id)] = [
                'title' => Typer::assertString($row->title),
                'date' => Typer::assertString($row->latest),
            ];
        }

        return $flags;
    }

    /**
     * Report adjustments as they stood at the end of the selected period.
     *
     * @param array<int,int> $stores
     */
    private function changes(User $user, array $stores, Carbon $start, Carbon $cutoff): Builder
    {
        return DB::table('stock_movement_items as l')
            ->join('stock_movements as m', 'm.id', '=', 'l.stock_movement_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->where('m.user_id', $user->getKey())
            ->where('i.user_id', $user->getKey())
            ->whereIn('m.store_id', $stores)
            ->whereBetween('m.occurred_at', [$start, $cutoff])
            ->where(
                static fn(Builder $q) => $q
                    ->whereNull('m.reversed_at')
                    ->orWhere('m.reversed_at', '>', $cutoff),
            )
            ->where('m.type', '!=', StockMovementTypeEnum::REVERSAL->value)
            ->whereNotIn('l.classification', ['initial_stock', 'consumption']);
    }
}

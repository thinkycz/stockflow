<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    Package,
    Pencil,
    Store as StoreIcon,
    Trash2,
    History,
} from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import BackLink from '@/components/ui/BackLink.vue';
import Button from '@/components/ui/Button.vue';
import CardDescription from '@/components/ui/CardDescription.vue';
import CardHeader from '@/components/ui/CardHeader.vue';
import CardTitle from '@/components/ui/CardTitle.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Pagination from '@/components/ui/Pagination.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import MovementTypeBadge from '@/features/stock-movements/components/MovementTypeBadge.vue';
import MetricCard from '@/components/ui/MetricCard.vue';
import Sparkline from '@/components/ui/Sparkline.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { useBoundLocale } from '@/composables/useBoundLocale';
import { formatCzechDateTime } from '@/composables/useCzechDate';
import { useRoute } from '@/composables/useRoute';
import { useDialog } from '@/composables/useDialog';
import { withActionErrorToast } from '@/lib/action-errors';
import {
    formatDateTime,
    formatDate,
    formatMoney,
    formatNumber,
    formatStockQuantity,
} from '@/lib/format';

type MovementRow = {
    id: number;
    number: string;
    type:
        | 'incoming'
        | 'transfer'
        | 'consumption'
        | 'adjustment'
        | 'inventory_reconciliation'
        | 'reversal';
    display_label_key:
        | 'incoming'
        | 'outgoing'
        | 'transfer'
        | 'consumption'
        | 'adjustment'
        | 'inventory_reconciliation'
        | 'reversal';
    note: string | null;
    total_quantity: number;
    total_value: number;
    created_at: string;
    created_by: string | null;
    items: Array<{
        item_id: number;
        item_title: string;
        item_sku: string | null;
        quantity: number | null;
        total: number;
    }>;
};

type ItemSummary = {
    item_id: number;
    item_title: string;
    item_sku: string | null;
    movements_count: number;
    total_quantity: number;
    total_value: number;
};

type SparklinePoint = {
    label: string;
    value: number | null;
};

type InventoryStatus = 'ok' | 'due_soon' | 'out' | 'no_data';

type InventoryRow = {
    item_id: number;
    item_title: string;
    item_sku: string | null;
    quantity: number;
    unit: string | null;
    purchase_price: number;
    total_value: number;
    status: InventoryStatus;
    sparkline: SparklinePoint[];
    last_count_at: string | null;
    avg_daily_consumption: number;
    coverage_days: number;
    days_until_stockout: number | null;
    projected_stockout_at: string | null;
};

const props = defineProps<{
    store: {
        id: number;
        name: string;
        address: string | null;
        status: 'active' | 'inactive';
        is_warehouse?: boolean;
        notes: string | null;
        slack_channel: string | null;
    };
    inventory: InventoryRow[];
    metrics: {
        total_transfer_out_movements: number;
        total_transfer_out_value: number;
        total_received_quantity: number;
        total_received_value: number;
    };
    movements: MovementRow[];
    movements_pagination: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    items_received: ItemSummary[];
    now: string;
}>();

const { t } = useI18n();

useBoundLocale();

const route = useRoute();
const dialog = useDialog();

async function destroyStore(): Promise<void> {
    if (
        !(await dialog.confirm({
            title: `${t('common.delete')}: ${props.store.name}`,
            message: t('stores.confirm_delete'),
            confirmLabel: t('common.delete'),
            variant: 'danger',
        }))
    )
        return;
    router.delete(
        route('stores.destroy', props.store.id),
        withActionErrorToast(),
    );
}
const stock = new URLSearchParams(location.search).get('stock');
const visibleInventory = () =>
    props.inventory.filter(
        (row) =>
            !['out', 'due_soon'].includes(stock ?? '') || stock === row.status,
    );
</script>

<template>
    <AppLayout :title="store.name">
        <div class="flex flex-col gap-6">
            <div>
                <BackLink :href="route('stores.index')">
                    {{ t('stores.back_to_list') }}
                </BackLink>
            </div>

            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="flex items-start gap-4">
                    <div
                        class="flex h-14 w-14 items-center justify-center rounded-2xl bg-surface-container text-on-surface-variant"
                    >
                        <StoreIcon :size="22" />
                    </div>
                    <div>
                        <h1
                            class="font-heading text-2xl font-bold tracking-tight text-on-surface"
                        >
                            {{ store.name }}
                        </h1>
                        <div
                            class="mt-2 flex items-center gap-2 text-xs text-on-surface-variant"
                        >
                            <span v-if="store.address">{{
                                store.address
                            }}</span>
                            <span v-if="store.address">·</span>
                            <Badge
                                :variant="
                                    store.status === 'active'
                                        ? 'success'
                                        : 'neutral'
                                "
                            >
                                {{
                                    store.status === 'active'
                                        ? t('stores.status.active')
                                        : t('stores.status.inactive')
                                }}
                            </Badge>
                            <span v-if="store.slack_channel">·</span>
                            <span v-if="store.slack_channel">
                                {{ t('stores.columns.slack_channel') }}:
                                {{ store.slack_channel }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Link :href="route('stores.edit', store.id)">
                        <Button>
                            <Pencil :size="14" />
                            {{ t('common.edit') }}
                        </Button>
                    </Link>
                    <Button
                        variant="danger"
                        type="button"
                        @click="destroyStore"
                    >
                        <Trash2 :size="14" />
                        {{ t('common.delete') }}
                    </Button>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <MetricCard
                    :title="t('stores.metrics.transfer_out_movements')"
                    :value="metrics.total_transfer_out_movements"
                />
                <MetricCard
                    :title="t('stores.metrics.received_quantity')"
                    :value="
                        formatStockQuantity(metrics.total_received_quantity)
                    "
                />
                <MetricCard
                    :title="t('stores.metrics.received_value')"
                    :value="formatMoney(metrics.total_received_value)"
                />
            </div>

            <section id="inventory" class="space-y-4 scroll-mt-24">
                <Link
                    v-if="stock"
                    class="text-sm text-primary underline"
                    :href="route('stores.show', store.id)"
                    >{{ t('workflow.reset') }}</Link
                >
                <CardHeader>
                    <CardTitle>{{ t('stores.inventory') }}</CardTitle>
                    <CardDescription>{{
                        t('stores.inventory_subtitle')
                    }}</CardDescription>
                </CardHeader>
                <EmptyState
                    v-if="visibleInventory().length === 0"
                    :title="t('stores.inventory_empty')"
                />
                <DataTable v-else>
                    <thead>
                        <tr>
                            <th>{{ t('stores.columns.item') }}</th>
                            <th>{{ t('stores.columns.sku') }}</th>
                            <th class="text-right">
                                {{ t('stores.columns.total_quantity') }}
                            </th>
                            <th class="text-right">
                                {{ t('stores.columns.total_value') }}
                            </th>
                            <th>{{ t('stores.columns.status') }}</th>
                            <th>{{ t('stores.columns.sparkline') }}</th>
                            <th>{{ t('stores.columns.last_count') }}</th>
                            <th class="text-right">
                                {{ t('stores.columns.avg_daily_consumption') }}
                            </th>
                            <th class="text-right">
                                {{ t('stores.columns.days_until_stockout') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in visibleInventory()"
                            :key="row.item_id"
                        >
                            <td>
                                <details class="max-w-72">
                                    <summary
                                        class="cursor-pointer font-medium text-primary"
                                    >
                                        {{ row.item_title }}
                                    </summary>
                                    <div
                                        class="mt-2 space-y-1 whitespace-normal text-sm"
                                    >
                                        <p>
                                            {{
                                                t('workflow.basis', {
                                                    qty: formatStockQuantity(
                                                        row.quantity,
                                                    ),
                                                    rate: formatStockQuantity(
                                                        row.avg_daily_consumption,
                                                    ),
                                                    days: formatStockQuantity(
                                                        row.coverage_days,
                                                    ),
                                                })
                                            }}
                                        </p>
                                        <p>
                                            {{
                                                t(
                                                    'workflow.' +
                                                        (row.status === 'out'
                                                            ? 'depleted'
                                                            : row.coverage_days <
                                                                7
                                                              ? 'history'
                                                              : row.avg_daily_consumption <=
                                                                  0
                                                                ? 'zero'
                                                                : row.status ===
                                                                    'due_soon'
                                                                  ? 'short'
                                                                  : 'healthy'),
                                                )
                                            }}
                                        </p>
                                        <p v-if="row.projected_stockout_at">
                                            {{
                                                t('workflow.remaining', {
                                                    days: row.days_until_stockout,
                                                    date: formatDate(
                                                        row.projected_stockout_at,
                                                    ),
                                                })
                                            }}
                                        </p>
                                    </div>
                                </details>
                            </td>
                            <td class="font-mono text-xs">
                                {{ row.item_sku ?? '—' }}
                            </td>
                            <td class="text-right font-semibold">
                                {{ formatStockQuantity(row.quantity) }}
                            </td>
                            <td class="text-right">
                                {{ formatMoney(row.total_value) }}
                            </td>
                            <td>
                                <StatusBadge :status="row.status" />
                            </td>
                            <td>
                                <Sparkline
                                    :data="row.sparkline"
                                    :width="120"
                                    :height="32"
                                />
                            </td>
                            <td class="text-xs text-on-surface-variant">
                                {{ formatCzechDateTime(row.last_count_at) }}
                            </td>
                            <td
                                class="text-right text-xs text-on-surface-variant"
                            >
                                {{
                                    row.avg_daily_consumption > 0
                                        ? formatNumber(
                                              row.avg_daily_consumption,
                                              2,
                                          )
                                        : '—'
                                }}
                            </td>
                            <td
                                class="text-right text-xs text-on-surface-variant"
                            >
                                {{
                                    row.days_until_stockout !== null
                                        ? `${row.days_until_stockout} d`
                                        : '—'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
            </section>

            <section class="space-y-4">
                <CardHeader>
                    <CardTitle>
                        <span class="flex items-center gap-2">
                            <Package
                                :size="14"
                                class="text-on-surface-variant"
                            />
                            {{ t('stores.items_received') }}
                        </span>
                    </CardTitle>
                    <CardDescription>
                        {{ t('stores.items_received_subtitle') }}
                    </CardDescription>
                </CardHeader>
                <EmptyState
                    v-if="items_received.length === 0"
                    :title="t('stores.items_empty.title')"
                    :description="t('stores.items_empty.description')"
                />
                <DataTable v-else>
                    <thead>
                        <tr>
                            <th>{{ t('stores.columns.item') }}</th>
                            <th>{{ t('stores.columns.sku') }}</th>
                            <th class="text-right">
                                {{ t('stores.columns.movements') }}
                            </th>
                            <th class="text-right">
                                {{ t('stores.columns.total_quantity') }}
                            </th>
                            <th class="text-right">
                                {{ t('stores.columns.total_value') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in items_received" :key="row.item_id">
                            <td class="font-semibold text-on-surface">
                                {{ row.item_title }}
                            </td>
                            <td
                                class="font-mono text-xs text-on-surface-variant"
                            >
                                {{ row.item_sku ?? '—' }}
                            </td>
                            <td
                                class="text-right font-semibold text-on-surface"
                            >
                                {{ row.movements_count }}
                            </td>
                            <td
                                class="text-right font-semibold text-on-surface"
                            >
                                {{ formatStockQuantity(row.total_quantity) }}
                            </td>
                            <td class="text-right text-on-surface-variant">
                                {{ formatMoney(row.total_value) }}
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
            </section>

            <section class="space-y-4">
                <CardHeader>
                    <CardTitle>
                        <span class="flex items-center gap-2">
                            <History
                                :size="14"
                                class="text-on-surface-variant"
                            />
                            {{ t('stores.movement_history') }}
                        </span>
                    </CardTitle>
                </CardHeader>
                <EmptyState
                    v-if="movements.length === 0"
                    :title="t('stores.movements_empty.title')"
                    :description="t('stores.movements_empty.description')"
                />
                <DataTable v-else>
                    <thead>
                        <tr>
                            <th>
                                {{ t('stock_movements.columns.number') }}
                            </th>
                            <th>{{ t('stock_movements.columns.type') }}</th>
                            <th class="text-right">
                                {{ t('stock_movements.columns.quantity') }}
                            </th>
                            <th class="text-right">
                                {{ t('stock_movements.columns.value') }}
                            </th>
                            <th>{{ t('stock_movements.columns.date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="movement in movements" :key="movement.id">
                            <td>
                                <Link
                                    :href="
                                        route(
                                            'stock-movements.show',
                                            movement.id,
                                        )
                                    "
                                    class="font-mono text-xs font-semibold text-on-surface hover:text-primary"
                                >
                                    {{ movement.number }}
                                </Link>
                            </td>
                            <td>
                                <MovementTypeBadge
                                    :type="movement.type"
                                    :label-key="movement.display_label_key"
                                />
                            </td>
                            <td
                                class="text-right font-semibold text-on-surface"
                            >
                                {{
                                    formatStockQuantity(movement.total_quantity)
                                }}
                            </td>
                            <td class="text-right text-on-surface-variant">
                                {{ formatMoney(movement.total_value) }}
                            </td>
                            <td class="text-xs text-on-surface-variant">
                                {{ formatDateTime(movement.created_at) }}
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
                <Pagination
                    :current-page="movements_pagination.current_page"
                    :last-page="movements_pagination.last_page"
                    :total="movements_pagination.total"
                    :per-page="movements_pagination.per_page"
                    :base-url="route('stores.show', store.id)"
                />
            </section>
        </div>
    </AppLayout>
</template>

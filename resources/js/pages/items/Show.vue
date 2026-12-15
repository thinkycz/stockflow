<script setup lang="ts">
import Select from '@/components/ui/Select.vue';
import FilterField from '@/components/ui/FilterField.vue';
import HistoryPagination, {
    type HistoryPage,
} from '@/components/ui/HistoryPagination.vue';

import { useForm } from '@inertiajs/vue3';
import Input from '@/components/ui/Input.vue';
import { Link } from '@inertiajs/vue3';
import {
    Pencil,
    Boxes,
    FileText,
    History,
    Store as StoreIcon,
} from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import BackLink from '@/components/ui/BackLink.vue';
import Button from '@/components/ui/Button.vue';
import CardContent from '@/components/ui/CardContent.vue';
import CardDescription from '@/components/ui/CardDescription.vue';
import CardHeader from '@/components/ui/CardHeader.vue';
import CardTitle from '@/components/ui/CardTitle.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import MovementTypeBadge from '@/features/stock-movements/components/MovementTypeBadge.vue';
import MetricCard from '@/components/ui/MetricCard.vue';
import { useBoundLocale } from '@/composables/useBoundLocale';
import { formatDateTime, formatMoney, formatStockQuantity } from '@/lib/format';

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
    store_id: number | null;
    total_quantity: number;
    quantity: number | null;
    quantity_before: number | null;
    quantity_after: number | null;
    quantity_difference: number | null;
    adjustment_reason: string | null;
    created_at: string;
};

type StoreQuantityRow = {
    store_id: number;
    store_name: string;
    is_warehouse: boolean;
    quantity: number;
};

const props = defineProps<{
    pagination: HistoryPage;
    item: {
        id: number;
        title: string;
        sku: string | null;
        unit: string | null;
        total_quantity: number;
        purchase_price: number;
        total_value: number;
        description: string | null;
    };
    store_quantities: StoreQuantityRow[];
    movements: MovementRow[];
    filters: { from: string | null; to: string | null; type: string | null };
    active_store: {
        id: number;
        name: string;
    } | null;
}>();

const { t } = useI18n();

useBoundLocale();
const form = useForm({
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    type: props.filters.type ?? '',
});
</script>

<template>
    <AppLayout :title="item.title">
        <div class="flex flex-col gap-6">
            <div>
                <BackLink :href="route('items.index')">
                    {{ t('items.back_to_inventory') }}
                </BackLink>
            </div>

            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="flex items-start gap-4">
                    <div
                        class="flex h-14 w-14 items-center justify-center rounded-2xl bg-surface-container text-on-surface-variant"
                    >
                        <Boxes :size="22" />
                    </div>
                    <div>
                        <h1
                            class="font-heading text-2xl font-bold tracking-tight text-on-surface"
                        >
                            {{ item.title }}
                        </h1>
                        <div
                            class="mt-2 flex items-center gap-2 text-xs text-on-surface-variant"
                        >
                            <Badge variant="neutral">
                                {{ item.sku ?? t('items.no_sku') }}
                            </Badge>
                            <span v-if="item.unit">·</span>
                            <span v-if="item.unit">{{ item.unit }}</span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        :href="
                            route('stock-movements.create', {
                                type: 'adjustment',
                                item_id: item.id,
                            })
                        "
                    >
                        <Button variant="secondary">
                            <FileText :size="14" />
                            {{ t('items.adjust_stock') }}
                        </Button>
                    </Link>
                    <Link :href="route('items.edit', item.id)">
                        <Button>
                            <Pencil :size="14" />
                            {{ t('common.edit') }}
                        </Button>
                    </Link>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <MetricCard
                    :title="t('items.columns.quantity')"
                    :value="formatStockQuantity(item.total_quantity)"
                    :description="item.unit ?? undefined"
                />
                <MetricCard
                    :title="t('items.metrics.unit_price')"
                    :value="formatMoney(item.purchase_price)"
                />
                <MetricCard
                    :title="t('items.metrics.total_value')"
                    :value="formatMoney(item.total_value)"
                />
            </div>

            <section class="space-y-4">
                <CardHeader>
                    <CardTitle>{{ t('items.store_quantities') }}</CardTitle>
                    <CardDescription>{{
                        t('items.store_quantities_subtitle')
                    }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <EmptyState
                        v-if="store_quantities.length === 0"
                        :title="t('items.no_store_stock')"
                    />
                    <DataTable v-else>
                        <thead>
                            <tr>
                                <th>{{ t('stores.columns.name') }}</th>
                                <th class="text-right">
                                    {{ t('items.metrics.quantity') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in store_quantities"
                                :key="row.store_id"
                                :class="
                                    active_store &&
                                    row.store_id === active_store.id
                                        ? 'bg-primary/5'
                                        : ''
                                "
                            >
                                <td>
                                    <span class="flex items-center gap-2">
                                        <StoreIcon
                                            v-if="
                                                active_store &&
                                                row.store_id === active_store.id
                                            "
                                            :size="12"
                                            class="text-primary"
                                        />
                                        {{ row.store_name }}
                                        <Badge
                                            v-if="row.is_warehouse"
                                            variant="neutral"
                                            class="ml-1"
                                        >
                                            {{ t('stores.warehouse') }}
                                        </Badge>
                                        <Badge
                                            v-if="
                                                active_store &&
                                                row.store_id === active_store.id
                                            "
                                            variant="success"
                                            class="ml-1"
                                        >
                                            {{ t('items.active_store') }}
                                        </Badge>
                                    </span>
                                </td>
                                <td class="text-right font-semibold">
                                    {{ formatStockQuantity(row.quantity) }}
                                </td>
                            </tr>
                        </tbody>
                    </DataTable>
                </CardContent>
            </section>

            <section class="space-y-4">
                <CardHeader>
                    <CardTitle>
                        <span class="flex items-center gap-2">
                            <History
                                :size="14"
                                class="text-on-surface-variant"
                            />
                            {{ t('items.movement_history') }}
                        </span>
                    </CardTitle>
                    <CardDescription>
                        {{ t('items.movement_history_subtitle') }}
                    </CardDescription>
                </CardHeader>
                <form
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="
                        form.get(route('items.show', item.id), {
                            preserveScroll: true,
                            preserveState: false,
                        })
                    "
                >
                    <FilterField
                        v-for="field in ['from', 'to'] as const"
                        :key="field"
                        :for="'history-' + field"
                        :label="t('inventory_counts.history.filter.' + field)"
                        ><Input
                            :id="'history-' + field"
                            v-model="form[field]"
                            type="date"
                    /></FilterField>
                    <FilterField
                        for="history-type"
                        :label="t('stock_movements.columns.type')"
                        ><Select
                            id="history-type"
                            v-model="form.type"
                            :options="[
                                {
                                    value: '',
                                    label: t(
                                        'stock_movements.filter.all_types',
                                    ),
                                },
                                ...[
                                    'incoming',
                                    'transfer',
                                    'consumption',
                                    'adjustment',
                                    'inventory_reconciliation',
                                    'reversal',
                                ].map((value) => ({
                                    value,
                                    label: t('stock_movements.types.' + value),
                                })),
                            ]"
                    /></FilterField>
                    <Button type="submit">{{ t('common.apply') }}</Button>
                </form>
                <p
                    v-if="Object.keys($page.props.errors).length"
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ t('management.invalid') }}
                </p>
                <EmptyState
                    v-if="movements.length === 0"
                    :title="t('items.movements_empty.title')"
                    :description="t('items.movements_empty.description')"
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
                                    movement.type === 'adjustment'
                                        ? formatStockQuantity(
                                              movement.quantity_difference ?? 0,
                                          )
                                        : formatStockQuantity(
                                              movement.quantity ?? 0,
                                          )
                                }}
                            </td>
                            <td class="text-xs text-on-surface-variant">
                                {{ formatDateTime(movement.created_at) }}
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
                <HistoryPagination
                    :page="pagination"
                    :base-url="route('items.show', item.id)"
                    :filters="filters"
                />
            </section>
        </div>
    </AppLayout>
</template>

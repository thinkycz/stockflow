<script setup lang="ts">
import HistoryPagination, {
    type HistoryPage,
} from '@/components/ui/HistoryPagination.vue';

import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import BackLink from '@/components/ui/BackLink.vue';
import Card from '@/components/ui/Card.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import Select from '@/components/ui/Select.vue';
import StoreContextIndicator from '@/components/ui/StoreContextIndicator.vue';
import { useBoundLocale } from '@/composables/useBoundLocale';
import {
    formatCzechDate,
    formatCzechDateTime,
} from '@/composables/useCzechDate';
import { useRoute } from '@/composables/useRoute';

type Session = {
    id: number;
    counted_at: string;
    note: string | null;
    created_by: number | null;
    created_by_email: string | null;
    item_count: number;
};

const props = defineProps<{
    pagination: HistoryPage;
    store: { id: number; name: string } | null;
    items: Array<{ id: number; title: string }>;
    rows: Session[];
    filters: {
        store_id: number | null;
        item_id: number | null;
        from: string;
        to: string;
    };
    is_admin: boolean;
}>();

const { t } = useI18n();
const route = useRoute();

useBoundLocale();

const fromInput = ref<string>(props.filters.from);
const toInput = ref<string>(props.filters.to);
let dateTimer: ReturnType<typeof setTimeout> | null = null;

function selectItem(value: string | number | null | undefined): void {
    const itemId =
        value === null || value === undefined || value === ''
            ? null
            : Number(value);
    router.get(
        route('inventory-counts.history'),
        {
            store_id: props.filters.store_id,
            item_id: itemId,
            from: fromInput.value,
            to: toInput.value,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function applyRange(): void {
    router.get(
        route('inventory-counts.history'),
        {
            store_id: props.filters.store_id,
            item_id: props.filters.item_id,
            from: fromInput.value,
            to: toInput.value,
        },
        { preserveState: true, preserveScroll: true },
    );
}

watch([fromInput, toInput], () => {
    if (dateTimer !== null) {
        clearTimeout(dateTimer);
    }
    dateTimer = setTimeout(applyRange, 300);
});

const totals = computed(() => ({
    count: props.pagination.total,
}));
</script>

<template>
    <AppLayout :title="t('inventory_counts.history.title')">
        <div class="flex flex-col gap-6">
            <header
                class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
            >
                <div>
                    <BackLink :href="route('inventory-counts.index')">
                        {{ t('inventory_counts.title') }}
                    </BackLink>
                    <h1
                        class="mt-2 font-heading text-2xl font-bold tracking-tight text-on-surface"
                    >
                        {{ t('inventory_counts.history.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-on-surface-variant">
                        {{ t('inventory_counts.history.subtitle') }}
                    </p>
                    <StoreContextIndicator />
                </div>
            </header>

            <Card padded>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="space-y-2">
                        <Label for="history_item_id">
                            {{ t('inventory_counts.history.filter.item') }}
                        </Label>
                        <Select
                            id="history_item_id"
                            :model-value="
                                props.filters.item_id !== null
                                    ? String(props.filters.item_id)
                                    : ''
                            "
                            :options="[
                                {
                                    value: '',
                                    label: t(
                                        'inventory_counts.history.filter.all_items',
                                    ),
                                },
                                ...items.map((i) => ({
                                    value: String(i.id),
                                    label: i.title,
                                })),
                            ]"
                            @update:model-value="selectItem"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="history_from">
                            {{ t('inventory_counts.history.filter.from') }}
                        </Label>
                        <Input
                            id="history_from"
                            v-model="fromInput"
                            type="date"
                        />
                    </div>
                    <div class="space-y-2">
                        <Label for="history_to">
                            {{ t('inventory_counts.history.filter.to') }}
                        </Label>
                        <Input id="history_to" v-model="toInput" type="date" />
                    </div>
                </div>
            </Card>

            <section class="space-y-4">
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-on-surface-variant"
                >
                    <span>
                        <strong class="font-semibold text-on-surface">{{
                            totals.count
                        }}</strong>
                        {{ t('inventory_counts.history.sessions_label') }} ·
                        {{ formatCzechDate(props.filters.from) }} –
                        {{ formatCzechDate(props.filters.to) }}
                    </span>
                </div>

                <p
                    v-if="Object.keys($page.props.errors).length"
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ t('management.invalid') }}
                </p>
                <EmptyState
                    v-if="props.rows.length === 0"
                    :title="t('inventory_counts.history.empty.title')"
                    :description="
                        t('inventory_counts.history.empty.description')
                    "
                />

                <DataTable v-else density="compact">
                    <thead>
                        <tr>
                            <th class="min-w-[10rem] text-left">
                                {{
                                    t(
                                        'inventory_counts.history.columns.counted_at',
                                    )
                                }}
                            </th>
                            <th class="min-w-[8rem] text-right">
                                {{
                                    t(
                                        'inventory_counts.history.columns.item_count',
                                    )
                                }}
                            </th>
                            <th class="min-w-[14rem] text-left">
                                {{ t('inventory_counts.history.columns.note') }}
                            </th>
                            <th class="min-w-[14rem] text-left">
                                {{
                                    t(
                                        'inventory_counts.history.columns.created_by',
                                    )
                                }}
                            </th>
                            <th class="min-w-[8rem] text-right">
                                {{ t('inventory_counts.history.columns.open') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in props.rows" :key="row.id">
                            <td
                                class="font-mono text-xs text-on-surface-variant"
                            >
                                {{ formatCzechDateTime(row.counted_at) }}
                            </td>
                            <td
                                class="text-right font-semibold text-on-surface"
                            >
                                {{ row.item_count }}
                            </td>
                            <td class="text-xs text-on-surface-variant">
                                {{ row.note ?? '—' }}
                            </td>
                            <td class="text-xs text-on-surface-variant">
                                {{ row.created_by_email ?? '—' }}
                            </td>
                            <td class="text-right">
                                <Link
                                    :href="
                                        route('inventory-counts.show', {
                                            session: row.id,
                                        })
                                    "
                                >
                                    <Button variant="secondary">
                                        {{ t('inventory_counts.history.open') }}
                                        →
                                    </Button>
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
                <HistoryPagination
                    :page="pagination"
                    :base-url="route('inventory-counts.history')"
                    :filters="filters"
                />
            </section>
        </div>
    </AppLayout>
</template>

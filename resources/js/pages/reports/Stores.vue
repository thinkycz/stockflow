<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useRoute } from '@/composables/useRoute';
import ManagementReport from '@/features/reports/ManagementReport.vue';
import {
    metrics,
    retailTotals,
    type Comparison,
    type Context,
    type Metric,
} from '@/features/reports/management';
import Button from '@/components/ui/Button.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { formatMoney, formatNumber } from '@/lib/format';
const props = defineProps<
    Context & { rows: Comparison[]; previous: Comparison[] }
>();
const route = useRoute(),
    { t } = useI18n();
const sort = ref<Metric>('revenue'),
    asc = ref(false);
const totals = computed(() => retailTotals(props.rows)),
    prior = computed(() => retailTotals(props.previous));
const previousById = computed(
    () => new Map(props.previous.map((r) => [r.store_id, r])),
);
const sorted = computed(() =>
    [...props.rows].sort(
        (a, b) =>
            Number(a.warehouse) - Number(b.warehouse) ||
            ((a[sort.value] ?? 0) - (b[sort.value] ?? 0)) *
                (asc.value ? 1 : -1),
    ),
);
function order(k: Metric) {
    asc.value = sort.value === k ? !asc.value : false;
    sort.value = k;
}
function format(k: Metric, value?: number | null) {
    if (value == null) return '—';
    return k === 'rate'
        ? formatNumber(value, 2) + '%'
        : ['out', 'attendance'].includes(k)
          ? formatNumber(value)
          : formatMoney(value);
}
</script>
<template>
    <ManagementReport name="stores" :context="props">
        <EmptyState v-if="!rows.length" :title="t('management.empty')" />
        <template v-else>
            <p class="text-sm text-on-surface-variant">
                {{ t('management.compare') }}
            </p>
            <DataTable density="compact"
                ><thead>
                    <tr>
                        <th>{{ t('management.store') }}</th>
                        <th
                            v-for="k in metrics"
                            :key="k"
                            :aria-sort="
                                sort === k
                                    ? asc
                                        ? 'ascending'
                                        : 'descending'
                                    : 'none'
                            "
                        >
                            <Button
                                variant="ghost"
                                size="compact"
                                class="h-auto whitespace-normal px-0"
                                @click="order(k)"
                                >{{ t('management.' + k) }}
                                {{
                                    sort === k ? (asc ? '↑' : '↓') : '↕'
                                }}</Button
                            >
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-if="rows.some((r) => !r.warehouse)"
                        class="bg-primary/5 font-semibold"
                    >
                        <td>{{ t('management.retail') }}</td>
                        <td v-for="k in metrics" :key="k">
                            {{ format(k, totals[k])
                            }}<small
                                class="block font-normal text-on-surface-variant"
                                >{{ format(k, prior[k]) }}</small
                            >
                        </td>
                    </tr>
                    <tr v-for="r in sorted" :key="r.store_id">
                        <td>
                            <Link
                                class="font-semibold text-primary hover:underline"
                                :href="
                                    route('reports.index', {
                                        store_id: r.store_id,
                                        year: period.slice(0, 4),
                                        month: Number(period.slice(5)),
                                    })
                                "
                                >{{
                                    stores.find((s) => s.id === r.store_id)
                                        ?.name
                                }}
                                ↗</Link
                            >
                            <small class="block">{{
                                t(
                                    'management.' +
                                        (r.warehouse
                                            ? 'warehouse'
                                            : r.closed
                                              ? 'closed'
                                              : 'live'),
                                )
                            }}</small>
                            <small v-if="r.partial" class="block">{{
                                t('management.partial')
                            }}</small
                            ><small v-if="r.unvalued" class="block">{{
                                t('management.unvalued')
                            }}</small>
                        </td>
                        <td v-for="k in metrics" :key="k" class="tabular-nums">
                            {{ format(k, r[k])
                            }}<small class="block text-on-surface-variant">{{
                                format(k, previousById.get(r.store_id)?.[k])
                            }}</small>
                        </td>
                    </tr>
                </tbody></DataTable
            ></template
        >
    </ManagementReport>
</template>

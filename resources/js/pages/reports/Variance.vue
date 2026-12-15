<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useRoute } from '@/composables/useRoute';
import ManagementReport from '@/features/reports/ManagementReport.vue';
import {
    loss,
    rankedItems,
    type Context,
    type Variance,
} from '@/features/reports/management';
import Chart from '@/components/ui/Chart.vue';
import { useReportPage } from '@/features/reports/useReportPage';
import ReportPager from '@/features/reports/ReportPager.vue';
import Card from '@/components/ui/Card.vue';
import Button from '@/components/ui/Button.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Select from '@/components/ui/Select.vue';
import FilterField from '@/components/ui/FilterField.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import MetricCard from '@/components/ui/MetricCard.vue';
import {
    formatMoney,
    formatStockQuantity,
    formatNumber,
    formatDate,
} from '@/lib/format';
const props = defineProps<
    Context & {
        rows: Variance[];
        previous: Variance[];
        trend: { label: string; value: number; unvalued: boolean }[];
    }
>();
const route = useRoute(),
    { t } = useI18n();
const item = ref(props.item ? String(props.item) : ''),
    reason = ref(''),
    direction = ref('');
const all = computed(() => [...props.rows, ...props.previous]);
const items = computed(() =>
    Array.from(
        new Map(all.value.map((r) => [String(r.item_id), r.title])),
        ([value, label]) => ({ value, label }),
    ).sort((a, b) => a.label.localeCompare(b.label)),
);
const reasons = computed(() =>
    Array.from(new Set(all.value.map((r) => r.classification))),
);
function matches(r: Variance) {
    return (
        (!item.value || r.item_id === Number(item.value)) &&
        (!reason.value || r.classification === reason.value) &&
        (!direction.value ||
            (direction.value === 'positive'
                ? r.difference > 0
                : r.difference < 0))
    );
}
const lines = computed(() => props.rows.filter(matches)),
    prior = computed(() => props.previous.filter(matches));
const ranking = computed(() => rankedItems(lines.value, prior.value));
const rankedPage = useReportPage(ranking);
const detailPage = useReportPage(lines);
const amount = (sign: number) =>
    lines.value.reduce(
        (sum, r) =>
            sum + (Math.sign(r.value ?? 0) === sign ? (r.value ?? 0) : 0),
        0,
    );
const store = (id: number) => props.stores.find((s) => s.id === id)?.name;
const quantity = (n: number | null) =>
    n === null ? '—' : formatStockQuantity(n);
</script>
<template>
    <ManagementReport name="variance" :context="props">
        <div class="flex flex-wrap gap-3">
            <FilterField
                for="item"
                :label="t('management.item')"
                class="max-w-full"
                ><Select
                    id="item"
                    v-model="item"
                    :options="[
                        { value: '', label: t('management.all') },
                        ...items,
                    ]"
            /></FilterField>
            <FilterField for="reason" :label="t('management.category')"
                ><Select
                    id="reason"
                    v-model="reason"
                    :options="[
                        { value: '', label: t('management.all') },
                        ...reasons.map((k) => ({
                            value: k,
                            label: t('stock_movements.reasons.' + k),
                        })),
                    ]"
            /></FilterField>
            <FilterField for="direction" :label="t('management.direction')"
                ><Select
                    id="direction"
                    v-model="direction"
                    :options="[
                        { value: '', label: t('management.all') },
                        ...['positive', 'negative'].map((k) => ({
                            value: k,
                            label: t('management.' + k),
                        })),
                    ]"
            /></FilterField>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <MetricCard
                :title="t('management.loss')"
                :value="formatMoney(loss(lines))"
                :description="
                    t('management.previous') + ' ' + formatMoney(loss(prior))
                "
            />
            <MetricCard
                :title="t('management.negative')"
                :value="formatMoney(amount(-1))"
            />
            <MetricCard
                :title="t('management.positive')"
                :value="formatMoney(amount(1))"
            />
            <MetricCard
                :title="t('management.recurring')"
                :value="ranking.filter((r) => r.latest.recurring).length"
            />
        </div>
        <p
            v-if="
                trend.some((m) => m.unvalued) ||
                [...lines, ...prior].some((r) => r.value === null)
            "
            class="text-sm"
        >
            {{ t('management.unvalued') }}
        </p>
        <Chart
            v-if="trend.some((m) => m.value > 0)"
            type="bar"
            currency
            :title="t('management.trend')"
            :data="trend" />
        <EmptyState v-if="!lines.length" :title="t('management.empty')" />
        <template v-else>
            <Card
                ><h2 class="mb-3 font-semibold">
                    {{ t('management.category') }}
                </h2>
                <div class="flex flex-wrap gap-5">
                    <div
                        v-for="k in reasons.filter((key) =>
                            lines.some((r) => r.classification === key),
                        )"
                        :key="k"
                        class="text-sm"
                    >
                        {{ t('stock_movements.reasons.' + k) }}
                        <strong>{{
                            formatMoney(
                                lines.reduce(
                                    (sum, r) =>
                                        sum +
                                        (r.classification === k
                                            ? (r.value ?? 0)
                                            : 0),
                                    0,
                                ),
                            )
                        }}</strong>
                    </div>
                </div></Card
            >
            <h2 class="font-heading text-lg font-semibold">
                {{ t('management.rank') }}
            </h2>
            <DataTable
                ><thead>
                    <tr>
                        <th
                            v-for="k in [
                                'item',
                                'store',
                                'frequency',
                                'last',
                                'impact',
                                'loss',
                                'previous',
                            ]"
                            :key="k"
                        >
                            {{ t('management.' + k) }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rankedPage.visible.value" :key="r.key">
                        <td>
                            <Button
                                variant="ghost"
                                size="compact"
                                class="h-auto whitespace-normal px-0 font-medium text-primary hover:underline"
                                @click="item = String(r.latest.item_id)"
                                >{{ r.latest.title }}</Button
                            ><small v-if="r.latest.recurring" class="block">{{
                                t('management.recurring')
                            }}</small>
                        </td>
                        <td>{{ store(r.latest.store_id) }}</td>
                        <td>{{ r.frequency }}</td>
                        <td>{{ formatDate(r.latest.date.slice(0, 10)) }}</td>
                        <td>{{ formatMoney(r.impact) }}</td>
                        <td :class="r.loss > r.prior ? 'text-red-700' : ''">
                            {{ formatMoney(r.loss) }}
                            {{ r.loss > r.prior ? '↑' : '' }}
                        </td>
                        <td>{{ formatMoney(r.prior) }}</td>
                    </tr>
                </tbody></DataTable
            ><ReportPager :pager="rankedPage" />
            <h2 class="font-heading text-lg font-semibold">
                {{ t('management.record') }}
            </h2>
            <DataTable density="compact"
                ><thead>
                    <tr>
                        <th
                            v-for="k in [
                                'record',
                                'store',
                                'item',
                                'category',
                                'expected',
                                'counted',
                                'difference',
                                'percent',
                                'value',
                            ]"
                            :key="k"
                        >
                            {{ t('management.' + k) }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="r in detailPage.visible.value"
                        :key="r.movement_id + '-' + r.item_id"
                    >
                        <td>
                            <Link
                                class="text-primary hover:underline"
                                :href="
                                    route('stock-movements.show', r.movement_id)
                                "
                                >{{ formatDate(r.date.slice(0, 10)) }} ↗</Link
                            ><Link
                                v-if="r.session_id"
                                class="block text-primary hover:underline"
                                :href="
                                    route('inventory-counts.show', {
                                        session: r.session_id,
                                        store_id: r.store_id,
                                    })
                                "
                                >{{ t('inventory_counts.title') }} #{{
                                    r.session_id
                                }}</Link
                            >
                        </td>
                        <td>{{ store(r.store_id) }}</td>
                        <td>{{ r.title }} {{ r.unit }}</td>
                        <td>
                            {{
                                t('stock_movements.reasons.' + r.classification)
                            }}
                        </td>
                        <td>{{ quantity(r.expected) }}</td>
                        <td>{{ quantity(r.counted) }}</td>
                        <td>{{ quantity(r.difference) }}</td>
                        <td>
                            {{
                                r.percent === null
                                    ? '—'
                                    : formatNumber(r.percent, 2) + '%'
                            }}
                        </td>
                        <td>
                            {{ r.estimated ? '≈ ' : ''
                            }}{{ formatMoney(r.value) }}
                        </td>
                    </tr>
                </tbody></DataTable
            ><ReportPager :pager="detailPage" /> </template
    ></ManagementReport>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ManagementReport from '@/features/reports/ManagementReport.vue';
import type { Context, Issue } from '@/features/reports/management';
import { useReportPage } from '@/features/reports/useReportPage';
import ReportPager from '@/features/reports/ReportPager.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Select from '@/components/ui/Select.vue';
import FilterField from '@/components/ui/FilterField.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { formatDate } from '@/lib/format';
const props = defineProps<Context & { rows: Issue[] }>();
const { t } = useI18n();
const category = ref(''),
    severity = ref('');
const categories = computed(() =>
    Array.from(new Set(props.rows.map((r) => r.category))),
);
const visible = computed(() =>
    props.rows
        .filter(
            (r) =>
                (!category.value || r.category === category.value) &&
                (!severity.value || severity.value === r.severity),
        )
        .sort(
            (a, b) =>
                b.severity.localeCompare(a.severity) ||
                (a.date ?? '9999').localeCompare(b.date ?? '9999'),
        ),
);
function age(date: string) {
    return Math.max(
        0,
        Math.round((Date.parse(props.today) - Date.parse(date)) / 86400000),
    );
}
const page = useReportPage(visible);
</script>
<template>
    <ManagementReport name="exceptions" :context="props">
        <div class="flex flex-wrap gap-3">
            <FilterField for="category" :label="t('management.category')"
                ><Select
                    id="category"
                    v-model="category"
                    :options="[
                        { value: '', label: t('management.all') },
                        ...categories.map((k) => ({
                            value: k,
                            label: t('management.' + k),
                        })),
                    ]"
            /></FilterField>
            <FilterField for="severity" :label="t('management.severity')"
                ><Select
                    id="severity"
                    v-model="severity"
                    :options="[
                        { value: '', label: t('management.all') },
                        ...['urgent', 'review'].map((k) => ({
                            value: k,
                            label: t('management.priority_' + k),
                        })),
                    ]"
            /></FilterField>
        </div>
        <EmptyState v-if="!visible.length" :title="t('management.empty')" />
        <DataTable v-else
            ><thead>
                <tr>
                    <th
                        v-for="k in [
                            'severity',
                            'store',
                            'category',
                            'record',
                            'age',
                        ]"
                        :key="k"
                    >
                        {{ t('management.' + k) }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(r, i) in page.visible.value" :key="i">
                    <td
                        :class="
                            r.severity === 'urgent'
                                ? 'font-medium text-red-700'
                                : ''
                        "
                    >
                        {{ t('management.priority_' + r.severity) }}
                    </td>
                    <td>{{ stores.find((s) => s.id === r.store_id)?.name }}</td>
                    <td>{{ t('management.' + r.category) }}</td>
                    <td>
                        <Link
                            class="break-all font-medium text-primary hover:underline"
                            :href="r.href"
                            >{{ r.record }} ↗</Link
                        >
                    </td>
                    <td>
                        {{
                            r.date
                                ? formatDate(r.date) + ' · ' + age(r.date)
                                : '—'
                        }}
                    </td>
                </tr>
            </tbody></DataTable
        >
        <ReportPager :pager="page"
    /></ManagementReport>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { formatMoney } from '@/lib/format';
defineProps<{
    reportTotals: { actual: number; planned: number; wage: number };
    duration: (seconds: number) => string;
}>();
const { t } = useI18n();
</script>
<template>
    <div
        class="mt-5 grid gap-3 border-t border-outline-glass pt-5 sm:grid-cols-3"
    >
        <div class="rounded-xl bg-surface-container-low p-4">
            <p class="text-xs font-semibold text-on-surface-variant">
                {{ t('attendance.report.total_actual') }}
            </p>
            <p class="mt-1 text-xl font-bold">
                {{ duration(reportTotals.actual) }}
            </p>
        </div>
        <div class="rounded-xl bg-surface-container-low p-4">
            <p class="text-xs font-semibold text-on-surface-variant">
                {{ t('attendance.report.total_planned') }}
            </p>
            <p class="mt-1 text-xl font-bold">
                {{ duration(reportTotals.planned) }}
            </p>
        </div>
        <div class="rounded-xl bg-surface-container-low p-4">
            <p class="text-xs font-semibold text-on-surface-variant">
                {{ t('attendance.report.total_wage') }}
            </p>
            <p class="mt-1 text-xl font-bold">
                {{ formatMoney(reportTotals.wage) }}
            </p>
        </div>
    </div>
</template>

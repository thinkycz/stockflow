<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from '@/components/ui/DataTable.vue';
import PayrollPdfActions from '@/features/payroll/components/PayrollPdfActions.vue';
import { formatDate, formatMoney } from '@/lib/format';
import { isStandaloneDisplay } from '@/lib/pwa-display';
import type { PayrollReport } from '@/features/payroll/types';

const props = defineProps<{
    active_store: { id: number; name: string };
    payroll_report: PayrollReport;
    simple: boolean;
    worker_id: number | null;
}>();

const { t } = useI18n();
const standalone = isStandaloneDisplay();
const filters = computed(() => ({
    store_id: props.active_store.id,
    year: props.payroll_report.year,
    month: props.payroll_report.month,
}));
const pdfHref = computed(() =>
    window.route(
        'payroll.print',
        {
            ...filters.value,
            worker_id: props.worker_id,
            simple: props.simple ? 1 : null,
            format: 'pdf',
        },
        false,
    ),
);
const filename = computed(
    () =>
        `payslips-${filters.value.year}-${String(filters.value.month).padStart(2, '0')}.pdf`,
);
const workerDetail = computed(
    () => props.worker_id !== null && props.payroll_report.payslips.length > 0,
);
const backHref = computed(() =>
    workerDetail.value
        ? window.route('payroll.show', {
              ...filters.value,
              worker: props.worker_id,
          })
        : window.route('payroll.index', filters.value),
);

function duration(seconds: number | null): string {
    if (seconds === null) return '—';
    const minutes = Math.round(Math.abs(seconds) / 60);
    const sign = seconds < 0 ? '−' : '';
    return (
        sign +
        String(Math.floor(minutes / 60)) +
        ':' +
        String(minutes % 60).padStart(2, '0')
    );
}

function date(value: string): string {
    return formatDate(value);
}

onMounted(async () => {
    if (standalone || props.payroll_report.payslips.length === 0) return;
    await nextTick();
    window.print();
});
</script>

<template>
    <Head :title="t('payroll.print_title')" />
    <main class="mx-auto max-w-5xl bg-white p-4 text-black sm:p-8">
        <nav
            v-if="standalone"
            class="mb-6 space-y-3 border-b pb-4 print:hidden"
        >
            <Link
                :href="backHref"
                class="text-sm font-semibold text-primary underline"
            >
                {{
                    t(
                        workerDetail
                            ? 'payroll.pdf_back_to_detail'
                            : 'payroll.back_to_overview',
                    )
                }}
            </Link>
            <PayrollPdfActions
                v-if="payroll_report.payslips.length"
                :key="pdfHref"
                :href="pdfHref"
                :filename="filename"
            />
        </nav>
        <p v-if="!payroll_report.payslips.length">{{ t('payroll.empty') }}</p>
        <article
            v-for="payslip in payroll_report.payslips"
            :key="payslip.worker_id"
            class="payslip"
            :class="{ 'payslip--simple': simple }"
        >
            <header class="mb-6 border-b pb-4">
                <h1 class="text-2xl font-bold">
                    {{ t('payroll.print_title') }}
                </h1>
                <p class="mt-1">{{ payslip.worker_name }}</p>
                <p>
                    {{ active_store.name }} · {{ payroll_report.year }}-{{
                        String(payroll_report.month).padStart(2, '0')
                    }}
                </p>
            </header>

            <DataTable v-if="!simple" density="compact">
                <thead>
                    <tr>
                        <th>{{ t('payroll.date') }}</th>
                        <th>{{ t('payroll.interval') }}</th>
                        <th>{{ t('payroll.planned') }}</th>
                        <th>{{ t('payroll.actual') }}</th>
                        <th>{{ t('payroll.rate') }}</th>
                        <th>{{ t('payroll.amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="shift in payslip.shifts" :key="shift.id">
                        <td>{{ date(shift.date) }}</td>
                        <td>{{ shift.start_time }}–{{ shift.end_time }}</td>
                        <td>{{ duration(shift.planned_minutes * 60) }}</td>
                        <td>
                            {{
                                shift.attendance_incomplete
                                    ? '—'
                                    : duration(shift.actual_seconds)
                            }}
                        </td>
                        <td>{{ formatMoney(shift.hourly_rate) }}</td>
                        <td>{{ formatMoney(shift.amount) }}</td>
                    </tr>
                </tbody>
            </DataTable>

            <section v-if="payslip.adjustments.length" class="mt-6">
                <h2 class="mb-2 text-lg font-bold">
                    {{ t('payroll.adjustments') }}
                </h2>
                <DataTable density="compact" variant="nested">
                    <tbody>
                        <tr
                            v-for="adjustment in payslip.adjustments"
                            :key="adjustment.id"
                        >
                            <td :data-label="t('payroll.adjustment_type')">
                                {{
                                    t(
                                        'payroll.adjustment_types.' +
                                            adjustment.type,
                                    )
                                }}
                            </td>
                            <td :data-label="t('payroll.reason')">
                                {{ adjustment.reason }}
                            </td>
                            <td
                                :data-label="t('payroll.amount')"
                                class="text-right"
                            >
                                {{ adjustment.type === 'deduction' ? '−' : '+'
                                }}{{ formatMoney(adjustment.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
            </section>

            <section class="mt-6 ml-auto w-full max-w-sm space-y-2 text-sm">
                <div v-if="!simple" class="flex justify-between">
                    <span>{{ t('payroll.planned') }}</span>
                    <strong>{{
                        duration(payslip.planned_minutes * 60)
                    }}</strong>
                </div>
                <div v-if="!simple" class="flex justify-between">
                    <span>{{ t('payroll.actual') }}</span>
                    <strong>{{ duration(payslip.actual_seconds) }}</strong>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('payroll.base_amount') }}</span>
                    <strong>{{ formatMoney(payslip.base_amount) }}</strong>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('payroll.adjustment_types.tip') }}</span>
                    <strong>+{{ formatMoney(payslip.tip_amount) }}</strong>
                </div>
                <div class="flex justify-between">
                    <span>{{ t('payroll.adjustment_types.deduction') }}</span>
                    <strong
                        >−{{ formatMoney(payslip.deduction_amount) }}</strong
                    >
                </div>
                <div
                    class="flex justify-between border-t pt-3 text-lg font-bold"
                >
                    <span>{{ t('payroll.final_amount') }}</span>
                    <span>{{ formatMoney(payslip.final_amount) }}</span>
                </div>
            </section>

            <section
                v-if="simple"
                data-testid="payroll-receipt-confirmation"
                class="payslip__receipt-confirmation mt-10 border-t pt-6 text-sm"
            >
                <p class="leading-relaxed">
                    {{ t('payroll.receipt_confirmation') }}
                </p>
                <div class="mt-10 grid grid-cols-2 gap-10">
                    <div>
                        <span class="block text-xs">
                            {{ t('payroll.receipt_date') }}
                        </span>
                        <span
                            class="mt-8 block border-b border-black"
                            aria-hidden="true"
                        ></span>
                    </div>
                    <div>
                        <span class="block text-xs">
                            {{ t('payroll.worker_signature') }}
                        </span>
                        <span
                            class="mt-8 block border-b border-black"
                            aria-hidden="true"
                        ></span>
                    </div>
                </div>
            </section>

            <p
                v-if="
                    !simple &&
                    (payslip.incomplete_count > 0 ||
                        payslip.unmatched_count > 0)
                "
                class="mt-6 text-xs"
            >
                {{
                    t('payroll.attendance_warning', {
                        incomplete: payslip.incomplete_count,
                        unmatched: payslip.unmatched_count,
                    })
                }}
            </p>
        </article>
    </main>
</template>

<style scoped>
.payslip {
    break-after: page;
    min-height: 90vh;
}

.payslip:last-child {
    break-after: auto;
}

.payslip__receipt-confirmation {
    break-inside: avoid;
    page-break-inside: avoid;
}

@media print {
    main {
        max-width: none;
        padding: 0;
    }

    .payslip--simple {
        margin-bottom: 6mm;
        min-height: 0;
        break-after: auto;
        break-inside: avoid;
        border-bottom: 1px dashed #000;
        padding-bottom: 6mm;
    }

    .payslip--simple:last-child {
        margin-bottom: 0;
        border-bottom: 0;
        padding-bottom: 0;
    }

    @page {
        margin: 14mm;
    }
}
</style>

<script setup lang="ts">
import ShiftPresetDialog from '@/features/shifts/components/ShiftPresetDialog.vue';
import ShiftSharingDialog from '@/features/shifts/components/ShiftSharingDialog.vue';
import ShiftDayEditor from '@/features/shifts/components/ShiftDayEditor.vue';
import { useShiftSharing } from '@/features/shifts/useShiftSharing';
import { useShiftPresets } from '@/features/shifts/useShiftPresets';
import { useShiftEditor } from '@/features/shifts/useShiftEditor';
import { useShiftQuickAdd } from '@/features/shifts/useShiftQuickAdd';
import { useShiftBulkDelete } from '@/features/shifts/useShiftBulkDelete';
import ShiftBulkDeleteModal from '@/features/shifts/components/ShiftBulkDeleteModal.vue';
import { router } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Check,
    ClipboardList,
    Gauge,
    Link2,
    LockKeyhole,
    LockOpen,
    Settings2,
    Zap,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Label from '@/components/ui/Label.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Select from '@/components/ui/Select.vue';
import StoreContextIndicator from '@/components/ui/StoreContextIndicator.vue';
import ShiftMonthCalendar from '@/features/shifts/components/ShiftMonthCalendar.vue';
import ShiftMonthlySummaryTable from '@/features/shifts/components/ShiftMonthlySummaryTable.vue';
import { useBoundLocale } from '@/composables/useBoundLocale';
import { useRoute } from '@/composables/useRoute';
import { withActionErrorToast } from '@/lib/action-errors';
import { buildCalendarDays } from '@/features/shifts/shift-calendar';
import type { MonthlyShiftSummary } from '@/features/shifts/types';

import type {
    Worker,
    Shift,
    ShiftRequest,
    ShiftPreset,
    ShiftShareLink,
    CalendarDay,
} from '@/features/shifts/scheduling-types';

const props = defineProps<{
    store: { id: number; name: string } | null;
    shifts: Shift[];
    workers: Worker[];
    filters: {
        store_id: number | null;
        year: number;
        month: number;
    };
    is_admin: boolean;
    monthly_summary: MonthlyShiftSummary[];
    shift_share_links?: ShiftShareLink[];
    shift_presets?: ShiftPreset[];
    shift_requests?: ShiftRequest[];
    request_month_locked?: boolean;
    request_month_is_future?: boolean;
}>();

const { t, locale } = useI18n();

useBoundLocale();

const route = useRoute();

const year = ref<number>(props.filters.year);
const month = ref<number>(props.filters.month);
const showRequests = ref(
    props.is_admin &&
        new URLSearchParams(location.search).get('requests') === '1',
);
const localShifts = ref<Shift[]>([...props.shifts]);
const localMonthlySummary = ref<MonthlyShiftSummary[]>([
    ...props.monthly_summary,
]);

watch(
    () => props.shifts,
    (shifts) => {
        localShifts.value = [...shifts];
    },
);

watch(
    () => props.monthly_summary,
    (summary) => {
        localMonthlySummary.value = [...summary];
    },
);

const monthNames = computed<Record<string, string[]>>(() => ({
    cs: [
        'Leden',
        'Únor',
        'Březen',
        'Duben',
        'Květen',
        'Červen',
        'Červenec',
        'Srpen',
        'Září',
        'Říjen',
        'Listopad',
        'Prosinec',
    ],
    en: [
        'January',
        'February',
        'March',
        'April',
        'May',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December',
    ],
    sk: [
        'Január',
        'Február',
        'Marec',
        'Apríl',
        'Máj',
        'Jún',
        'Júl',
        'August',
        'September',
        'Október',
        'November',
        'December',
    ],
}));

const currentMonthLabel = computed<string>(() => {
    const names = monthNames.value[locale.value] ?? monthNames.value.cs;
    return `${names[month.value - 1]} ${year.value}`;
});

const weekdayLabels = computed<string[]>(() => {
    const labels: Record<string, string[]> = {
        cs: ['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'],
        en: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        sk: ['Po', 'Ut', 'St', 'Št', 'Pi', 'So', 'Ne'],
    };
    return labels[locale.value] ?? labels.cs;
});

const calendarDays = computed(() =>
    buildCalendarDays(
        year.value,
        month.value,
        props.workers,
        localShifts.value,
        props.shift_requests ?? [],
    ),
);

const visibleCalendarDays = computed<CalendarDay[]>(() =>
    showRequests.value
        ? calendarDays.value
        : calendarDays.value.map((day) => ({ ...day, requests: [] })),
);

function navigateMonth(delta: number): void {
    let newMonth = month.value + delta;
    let newYear = year.value;

    if (newMonth < 1) {
        newMonth = 12;
        newYear--;
    } else if (newMonth > 12) {
        newMonth = 1;
        newYear++;
    }

    month.value = newMonth;
    year.value = newYear;

    router.get(
        route('shifts.index'),
        { month: newMonth, year: newYear },
        { preserveState: true, preserveScroll: true },
    );
}

function setRequestMonthLocked(locked: boolean): void {
    router.post(
        route('shift-request-month-locks.update'),
        { year: year.value, month: month.value, locked },
        withActionErrorToast({ preserveState: true, preserveScroll: true }),
    );
}

const editor = useShiftEditor(props, month, year, calendarDays);

const { workerOptions, presetOptions, openDayModal, timeSelectOptions } =
    editor;
const sharing = useShiftSharing(props, month, year);

const { openShareLinksModal } = sharing;
const presets = useShiftPresets(month, year, (id) => {
    if (selectedPresetId.value === String(id)) {
        stopQuickAdd();
        selectedPresetId.value = '';
    }
});

const { openPresetModal } = presets;
const {
    selectedWorkerId,
    selectedPresetId,
    quickAddActive,
    pendingDates,
    startQuickAdd,
    stopQuickAdd,
    handleDayClick,
} = useShiftQuickAdd(props, localShifts, localMonthlySummary, openDayModal);

const bulkDelete = useShiftBulkDelete(
    props,
    localShifts,
    month,
    year,
    currentMonthLabel,
    stopQuickAdd,
);
</script>

<template>
    <AppLayout :title="t('shifts.title')">
        <ShiftBulkDeleteModal
            :open="bulkDelete.open.value && !bulkDelete.confirming.value"
            :store-name="store?.name ?? ''"
            :month-label="currentMonthLabel"
            :rows="bulkDelete.rows.value"
            :selected-ids="bulkDelete.selectedSet.value"
            :busy="bulkDelete.busy.value"
            :error="bulkDelete.error.value"
            @close="bulkDelete.close"
            @toggle="bulkDelete.toggle"
            @select-all="bulkDelete.selectAll"
            @clear-selection="bulkDelete.clearSelection"
            @submit="bulkDelete.submit"
        />
        <div class="flex flex-col gap-6">
            <PageHeader
                :title="t('shifts.title')"
                :subtitle="t('shifts.subtitle')"
            >
                <template #context>
                    <StoreContextIndicator />
                </template>
                <template #actions>
                    <div v-if="store && is_admin" class="flex flex-wrap gap-2">
                        <Button
                            variant="secondary"
                            :disabled="pendingDates.size > 0"
                            @click="bulkDelete.show"
                        >
                            <ClipboardList :size="14" />
                            {{ t('shifts.bulk_delete.manage') }}
                        </Button>
                        <Button
                            variant="secondary"
                            type="button"
                            @click="openPresetModal"
                        >
                            <Settings2 :size="14" />
                            {{ t('shifts.presets.manage') }}
                        </Button>
                        <Button
                            variant="secondary"
                            type="button"
                            @click="openShareLinksModal"
                        >
                            <Link2 :size="14" />
                            {{ t('shifts.public_links.manage') }}
                        </Button>
                    </div>
                </template>
            </PageHeader>

            <Card v-if="store && is_admin" padded>
                <div
                    class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
                >
                    <div class="grid flex-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="quick_worker">{{
                                t('shifts.quick_add.employee')
                            }}</Label>
                            <Select
                                id="quick_worker"
                                v-model="selectedWorkerId"
                                :disabled="quickAddActive"
                                :options="workerOptions"
                                :placeholder="t('shifts.select_worker')"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="quick_preset">{{
                                t('shifts.quick_add.preset')
                            }}</Label>
                            <Select
                                id="quick_preset"
                                v-model="selectedPresetId"
                                :disabled="quickAddActive"
                                :options="presetOptions"
                                :placeholder="
                                    shift_presets?.length
                                        ? t('shifts.quick_add.select_preset')
                                        : t('shifts.quick_add.no_presets')
                                "
                            />
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <p
                            v-if="quickAddActive"
                            class="text-xs font-semibold text-primary"
                        >
                            {{ t('shifts.quick_add.active_help') }}
                        </p>
                        <Button
                            v-if="!quickAddActive"
                            type="button"
                            :disabled="
                                selectedWorkerId === '' ||
                                selectedPresetId === ''
                            "
                            @click="startQuickAdd"
                        >
                            <Zap :size="14" />
                            {{ t('shifts.quick_add.start') }}
                        </Button>
                        <Button
                            v-else
                            variant="secondary"
                            type="button"
                            @click="stopQuickAdd"
                        >
                            <Check :size="14" />
                            {{ t('shifts.quick_add.done') }}
                        </Button>
                        <Button
                            v-if="(shift_presets?.length ?? 0) === 0"
                            variant="ghost"
                            type="button"
                            @click="openPresetModal"
                        >
                            {{ t('shifts.quick_add.configure_first') }}
                        </Button>
                    </div>
                </div>
            </Card>

            <section class="space-y-4">
                <div
                    class="flex flex-col gap-3 px-1 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex items-center gap-2">
                        <CalendarDays
                            :size="18"
                            class="text-on-surface-variant"
                        />
                        <span
                            class="font-heading text-lg font-bold text-on-surface"
                        >
                            {{ currentMonthLabel }}
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1">
                        <Button
                            v-if="is_admin"
                            variant="secondary"
                            type="button"
                            :aria-pressed="showRequests"
                            @click="showRequests = !showRequests"
                        >
                            <ClipboardList :size="14" />
                            {{
                                t(
                                    showRequests
                                        ? 'shifts.requests.hide'
                                        : 'shifts.requests.show',
                                )
                            }}
                        </Button>
                        <Button
                            v-if="is_admin && request_month_is_future"
                            :variant="
                                request_month_locked ? 'secondary' : 'ghost'
                            "
                            type="button"
                            @click="
                                setRequestMonthLocked(!request_month_locked)
                            "
                        >
                            <LockOpen v-if="request_month_locked" :size="14" />
                            <LockKeyhole v-else :size="14" />
                            {{
                                request_month_locked
                                    ? t('shifts.requests.unlock')
                                    : t('shifts.requests.lock')
                            }}
                        </Button>
                        <Button
                            variant="ghost"
                            type="button"
                            :aria-label="t('shifts.prev_month')"
                            @click="navigateMonth(-1)"
                        >
                            <ChevronLeft :size="16" />
                        </Button>
                        <Button
                            variant="ghost"
                            type="button"
                            :aria-label="t('shifts.next_month')"
                            @click="navigateMonth(1)"
                        >
                            <ChevronRight :size="16" />
                        </Button>
                    </div>
                </div>

                <EmptyState
                    v-if="!store"
                    :title="t('shifts.no_store')"
                    :description="t('shifts.no_store_help')"
                />

                <ShiftMonthCalendar
                    v-else
                    :days="visibleCalendarDays"
                    :weekday-labels="weekdayLabels"
                    :interactive="true"
                    :editable="is_admin"
                    :quick-add-active="quickAddActive"
                    :pending-dates="pendingDates"
                    @activate="handleDayClick"
                />
            </section>

            <section v-if="store" class="space-y-4">
                <div class="mb-4 flex items-start gap-3">
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary-fixed text-primary"
                    >
                        <Gauge :size="20" />
                    </span>
                    <div>
                        <h2
                            class="font-heading text-lg font-bold text-on-surface"
                        >
                            {{ t('shifts.rating.summary.title') }}
                        </h2>
                        <p class="mt-1 text-sm text-on-surface-variant">
                            {{
                                t('shifts.rating.summary.subtitle', {
                                    month: currentMonthLabel,
                                })
                            }}
                        </p>
                    </div>
                </div>

                <ShiftMonthlySummaryTable
                    :rows="localMonthlySummary"
                    :show-salary="is_admin"
                />
            </section>
        </div>

        <ShiftDayEditor :state="editor" :is_admin="is_admin" />

        <ShiftSharingDialog
            :state="sharing"
            :shift_share_links="shift_share_links"
        />

        <ShiftPresetDialog
            :state="presets"
            :shift_presets="shift_presets"
            :time-select-options="timeSelectOptions"
        />
    </AppLayout>
</template>

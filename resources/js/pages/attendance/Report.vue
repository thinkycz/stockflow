<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Coffee, Plus, Printer } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Badge from '@/components/ui/Badge.vue';
import BackLink from '@/components/ui/BackLink.vue';
import Card from '@/components/ui/Card.vue';
import DataTable from '@/components/ui/DataTable.vue';
import FilterField from '@/components/ui/FilterField.vue';
import FieldError from '@/components/ui/FieldError.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import Modal from '@/components/ui/Modal.vue';
import MonthPicker from '@/components/ui/MonthPicker.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import WorkerSelect from '@/components/ui/WorkerSelect.vue';
import Select from '@/components/ui/Select.vue';
import StoreContextIndicator from '@/components/ui/StoreContextIndicator.vue';
import { formatMoney, formatDate } from '@/lib/format';
import {
    useAttendanceReport,
    type AttendanceReportProps,
} from '@/features/attendance/useAttendanceReport';

const props = defineProps<AttendanceReportProps>();
const {
    currentShift,
    actionMode,
    actionRow,
    actionForm,
    actionErrors,
    matchingOptions,
    openAction,
    submitAction,
    voidProcessing,
    t,
    route,
    reportMonth,
    reportWorkerId,
    correctionOpen,
    editingSessionId,
    correctionForm,
    reviewOpen,
    activeDeviation,
    reviewForm,
    reviewErrors,
    timeSelectOptions,
    deviationsBySession,
    correctionWorkerOptions,
    reportTotals,
    timeOnly,
    duration,
    openReview,
    closeReview,
    submitReview,
    applyFilters,
    openCreate,
    openEdit,
    saveCorrection,
    voidSession,
    addBreak,
    removeBreak,
} = useAttendanceReport(props);
</script>

<template>
    <AppLayout :title="t('attendance.report.title')">
        <div class="flex flex-col gap-6">
            <PageHeader
                :title="t('attendance.report.title')"
                :subtitle="t('attendance.report.help')"
            >
                <template #before>
                    <BackLink :href="route('attendance.index')">
                        {{ t('attendance.report.back') }}
                    </BackLink>
                </template>
                <template #context>
                    <StoreContextIndicator :store="store" />
                </template>
            </PageHeader>

            <Card v-if="!store || !filters || !report" padded>
                <p class="text-sm text-on-surface-variant">
                    {{ t('attendance.retail_required') }}
                </p>
            </Card>

            <template v-else>
                <Card padded>
                    <div class="flex flex-col gap-3 xl:flex-row xl:items-end">
                        <FilterField
                            for="report-month"
                            :label="t('attendance.report.month')"
                            class="xl:w-48"
                        >
                            <MonthPicker
                                id="report-month"
                                v-model="reportMonth"
                                class="w-full"
                            />
                        </FilterField>
                        <div class="flex flex-col gap-1 xl:w-64">
                            <Label for="report-worker">{{
                                t('attendance.worker')
                            }}</Label>
                            <WorkerSelect
                                id="report-worker"
                                v-model="reportWorkerId"
                                :options="[
                                    {
                                        value: '',
                                        label: t(
                                            'attendance.report.all_workers',
                                        ),
                                    },
                                    ...workers.map((worker) => ({
                                        value: String(worker.id),
                                        label: `${worker.first_name} ${worker.last_name}`,
                                    })),
                                ]"
                            />
                        </div>
                        <Button @click="applyFilters">{{
                            t('common.apply')
                        }}</Button>
                        <div class="flex-1"></div>
                        <Button
                            v-if="store.is_active"
                            variant="secondary"
                            :disabled="actionForm.processing"
                            @click="openAction('bulk')"
                        >
                            {{ t('attendance.matching.bulk') }}
                        </Button>
                        <Link
                            :href="
                                route('attendance.print', {
                                    month: reportMonth,
                                    worker_id: reportWorkerId || null,
                                    store_id: store.id,
                                })
                            "
                            target="_blank"
                        >
                            <Button variant="secondary">
                                <Printer :size="15" />
                                {{ t('attendance.report.print') }}
                            </Button>
                        </Link>
                        <Button
                            v-if="store.is_active"
                            variant="secondary"
                            @click="openCreate"
                        >
                            <Plus :size="15" />
                            {{ t('attendance.correction.create') }}
                        </Button>
                    </div>
                    <div
                        class="mt-5 grid gap-3 border-t border-outline-glass pt-5 sm:grid-cols-3"
                    >
                        <div class="rounded-xl bg-surface-container-low p-4">
                            <p
                                class="text-xs font-semibold text-on-surface-variant"
                            >
                                {{ t('attendance.report.total_actual') }}
                            </p>
                            <p class="mt-1 text-xl font-bold">
                                {{ duration(reportTotals.actual) }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-surface-container-low p-4">
                            <p
                                class="text-xs font-semibold text-on-surface-variant"
                            >
                                {{ t('attendance.report.total_planned') }}
                            </p>
                            <p class="mt-1 text-xl font-bold">
                                {{ duration(reportTotals.planned) }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-surface-container-low p-4">
                            <p
                                class="text-xs font-semibold text-on-surface-variant"
                            >
                                {{ t('attendance.report.total_wage') }}
                            </p>
                            <p class="mt-1 text-xl font-bold">
                                {{ formatMoney(reportTotals.wage) }}
                            </p>
                        </div>
                    </div>
                </Card>

                <DataTable
                    density="compact"
                    table-class="text-xs md:min-w-[1160px]"
                >
                    <thead>
                        <tr>
                            <th class="py-3">
                                {{ t('attendance.report.date') }}
                            </th>
                            <th>{{ t('attendance.worker') }}</th>
                            <th>
                                {{ t('attendance.report.interval') }}
                            </th>
                            <th>{{ t('attendance.breaks') }}</th>
                            <th>
                                {{ t('attendance.report.planned') }}
                            </th>
                            <th>{{ t('attendance.report.actual') }}</th>
                            <th>
                                {{ t('attendance.report.difference') }}
                            </th>
                            <th>{{ t('attendance.report.wage') }}</th>
                            <th>
                                <span class="sr-only">{{
                                    t('common.actions')
                                }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in report.rows"
                            :key="row.id"
                            :class="row.voided ? 'opacity-50' : ''"
                        >
                            <td class="py-3">{{ formatDate(row.date) }}</td>
                            <td class="font-medium">
                                <span class="flex items-center gap-2">
                                    <span
                                        class="size-2.5 shrink-0 rounded-full border border-black/10"
                                        :style="{
                                            backgroundColor: row.worker_color,
                                        }"
                                        aria-hidden="true"
                                    />
                                    <span>{{ row.worker_name }}</span>
                                </span>
                            </td>
                            <td>
                                <span :class="row.voided ? 'line-through' : ''">
                                    {{ timeOnly(row.started_at) }} –
                                    {{ timeOnly(row.ended_at) }}
                                </span>
                            </td>
                            <td class="min-w-56 py-2 pr-4">
                                <span
                                    v-if="row.breaks.length === 0"
                                    class="text-on-surface-variant"
                                    >{{ t('attendance.table.no_breaks') }}</span
                                >
                                <div v-else class="space-y-1.5">
                                    <div
                                        v-for="(pause, index) in row.breaks"
                                        :key="`${pause.started_at}-${index}`"
                                        class="flex items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-amber-950"
                                    >
                                        <span
                                            class="flex items-center gap-1.5 font-medium"
                                        >
                                            <Coffee :size="13" />
                                            {{ timeOnly(pause.started_at) }}–{{
                                                timeOnly(pause.ended_at)
                                            }}
                                        </span>
                                        <span class="text-amber-800">{{
                                            duration(pause.seconds)
                                        }}</span>
                                    </div>
                                    <p
                                        class="text-right font-semibold text-on-surface-variant"
                                    >
                                        {{
                                            t('attendance.report.breaks_total')
                                        }}:
                                        {{ duration(row.break_seconds) }}
                                    </p>
                                </div>
                            </td>
                            <td>{{ duration(row.planned_seconds) }}</td>
                            <td>{{ duration(row.actual_seconds) }}</td>
                            <td>
                                {{ duration(row.difference_seconds) }}
                            </td>
                            <td>
                                {{
                                    row.wage === null
                                        ? '—'
                                        : formatMoney(row.wage)
                                }}
                            </td>
                            <td class="space-x-2">
                                <Button
                                    v-if="
                                        store.is_active &&
                                        deviationsBySession.get(row.id)
                                    "
                                    variant="ghost"
                                    size="compact"
                                    @click="
                                        openReview(
                                            deviationsBySession.get(row.id)!,
                                        )
                                    "
                                >
                                    <Badge
                                        :variant="
                                            deviationsBySession.get(row.id)
                                                ?.status === 'approved'
                                                ? 'success'
                                                : deviationsBySession.get(
                                                        row.id,
                                                    )?.status === 'rejected'
                                                  ? 'danger'
                                                  : 'warning'
                                        "
                                    >
                                        {{
                                            t(
                                                `attendance.deviation.status.${deviationsBySession.get(row.id)?.status}`,
                                            )
                                        }}
                                    </Badge>
                                </Button>
                                <Button
                                    v-if="store.is_active"
                                    variant="ghost"
                                    size="compact"
                                    @click="openEdit(row)"
                                >
                                    {{ t('common.edit') }}
                                </Button>
                                <Button
                                    v-if="store.is_active && row.voided"
                                    variant="ghost"
                                    size="compact"
                                    :disabled="actionForm.processing"
                                    @click="openAction('restore', row)"
                                >
                                    {{ t('attendance.matching.restore') }}
                                </Button>
                                <Button
                                    v-if="store.is_active && !row.voided"
                                    variant="ghost"
                                    size="compact"
                                    :disabled="actionForm.processing"
                                    @click="openAction('match', row)"
                                >
                                    {{
                                        t(
                                            row.shift_id === null
                                                ? 'attendance.matching.match'
                                                : 'attendance.matching.change',
                                        )
                                    }}
                                </Button>
                                <Button
                                    v-if="store.is_active && !row.voided"
                                    variant="ghost"
                                    size="compact"
                                    class="text-error-red hover:text-error-red"
                                    :disabled="voidProcessing"
                                    @click="voidSession(row.id)"
                                >
                                    {{ t('attendance.correction.void') }}
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="report.rows.length === 0">
                            <td
                                colspan="9"
                                data-label=""
                                data-mobile-layout="stack"
                                class="py-10 text-center text-sm text-on-surface-variant"
                            >
                                {{ t('attendance.report.empty') }}
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
            </template>
        </div>

        <Modal
            :open="actionMode !== null"
            :title="
                t(
                    actionMode === 'restore'
                        ? 'attendance.matching.restore'
                        : actionMode === 'bulk'
                          ? 'attendance.matching.bulk'
                          : 'attendance.matching.match',
                )
            "
            @close="!actionForm.processing && (actionMode = null)"
        >
            <form class="space-y-4" @submit.prevent="submitAction">
                <p v-if="actionRow" class="text-sm">
                    {{ actionRow.worker_name }} ·
                    {{ formatDate(actionRow.date) }}
                </p>
                <p v-if="actionMode === 'bulk'" class="text-sm">
                    {{ t('attendance.matching.bulk_help') }}
                </p>
                <template v-if="actionMode === 'match'">
                    <p v-if="currentShift" class="text-sm">
                        {{ t('attendance.matching.current') }}:
                        {{ formatDate(currentShift.date) }}
                        {{ currentShift.start_time }}–{{
                            currentShift.end_time
                        }}
                    </p>
                    <Label for="attendance_shift">{{
                        t('attendance.matching.shift')
                    }}</Label>
                    <Select
                        id="attendance_shift"
                        v-model="actionForm.shift_id"
                        :options="matchingOptions"
                        :placeholder="t('attendance.matching.select')"
                        required
                    />
                    <p v-if="matchingOptions.length === 0" class="text-sm">
                        {{ t('attendance.matching.no_candidates') }}
                    </p>
                </template>
                <template
                    v-if="
                        actionMode === 'restore' && actionRow?.ended_at === null
                    "
                >
                    <Label for="restore_end">{{
                        t('attendance.matching.departure')
                    }}</Label>
                    <Input
                        id="restore_end"
                        v-model="actionForm.ended_at"
                        type="datetime-local"
                        required
                    />
                </template>
                <div>
                    <Label for="attendance_action_reason">{{
                        t('common.reason')
                    }}</Label>
                    <Input
                        id="attendance_action_reason"
                        v-model="actionForm.reason"
                        required
                    />
                </div>
                <p
                    v-for="error in actionErrors"
                    :key="error"
                    class="text-sm text-error-red"
                >
                    {{ error }}
                </p>
                <div class="flex justify-end gap-2">
                    <Button
                        variant="secondary"
                        :disabled="actionForm.processing"
                        @click="actionMode = null"
                        >{{ t('common.cancel') }}</Button
                    >
                    <Button
                        type="submit"
                        :disabled="
                            actionForm.processing ||
                            (actionMode === 'match' && !actionForm.shift_id)
                        "
                        >{{ t('common.save') }}</Button
                    >
                </div>
            </form>
        </Modal>

        <Modal
            :open="reviewOpen"
            :title="t('attendance.deviation.title')"
            size="md"
            @close="closeReview"
        >
            <form
                v-if="activeDeviation"
                class="space-y-5"
                @submit.prevent="submitReview('approved')"
            >
                <p class="text-sm text-on-surface-variant">
                    {{ t('attendance.deviation.help') }}
                </p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl bg-surface-container-low p-4">
                        <p
                            class="text-xs font-semibold text-on-surface-variant"
                        >
                            {{ t('attendance.deviation.planned') }}
                        </p>
                        <p class="mt-1 font-mono font-semibold">
                            {{ activeDeviation.planned_start_time }}–{{
                                activeDeviation.planned_end_time
                            }}
                        </p>
                    </div>
                    <div class="rounded-xl bg-surface-container-low p-4">
                        <p
                            class="text-xs font-semibold text-on-surface-variant"
                        >
                            {{ t('attendance.deviation.actual') }}
                        </p>
                        <p class="mt-1 font-mono font-semibold">
                            {{ timeOnly(activeDeviation.actual_started_at) }}–{{
                                timeOnly(activeDeviation.actual_ended_at)
                            }}
                        </p>
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <Label for="deviation-start">{{
                            t('attendance.deviation.start_time')
                        }}</Label>
                        <Select
                            id="deviation-start"
                            v-model="reviewForm.start_time"
                            :options="timeSelectOptions"
                        />
                        <FieldError :message="reviewForm.errors.start_time" />
                    </div>
                    <div>
                        <Label for="deviation-end">{{
                            t('attendance.deviation.end_time')
                        }}</Label>
                        <Select
                            id="deviation-end"
                            v-model="reviewForm.end_time"
                            :options="timeSelectOptions"
                        />
                        <FieldError :message="reviewForm.errors.end_time" />
                    </div>
                </div>
                <div>
                    <Label for="deviation-reason" required>{{
                        t('attendance.deviation.reason')
                    }}</Label>
                    <Input
                        id="deviation-reason"
                        v-model="reviewForm.reason"
                        required
                    />
                    <FieldError :message="reviewForm.errors.reason" />
                </div>
                <FieldError :message="reviewErrors.shift" />
                <FieldError :message="reviewErrors.payroll" />
                <FieldError :message="reviewErrors.overlap" />
                <p
                    v-if="!activeDeviation.can_approve"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-medium text-amber-900"
                >
                    {{ t('attendance.deviation.closed_payroll') }}
                </p>
                <div
                    class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                >
                    <Button variant="secondary" @click="closeReview">
                        {{ t('common.cancel') }}
                    </Button>
                    <Button
                        variant="danger"
                        :disabled="reviewForm.processing"
                        @click="submitReview('rejected')"
                    >
                        {{ t('attendance.deviation.reject') }}
                    </Button>
                    <Button
                        type="submit"
                        variant="success"
                        :disabled="
                            reviewForm.processing ||
                            !activeDeviation.can_approve
                        "
                    >
                        {{ t('attendance.deviation.approve') }}
                    </Button>
                </div>
            </form>
        </Modal>

        <Modal
            :open="correctionOpen"
            :title="
                editingSessionId === null
                    ? t('attendance.correction.create')
                    : t('attendance.correction.edit')
            "
            size="lg"
            @close="correctionOpen = false"
        >
            <form class="space-y-4" @submit.prevent="saveCorrection">
                <div>
                    <Label>{{ t('attendance.worker') }}</Label>
                    <WorkerSelect
                        v-model="correctionForm.worker_id"
                        :options="correctionWorkerOptions"
                        required
                    />
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <Label>{{ t('attendance.actions.arrival') }}</Label>
                        <Input
                            v-model="correctionForm.started_at"
                            type="datetime-local"
                            required
                        />
                    </div>
                    <div>
                        <Label>{{ t('attendance.actions.departure') }}</Label>
                        <Input
                            v-model="correctionForm.ended_at"
                            type="datetime-local"
                            required
                        />
                    </div>
                </div>
                <div class="space-y-2">
                    <div class="flex justify-between">
                        <Label>{{ t('attendance.breaks') }}</Label>
                        <Button
                            type="button"
                            variant="ghost"
                            size="compact"
                            @click="addBreak"
                        >
                            {{ t('attendance.correction.add_break') }}
                        </Button>
                    </div>
                    <div
                        v-for="(pause, index) in correctionForm.breaks"
                        :key="index"
                        class="grid grid-cols-[1fr_1fr_auto] gap-2"
                    >
                        <Input
                            v-model="pause.started_at"
                            type="datetime-local"
                            required
                        />
                        <Input
                            v-model="pause.ended_at"
                            type="datetime-local"
                            required
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="text-error-red hover:text-error-red"
                            :aria-label="t('common.delete')"
                            @click="removeBreak(index)"
                        >
                            ×
                        </Button>
                    </div>
                </div>
                <div>
                    <Label>{{ t('attendance.correction.reason') }}</Label>
                    <Input v-model="correctionForm.reason" required />
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        variant="secondary"
                        @click="correctionOpen = false"
                        >{{ t('common.cancel') }}</Button
                    >
                    <Button
                        type="submit"
                        :disabled="correctionForm.processing"
                        >{{ t('common.save') }}</Button
                    >
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>

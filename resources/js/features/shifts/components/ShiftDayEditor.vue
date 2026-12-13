<script setup lang="ts">
import { useShiftEditor } from '@/features/shifts/useShiftEditor';
import { Check, CircleOff, Pencil, Plus, Trash2, X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import FieldError from '@/components/ui/FieldError.vue';
import Label from '@/components/ui/Label.vue';
import Modal from '@/components/ui/Modal.vue';
import Select from '@/components/ui/Select.vue';
import { formatDate } from '@/lib/format';

import type {
    AttendanceRating,
    AttendanceRatingReason,
} from '@/features/shifts/scheduling-types';

import ShiftRequestList from '@/features/shifts/components/ShiftRequestList.vue';
const props = defineProps<{
    state: ReturnType<typeof useShiftEditor>;
    is_admin: boolean;
}>();
const { t } = useI18n();
const {
    modalOpen,
    modalDate,
    editingShiftId,
    editingRequestId,
    approvingRequestId,
    deletingRequestId,
    form,
    requestApprovalForm,
    overlapError,
    requestOverlapError,
    workerOptions,
    timeSelectOptions,
    modalShifts,
    editingRequest,
    editShift,
    cancelEdit,
    closeModal,
    submitRequestApproval,
    submitShift,
    deleteShift,
} = props.state;
function ratingClass(rating: AttendanceRating | undefined): string {
    if (rating?.band === 'good') return 'bg-emerald-100 text-emerald-800';
    if (rating?.band === 'warning') return 'bg-amber-100 text-amber-800';
    if (rating?.band === 'poor') return 'bg-rose-100 text-rose-800';

    return 'bg-surface-container-high text-on-surface-variant';
}

function ratingStateLabel(rating: AttendanceRating | undefined): string {
    if (rating === undefined || rating.state === 'future') {
        return t('shifts.rating.state.future');
    }
    if (rating.state === 'pending') {
        return t('shifts.rating.state.pending');
    }
    if (rating.state === 'disabled') {
        return t('shifts.rating.state.disabled');
    }

    return t(`shifts.rating.band.${rating.band ?? 'poor'}`);
}

function ratingReasonLabel(reason: AttendanceRatingReason): string {
    return t(`shifts.rating.reasons.${reason}`);
}

function formatOffset(value: number): string {
    if (value > 0) return `+${value} min`;
    if (value < 0) return `−${Math.abs(value)} min`;
    return '0 min';
}
</script>
<template>
    <Modal
        :open="modalOpen"
        :title="t('shifts.day_title', { date: formatDate(modalDate) })"
        @close="closeModal"
    >
        <div class="space-y-4">
            <div v-if="modalShifts.length > 0" class="space-y-2">
                <h3
                    class="text-xs font-semibold uppercase text-on-surface-variant"
                >
                    {{ t('shifts.existing_shifts') }}
                </h3>
                <div
                    v-for="shift in modalShifts"
                    :key="shift.id"
                    class="flex items-center justify-between rounded-lg border border-l-4 border-outline-glass px-3 py-2"
                    :style="{ borderLeftColor: shift.worker_color }"
                >
                    <div class="min-w-0 flex-1 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-on-surface">
                                {{ shift.start_time }}–{{ shift.end_time }}
                            </span>
                            <span class="text-on-surface-variant">
                                {{ shift.worker_name }}
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-bold"
                                :class="ratingClass(shift.attendance_rating)"
                            >
                                <CircleOff
                                    v-if="
                                        shift.attendance_rating?.state ===
                                        'disabled'
                                    "
                                    :size="14"
                                    :aria-label="
                                        t('shifts.rating.state.disabled')
                                    "
                                />
                                <template v-else>
                                    {{
                                        shift.attendance_rating?.score !==
                                            null &&
                                        shift.attendance_rating?.score !==
                                            undefined
                                            ? t('shifts.rating.score_label', {
                                                  score: shift.attendance_rating
                                                      .score,
                                              })
                                            : ratingStateLabel(
                                                  shift.attendance_rating,
                                              )
                                    }}
                                </template>
                            </span>
                        </div>
                        <div
                            v-if="shift.attendance_rating?.state === 'scored'"
                            class="mt-2 space-y-1 text-xs text-on-surface-variant"
                        >
                            <p
                                v-if="
                                    shift.attendance_rating
                                        .arrival_offset_minutes !== null
                                "
                            >
                                {{
                                    t('shifts.rating.arrival_offset', {
                                        value: formatOffset(
                                            shift.attendance_rating
                                                .arrival_offset_minutes,
                                        ),
                                    })
                                }}
                            </p>
                            <p
                                v-if="
                                    shift.attendance_rating
                                        .departure_offset_minutes !== null
                                "
                            >
                                {{
                                    t('shifts.rating.departure_offset', {
                                        value: formatOffset(
                                            shift.attendance_rating
                                                .departure_offset_minutes,
                                        ),
                                    })
                                }}
                            </p>
                            <p>
                                {{
                                    t('shifts.rating.break_detail', {
                                        minutes:
                                            shift.attendance_rating
                                                .break_minutes,
                                        count: shift.attendance_rating
                                            .break_count,
                                    })
                                }}
                            </p>
                            <ul
                                v-if="
                                    shift.attendance_rating.reason_codes
                                        .length > 0
                                "
                                class="mt-2 space-y-1"
                            >
                                <li
                                    v-for="reason in shift.attendance_rating
                                        .reason_codes"
                                    :key="reason"
                                    class="font-semibold text-on-surface"
                                >
                                    • {{ ratingReasonLabel(reason) }}
                                </li>
                            </ul>
                            <p v-else class="font-semibold text-emerald-700">
                                {{ t('shifts.rating.no_issues') }}
                            </p>
                        </div>
                    </div>
                    <div v-if="is_admin" class="flex items-center gap-1">
                        <Button
                            variant="ghost"
                            type="button"
                            :aria-label="t('common.edit')"
                            @click="editShift(shift)"
                        >
                            <Pencil :size="14" />
                        </Button>
                        <Button
                            variant="ghost"
                            type="button"
                            :aria-label="t('common.delete')"
                            @click="deleteShift(shift.id)"
                        >
                            <Trash2 :size="14" />
                        </Button>
                    </div>
                </div>
            </div>

            <ShiftRequestList v-if="is_admin" :state="props.state" />

            <form
                v-if="is_admin && editingRequestId !== null"
                class="space-y-4 rounded-xl border border-primary/20 bg-primary-fixed/20 p-4"
                data-testid="shift-request-approval-form"
                @submit.prevent="submitRequestApproval"
            >
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3
                            class="text-xs font-semibold uppercase text-on-surface-variant"
                        >
                            {{ t('shifts.requests.edit_heading') }}
                        </h3>
                        <p class="mt-1 text-sm font-semibold text-on-surface">
                            {{ editingRequest?.worker_name }} ·
                            {{ formatDate(modalDate) }}
                        </p>
                        <p class="mt-1 text-xs text-on-surface-variant">
                            {{ t('shifts.requests.edit_help') }}
                        </p>
                    </div>
                    <Button variant="ghost" type="button" @click="cancelEdit">
                        <X :size="14" />
                        {{ t('common.cancel') }}
                    </Button>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <Label for="request_start_time" :required="true">
                            {{ t('shifts.columns.start_time') }}
                        </Label>
                        <Select
                            id="request_start_time"
                            v-model="requestApprovalForm.start_time"
                            required
                            :options="timeSelectOptions"
                        />
                        <FieldError
                            :message="requestApprovalForm.errors.start_time"
                        />
                    </div>
                    <div class="space-y-2">
                        <Label for="request_end_time" :required="true">
                            {{ t('shifts.columns.end_time') }}
                        </Label>
                        <Select
                            id="request_end_time"
                            v-model="requestApprovalForm.end_time"
                            required
                            :options="timeSelectOptions"
                        />
                        <FieldError
                            :message="requestApprovalForm.errors.end_time"
                        />
                    </div>
                </div>

                <div
                    class="flex items-center justify-end gap-3 border-t border-outline-glass pt-4"
                >
                    <FieldError :message="requestOverlapError" />
                    <Button
                        type="submit"
                        :loading="requestApprovalForm.processing"
                        :disabled="
                            deletingRequestId !== null ||
                            approvingRequestId !== null
                        "
                        :loading-label="t('common.saving')"
                    >
                        <Check :size="14" />
                        {{ t('shifts.requests.approve_adjusted') }}
                    </Button>
                </div>
            </form>

            <form
                v-if="is_admin && editingRequestId === null"
                class="space-y-4"
                @submit.prevent="submitShift"
            >
                <div class="flex items-center justify-between">
                    <h3
                        class="text-xs font-semibold uppercase text-on-surface-variant"
                    >
                        {{
                            editingShiftId !== null
                                ? t('shifts.edit_shift')
                                : t('shifts.add_shift')
                        }}
                    </h3>
                    <Button
                        v-if="editingShiftId !== null"
                        variant="ghost"
                        type="button"
                        @click="cancelEdit"
                    >
                        <X :size="14" />
                        {{ t('common.cancel') }}
                    </Button>
                </div>

                <div class="space-y-2">
                    <Label for="worker_id" :required="true">{{
                        t('shifts.columns.worker')
                    }}</Label>
                    <Select
                        id="worker_id"
                        v-model="form.worker_id"
                        required
                        :options="workerOptions"
                        :placeholder="t('shifts.select_worker')"
                    />
                    <FieldError :message="form.errors.worker_id" />
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <Label for="start_time" :required="true">{{
                            t('shifts.columns.start_time')
                        }}</Label>
                        <Select
                            id="start_time"
                            v-model="form.start_time"
                            required
                            :options="timeSelectOptions"
                        />
                        <FieldError :message="form.errors.start_time" />
                    </div>
                    <div class="space-y-2">
                        <Label for="end_time" :required="true">{{
                            t('shifts.columns.end_time')
                        }}</Label>
                        <Select
                            id="end_time"
                            v-model="form.end_time"
                            required
                            :options="timeSelectOptions"
                        />
                        <FieldError :message="form.errors.end_time" />
                    </div>
                </div>

                <div
                    class="flex items-center justify-end gap-3 border-t border-outline-glass pt-4"
                >
                    <FieldError :message="overlapError" />
                    <Button
                        type="submit"
                        :loading="form.processing"
                        :loading-label="t('common.saving')"
                    >
                        <Plus :size="14" />
                        {{
                            editingShiftId !== null
                                ? t('common.save')
                                : t('shifts.add_shift')
                        }}
                    </Button>
                </div>
            </form>

            <div
                v-else
                class="rounded-lg bg-surface-container-high px-3 py-2 text-xs text-on-surface-variant"
            >
                {{ t('shifts.read_only_notice') }}
            </div>
        </div>
    </Modal>
</template>

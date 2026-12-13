<script setup lang="ts">
import { useShiftEditor } from '@/features/shifts/useShiftEditor';
import { Check, Pencil, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';

const props = defineProps<{ state: ReturnType<typeof useShiftEditor> }>();
const { t } = useI18n();
const {
    approvingRequestId,
    deletingRequestId,
    requestApprovalForm,
    modalRequests,
    editRequest,
    approveRequest,
    deleteRequest,
} = props.state;
</script>
<template>
    <div
        v-if="modalRequests.length > 0"
        class="space-y-2"
        data-testid="modal-shift-requests"
    >
        <h3 class="text-xs font-semibold uppercase text-on-surface-variant">
            {{ t('shifts.requests.heading') }}
        </h3>
        <div
            v-for="shiftRequest in modalRequests"
            :key="shiftRequest.id"
            class="flex flex-col gap-3 rounded-lg border border-dashed border-primary/45 bg-primary-fixed/30 px-3 py-3 sm:flex-row sm:items-center sm:justify-between"
            data-testid="modal-shift-request"
            :style="{
                borderLeft: `3px dashed ${shiftRequest.worker_color}`,
            }"
        >
            <div class="min-w-0 text-sm">
                <p class="font-semibold text-on-surface">
                    {{ shiftRequest.start_time }}–{{ shiftRequest.end_time }}
                </p>
                <p class="truncate text-on-surface-variant">
                    {{ shiftRequest.worker_name }}
                </p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Button
                    variant="success"
                    size="compact"
                    type="button"
                    :loading="approvingRequestId === shiftRequest.id"
                    :loading-label="t('common.saving')"
                    :disabled="
                        deletingRequestId !== null ||
                        requestApprovalForm.processing ||
                        (approvingRequestId !== null &&
                            approvingRequestId !== shiftRequest.id)
                    "
                    @click="approveRequest(shiftRequest)"
                >
                    <Check :size="14" />
                    {{ t('shifts.requests.approve') }}
                </Button>
                <Button
                    variant="secondary"
                    size="compact"
                    type="button"
                    :disabled="
                        approvingRequestId !== null ||
                        deletingRequestId !== null ||
                        requestApprovalForm.processing
                    "
                    @click="editRequest(shiftRequest)"
                >
                    <Pencil :size="14" />
                    {{ t('common.edit') }}
                </Button>
                <Button
                    variant="ghost"
                    size="compact"
                    type="button"
                    :aria-label="t('shifts.requests.delete')"
                    :loading="deletingRequestId === shiftRequest.id"
                    :disabled="
                        approvingRequestId !== null ||
                        requestApprovalForm.processing ||
                        (deletingRequestId !== null &&
                            deletingRequestId !== shiftRequest.id)
                    "
                    @click="deleteRequest(shiftRequest)"
                >
                    <Trash2 :size="14" />
                </Button>
            </div>
        </div>
    </div>
</template>

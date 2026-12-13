<script setup lang="ts">
import { useShiftPresets } from '@/features/shifts/useShiftPresets';
import { useShiftEditor } from '@/features/shifts/useShiftEditor';
import { Pencil, Plus, Trash2, X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FieldError from '@/components/ui/FieldError.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import Modal from '@/components/ui/Modal.vue';
import Select from '@/components/ui/Select.vue';

import type { ShiftPreset } from '@/features/shifts/scheduling-types';

const props = defineProps<{
    state: ReturnType<typeof useShiftPresets>;
    shift_presets?: ShiftPreset[];
    timeSelectOptions: ReturnType<typeof useShiftEditor>['timeSelectOptions'];
}>();
const { t } = useI18n();
const {
    presetModalOpen,
    editingPresetId,
    presetForm,
    closePresetModal,
    editPreset,
    cancelPresetEdit,
    submitPreset,
    deletePreset,
} = props.state;
</script>
<template>
    <Modal
        :open="presetModalOpen"
        :title="t('shifts.presets.title')"
        size="lg"
        @close="closePresetModal"
    >
        <div class="space-y-5">
            <EmptyState
                v-if="(shift_presets?.length ?? 0) === 0"
                :title="t('shifts.presets.empty')"
                density="compact"
            />
            <div v-else class="space-y-2">
                <div
                    v-for="preset in shift_presets ?? []"
                    :key="preset.id"
                    class="flex items-center justify-between rounded-xl border border-outline-glass px-4 py-3"
                >
                    <div>
                        <p class="font-semibold text-on-surface">
                            {{ preset.name }}
                        </p>
                        <p class="text-xs text-on-surface-variant">
                            {{ preset.start_time }}–{{ preset.end_time }}
                        </p>
                    </div>
                    <div class="flex items-center gap-1">
                        <Button
                            variant="ghost"
                            type="button"
                            :aria-label="t('common.edit')"
                            @click="editPreset(preset)"
                        >
                            <Pencil :size="14" />
                        </Button>
                        <Button
                            variant="ghost"
                            type="button"
                            :aria-label="t('common.delete')"
                            @click="deletePreset(preset)"
                        >
                            <Trash2 :size="14" />
                        </Button>
                    </div>
                </div>
            </div>

            <form class="space-y-4" @submit.prevent="submitPreset">
                <div class="flex items-center justify-between">
                    <h3
                        class="text-xs font-semibold uppercase text-on-surface-variant"
                    >
                        {{
                            editingPresetId === null
                                ? t('shifts.presets.add')
                                : t('shifts.presets.edit')
                        }}
                    </h3>
                    <Button
                        v-if="editingPresetId !== null"
                        variant="ghost"
                        type="button"
                        @click="cancelPresetEdit"
                    >
                        <X :size="14" />
                        {{ t('common.cancel') }}
                    </Button>
                </div>
                <div class="space-y-2">
                    <Label for="preset_name" :required="true">{{
                        t('shifts.presets.name')
                    }}</Label>
                    <Input
                        id="preset_name"
                        v-model="presetForm.name"
                        type="text"
                        maxlength="100"
                        required
                    />
                    <FieldError :message="presetForm.errors.name" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <Label for="preset_start" :required="true">{{
                            t('shifts.columns.start_time')
                        }}</Label>
                        <Select
                            id="preset_start"
                            v-model="presetForm.start_time"
                            required
                            :options="timeSelectOptions"
                        />
                        <FieldError :message="presetForm.errors.start_time" />
                    </div>
                    <div class="space-y-2">
                        <Label for="preset_end" :required="true">{{
                            t('shifts.columns.end_time')
                        }}</Label>
                        <Select
                            id="preset_end"
                            v-model="presetForm.end_time"
                            required
                            :options="timeSelectOptions"
                        />
                        <FieldError :message="presetForm.errors.end_time" />
                    </div>
                </div>
                <div
                    class="flex justify-end border-t border-outline-glass pt-4"
                >
                    <Button
                        type="submit"
                        :loading="presetForm.processing"
                        :loading-label="t('common.saving')"
                    >
                        <Plus :size="14" />
                        {{ t('common.save') }}
                    </Button>
                </div>
            </form>
        </div>
    </Modal>
</template>

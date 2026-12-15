<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Card from '@/components/ui/Card.vue';
import Label from '@/components/ui/Label.vue';
import Select from '@/components/ui/Select.vue';
import Button from '@/components/ui/Button.vue';
import { Check, Zap } from '@lucide/vue';
type Option = { value: string; label: string };
defineProps<{
    workerOptions: Option[];
    presetOptions: Option[];
    quickAddActive: boolean;
}>();
const selectedWorkerId = defineModel<string>('worker', { required: true });
const selectedPresetId = defineModel<string>('preset', { required: true });
const emit = defineEmits<{ start: []; stop: []; configure: [] }>();
const { t } = useI18n();
</script>
<template>
    <Card padded>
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
                            presetOptions.length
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
                        selectedWorkerId === '' || selectedPresetId === ''
                    "
                    @click="emit('start')"
                >
                    <Zap :size="14" />
                    {{ t('shifts.quick_add.start') }}
                </Button>
                <Button
                    v-else
                    variant="secondary"
                    type="button"
                    @click="emit('stop')"
                >
                    <Check :size="14" />
                    {{ t('shifts.quick_add.done') }}
                </Button>
                <Button
                    v-if="presetOptions.length === 0"
                    variant="ghost"
                    type="button"
                    @click="emit('configure')"
                >
                    {{ t('shifts.quick_add.configure_first') }}
                </Button>
            </div>
        </div>
    </Card>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import Modal from '@/components/ui/Modal.vue';
import { XCircle } from '@lucide/vue';
defineProps<{ cancelModalOpen: boolean; cancelling: boolean }>();
const emit = defineEmits<{ close: []; cancel: [] }>();
const { t } = useI18n();
</script>
<template>
    <Modal
        :open="cancelModalOpen"
        :title="t('inventory_counts.cancel_modal.title')"
        @close="emit('close')"
    >
        <p class="text-sm leading-6 text-on-surface-variant">
            {{ t('inventory_counts.cancel_modal.description') }}
        </p>

        <template #footer>
            <Button
                type="button"
                variant="secondary"
                :disabled="cancelling"
                @click="emit('close')"
            >
                {{ t('common.cancel') }}
            </Button>
            <Button
                type="button"
                variant="danger"
                :disabled="cancelling"
                @click="emit('cancel')"
            >
                <XCircle :size="14" />
                {{ t('inventory_counts.cancel_modal.confirm') }}
            </Button>
        </template>
    </Modal>
</template>

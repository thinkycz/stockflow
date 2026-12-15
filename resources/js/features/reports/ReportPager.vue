<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import type { useReportPage } from './useReportPage';
defineProps<{ pager: ReturnType<typeof useReportPage> }>();
const { t } = useI18n();
</script>
<template>
    <div
        v-if="pager.last.value > 1"
        class="flex items-center justify-end gap-3 text-sm"
    >
        <Button
            variant="secondary"
            :disabled="pager.page.value === 1"
            @click="pager.move(-1)"
            >{{ t('common.previous') }}</Button
        >
        <span aria-live="polite"
            >{{ pager.page.value }} / {{ pager.last.value }}</span
        >
        <Button
            variant="secondary"
            :disabled="pager.page.value >= pager.last.value"
            @click="pager.move(1)"
            >{{ t('common.next') }}</Button
        >
    </div>
</template>

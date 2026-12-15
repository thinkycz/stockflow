<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import CardHeader from '@/components/ui/CardHeader.vue';
import CardTitle from '@/components/ui/CardTitle.vue';
import { formatMoney, formatStockQuantity } from '@/lib/format';
const props = defineProps<{
    isAdmin: boolean;
    count: number;
    totals: { quantity: number; value: number };
}>();
const { t } = useI18n();
</script>
<template>
    <CardHeader class="mb-3">
        <div
            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
        >
            <CardTitle>
                {{ t('stock_movements.form.items') }}
            </CardTitle>
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-on-surface-variant"
            >
                <span>
                    <span class="font-semibold text-on-surface">{{
                        count
                    }}</span>
                    {{ t('stock_movements.summary.rows') }}
                </span>
                <span v-if="props.isAdmin" class="text-outline-glass">·</span>
                <span v-if="props.isAdmin">
                    <span class="font-semibold text-on-surface">{{
                        formatStockQuantity(totals.quantity)
                    }}</span>
                    {{ t('stock_movements.summary.quantity') }}
                </span>
                <span class="text-outline-glass">·</span>
                <span>
                    <span class="font-semibold text-on-surface">{{
                        formatMoney(totals.value)
                    }}</span>
                    {{ t('stock_movements.summary.value') }}
                </span>
            </div>
        </div>
    </CardHeader>
</template>

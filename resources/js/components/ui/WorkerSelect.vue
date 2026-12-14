<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import Input from '@/components/ui/Input.vue';
import Button from '@/components/ui/Button.vue';
import Select from '@/components/ui/Select.vue';

const props = defineProps<{
    id?: string;
    required?: boolean;
    options: Array<{ label: string; value: string }>;
}>();
const model = defineModel<string>();
const { t } = useI18n();
const pageSize = 50;
const term = ref('');
const page = ref(0);
const matches = computed(() => {
    const query = term.value.trim().toLocaleLowerCase();
    return props.options.filter(
        (option) =>
            option.value && option.label.toLocaleLowerCase().includes(query),
    );
});
watch(matches, () => {
    page.value = 0;
});
const visible = computed(() => {
    if (props.options.length <= pageSize) return props.options;
    const start = page.value * pageSize;
    const rows = matches.value.slice(start, start + pageSize);
    const pinned = props.options.filter(
        (row) =>
            (!row.value || row.value === model.value) && !rows.includes(row),
    );
    return [...pinned, ...rows];
});
</script>

<template>
    <div class="space-y-2">
        <Input
            v-if="options.length > pageSize"
            v-model="term"
            type="search"
            :aria-label="t('common.search')"
            :placeholder="t('common.search')"
            @keydown.enter.prevent
        />
        <Select
            v-model="model"
            :id="id"
            :required="required"
            :options="visible"
            :placeholder="required ? t('attendance.worker') : undefined"
        />
        <div
            v-if="options.length > pageSize"
            class="flex items-center justify-between gap-2 text-xs"
        >
            <Button
                type="button"
                variant="ghost"
                :disabled="page === 0"
                @click="page--"
                >{{ t('common.previous') }}</Button
            >
            <span aria-live="polite">{{
                matches.length
                    ? page + 1 + ' / ' + Math.ceil(matches.length / pageSize)
                    : t('common.no_results')
            }}</span>
            <Button
                type="button"
                variant="ghost"
                :disabled="(page + 1) * pageSize >= matches.length"
                @click="page++"
                >{{ t('common.next') }}</Button
            >
        </div>
    </div>
</template>

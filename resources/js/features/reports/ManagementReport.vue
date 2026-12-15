<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useRoute } from '@/composables/useRoute';
import AppLayout from '@/layouts/AppLayout.vue';
import FilterField from '@/components/ui/FilterField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Input from '@/components/ui/Input.vue';
import Select from '@/components/ui/Select.vue';
import Checkbox from '@/components/ui/Checkbox.vue';
import Button from '@/components/ui/Button.vue';
import ReportLinks from './ReportLinks.vue';
import type { Context } from './management';
const props = defineProps<{
    context: Context;
    name: 'stores' | 'exceptions' | 'variance';
}>();
const route = useRoute(),
    { t } = useI18n();
const location = ref(String(props.context.location)),
    period = ref(props.context.period),
    inactive = ref(props.context.inactive),
    busy = ref(false);
function apply() {
    busy.value = true;
    router.get(
        route('reports.' + props.name),
        {
            period: period.value,
            location: Number(location.value) || undefined,
            inactive: inactive.value ? 1 : 0,
        },
        { onFinish: () => (busy.value = false) },
    );
}
</script>
<template>
    <AppLayout :title="t('management.' + name)"
        ><div class="min-w-0 space-y-5">
            <ReportLinks :current="name" />
            <PageHeader
                :title="t('management.' + name)"
                :subtitle="t('management.' + name + 'Hint')"
            />
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="apply"
            >
                <FilterField
                    for="location"
                    :label="t('management.store')"
                    class="w-full sm:w-64"
                    ><Select
                        id="location"
                        v-model="location"
                        :options="[
                            { value: '0', label: t('management.all') },
                            ...context.stores
                                .filter(
                                    (s) =>
                                        s.active ||
                                        inactive ||
                                        s.id === context.location,
                                )
                                .map((s) => ({
                                    value: String(s.id),
                                    label: s.name,
                                })),
                        ]"
                /></FilterField>
                <FilterField
                    v-if="name !== 'exceptions'"
                    for="period"
                    :label="t('management.month')"
                    ><Input
                        id="period"
                        v-model="period"
                        type="month"
                        :max="context.today.slice(0, 7)"
                        required
                /></FilterField>
                <label class="flex min-h-10 items-center gap-2 text-sm"
                    ><Checkbox v-model="inactive" @change="location = '0'" />{{
                        t('management.inactive')
                    }}</label
                >
                <Button type="submit" :loading="busy">{{
                    t('common.apply')
                }}</Button>
            </form>
            <slot /></div
    ></AppLayout>
</template>

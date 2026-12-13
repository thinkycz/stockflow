<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SharedProps } from '@/types';
import Select from './Select.vue';

const props = defineProps<{
    screen:
        | 'items'
        | 'workers'
        | 'users'
        | 'bank-statements'
        | 'stock-movements'
        | 'reports'
        | 'income-expenses';
}>();
const reportTab = defineModel<'finance' | 'inventory'>('reportTab');
const page = usePage<SharedProps>();
const { t } = useI18n();
const key = computed(() =>
    [
        'sf.filters.v1',
        page.props.auth.user?.company_id,
        page.props.auth.user?.id,
        page.props.active_store?.id ?? 'all',
        props.screen,
    ].join(':'),
);
const enabled = ref(false);
const unavailable = ref(false);
const sort = computed(() => ['items', 'users'].includes(props.screen));
const bank = computed(() => props.screen === 'bank-statements');
const statuses = ['review', 'failed', 'confirmed', 'processing', 'queued'];
const url = computed(() => new URL(page.url, location.origin));
const current = computed(
    () =>
        url.value.searchParams.get(sort.value ? 'sort' : 'status') ??
        (sort.value ? 'asc' : ''),
);
function allowed(params: URLSearchParams) {
    const out: Record<string, string> = {};
    const get = (name: string) => params.get(name) ?? '';
    if (sort.value && get('sort') === 'desc') out.sort = 'desc';
    if (
        (bank.value && statuses.includes(get('status'))) ||
        (props.screen === 'workers' &&
            ['active', 'archived', 'all'].includes(get('status')))
    )
        out.status = get('status');
    if (props.screen === 'stock-movements') {
        if (
            [
                'incoming',
                'consumption',
                'transfer',
                'inventory_reconciliation',
                'adjustment',
                'reversal',
            ].includes(get('type'))
        )
            out.type = get('type');
        for (const k of ['source_store_id', 'destination_store_id'])
            if (
                page.props.available_stores.some((s) => String(s.id) === get(k))
            )
                out[k] = get(k);
        for (const k of ['date_from', 'date_to'])
            if (
                /^\d{4}-\d\d-\d\d$/.test(get(k)) &&
                Number.isFinite(Date.parse(get(k))) &&
                new Date(get(k)).toISOString().startsWith(get(k))
            )
                out[k] = get(k);
        if (out.date_from > out.date_to) {
            delete out.date_from;
            delete out.date_to;
        }
    }
    if (
        ['reports', 'income-expenses'].includes(props.screen) &&
        /^20\d\d$/.test(get('year')) &&
        /^(0?[1-9]|1[0-2])$/.test(get('month'))
    ) {
        out.year = get('year');
        out.month = get('month');
    }
    return out;
}
function save() {
    try {
        if (enabled.value)
            localStorage.setItem(
                key.value,
                new URLSearchParams({
                    ...allowed(url.value.searchParams),
                    ...(props.screen === 'reports' &&
                    reportTab.value === 'inventory'
                        ? { tab: 'inventory' }
                        : {}),
                }).toString(),
            );
        else localStorage.removeItem(key.value);
    } catch {
        enabled.value = false;
        unavailable.value = true;
    }
}
watch(reportTab, () => {
    if (enabled.value) save();
});
watch(
    [key, () => page.url],
    ([id], [oldId]) => {
        if (oldId === id) {
            if (enabled.value) save();
            return;
        }
        try {
            const saved = localStorage.getItem(id);
            enabled.value = saved !== null;
            if (!saved || url.value.search) return;
            const params = new URLSearchParams(saved);
            if (props.screen === 'reports' && params.get('tab') === 'inventory')
                reportTab.value = 'inventory';
            const filters = allowed(params);
            if (Object.keys(filters).length)
                router.get(url.value.pathname, filters, {
                    replace: true,
                    preserveState: props.screen === 'reports',
                    preserveScroll: true,
                });
        } catch {
            unavailable.value = true;
        }
    },
    { immediate: true, flush: 'post' },
);
function change(value: string | number | null | undefined) {
    const params = new URLSearchParams(url.value.search);
    params.delete('page');
    const field = sort.value ? 'sort' : 'status';
    params.set(field, String(value ?? ''));
    router.get(url.value.pathname, Object.fromEntries(params), {
        preserveState: true,
        preserveScroll: true,
    });
}
function reset() {
    if (props.screen === 'reports') reportTab.value = 'finance';
    if (enabled.value) {
        try {
            localStorage.setItem(key.value, '');
        } catch {
            unavailable.value = true;
        }
    }
    router.get(url.value.pathname, {}, { preserveScroll: true });
}
</script>
<template>
    <div
        class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-on-surface-variant"
    >
        <Select
            v-if="sort || bank"
            class="max-w-56"
            :aria-label="
                t(sort ? 'workflow.sort' : 'bank_statements.columns.status')
            "
            :model-value="current"
            :options="
                sort
                    ? ['asc', 'desc'].map((value) => ({
                          value,
                          label: t('workflow.' + value),
                      }))
                    : ['', ...statuses].map((value) => ({
                          value,
                          label: value
                              ? t('bank_statements.status.' + value)
                              : t('workflow.all'),
                      }))
            "
            @update:model-value="change"
        />
        <label class="inline-flex min-h-10 items-center gap-2"
            ><input
                v-model="enabled"
                type="checkbox"
                class="size-4 accent-primary"
                :disabled="unavailable"
                @change="save"
            />{{ t('workflow.remember') }}</label
        >
        <button
            type="button"
            class="min-h-10 font-medium text-primary"
            @click="reset"
        >
            {{ t('workflow.reset') }}
        </button>
        <button
            v-if="enabled"
            type="button"
            class="min-h-10 underline"
            @click="
                enabled = false;
                save();
            "
        >
            {{ t('workflow.forget') }}
        </button>
        <span v-if="unavailable" role="status">{{
            t('workflow.unavailable')
        }}</span>
    </div>
</template>

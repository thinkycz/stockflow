import { computed, ref, watch, type ComputedRef } from 'vue';
export function useReportPage<T>(rows: ComputedRef<T[]>) {
    const page = ref(1);
    const size = 50;
    watch(rows, () => (page.value = 1), { flush: 'sync' });
    const last = computed(() => Math.ceil(rows.value.length / size));
    const visible = computed(() =>
        rows.value.slice((page.value - 1) * size, page.value * size),
    );
    function move(delta: number) {
        page.value = Math.min(last.value, Math.max(1, page.value + delta));
    }
    return { page, last, visible, move };
}

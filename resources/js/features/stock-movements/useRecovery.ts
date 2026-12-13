import { onBeforeUnmount, ref, watch } from 'vue';
import { draftPrefix } from '@/lib/tab-drafts';
import type {
    FormState,
    Row,
    ItemOption,
    MovementDraftProps,
} from './useMovementDraft';

type Snapshot = {
    form: FormState;
    rows: Row[];
    stock: number[];
    uncertain: boolean;
};
function valid(data: Snapshot, mode: string) {
    return (
        data?.form?.mode === mode &&
        ['source_store_id', 'store_id', 'note', 'occurred_at'].every(
            (k) => typeof data.form[k as keyof FormState] === 'string',
        ) &&
        Array.isArray(data.stock) &&
        typeof data.uncertain === 'boolean' &&
        Array.isArray(data.rows) &&
        data.rows.length > 0 &&
        data.rows.every(
            (row) =>
                row &&
                typeof row.item_id === 'string' &&
                /^([1-9]\d*)?$/.test(row.item_id) &&
                typeof row.adjustment_reason === 'string' &&
                [row.quantity, row.quantity_after].every(
                    (q) => typeof q === 'string' || typeof q === 'number',
                ),
        )
    );
}
export function useRecovery(
    props: MovementDraftProps,
    data: () => FormState,
    rows: Row[],
    quantity: (row: Row) => number,
    apply: (draft: Snapshot, items: ItemOption[]) => void,
    lookup: (ids: string) => Promise<ItemOption[]>,
) {
    const key = draftPrefix() + 'movement:' + props.defaults.mode;
    const saved = ref(false),
        unavailable = ref(false),
        restoring = ref(false),
        failed = ref(false),
        uncertain = ref(false);
    const changed = ref<string[]>([]);
    const offer = ref<Snapshot | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let dirty = false;
    const initial = JSON.stringify([data(), rows]);
    try {
        const raw = sessionStorage.getItem(key);
        if (raw) {
            const snapshot = JSON.parse(raw);
            if (valid(snapshot, props.defaults.mode)) offer.value = snapshot;
            else sessionStorage.removeItem(key);
        }
    } catch {
        unavailable.value = true;
    }
    function flush() {
        clearTimeout(timer);
        if (!dirty || offer.value) return;
        if (!uncertain.value && JSON.stringify([data(), rows]) === initial) {
            clear();
            return;
        }
        try {
            sessionStorage.setItem(
                key,
                JSON.stringify({
                    form: data(),
                    rows: rows.map((r) => ({
                        ...r,
                        item_id: String(r.item_id ?? ''),
                    })),
                    stock: rows.map(quantity),
                    uncertain: uncertain.value,
                }),
            );
            saved.value = true;
            dirty = false;
        } catch {
            unavailable.value = true;
            saved.value = false;
        }
    }
    function clear() {
        dirty = false;
        clearTimeout(timer);
        saved.value = false;
        offer.value = null;
        uncertain.value = false;
        changed.value = [];
        try {
            sessionStorage.removeItem(key);
        } catch {
            unavailable.value = true;
        }
    }
    watch(
        [data, rows],
        () => {
            if (offer.value) return;
            dirty = true;
            saved.value = false;
            clearTimeout(timer);
            timer = setTimeout(flush, 250);
        },
        { deep: true, flush: 'sync' },
    );
    function markPending(value: boolean) {
        uncertain.value = value;
        dirty = true;
        flush();
    }
    let disposed = false;
    window.addEventListener('pagehide', flush);
    onBeforeUnmount(() => {
        disposed = true;
        window.removeEventListener('pagehide', flush);
        flush();
    });
    async function restore() {
        const draft = offer.value;
        if (!draft || restoring.value) return;
        restoring.value = true;
        failed.value = false;
        try {
            const ids = [
                ...new Set(draft.rows.map((r) => r.item_id).filter(Boolean)),
            ];
            const items: ItemOption[] = [];
            while (ids.length)
                items.push(...(await lookup(ids.splice(0, 20).join(','))));
            if (disposed || draft !== offer.value) return;
            const stores = new Set(props.stores.map((s) => String(s.id)));
            for (const field of ['store_id', 'source_store_id'] as const) {
                if (draft.form[field] && !stores.has(draft.form[field])) {
                    draft.form[field] = '';
                    failed.value = true;
                }
            }
            apply(draft, items);
            changed.value = rows
                .filter(
                    (row, i) =>
                        row.item_id &&
                        (!items.some((x) => String(x.id) === row.item_id) ||
                            draft.stock[i] !== quantity(row)),
                )
                .map((r) => r.id);
            offer.value = null;
            markPending(draft.uncertain);
        } catch {
            failed.value = true;
        } finally {
            restoring.value = false;
        }
    }
    return {
        offer,
        saved,
        unavailable,
        restoring,
        failed,
        uncertain,
        changed,
        restore,
        clear,
        markPending,
    };
}

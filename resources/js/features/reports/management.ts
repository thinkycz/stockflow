export type Context = {
    stores: { id: number; name: string; active: boolean; warehouse: boolean }[];
    period: string;
    location: number;
    inactive: boolean;
    today: string;
    item: number;
};
export type Variance = {
    store_id: number;
    item_id: number;
    title: string;
    unit: string | null;
    date: string;
    classification: string;
    expected: number | null;
    counted: number | null;
    difference: number;
    percent: number | null;
    value: number | null;
    estimated: boolean;
    loss: boolean;
    movement_id: number;
    session_id: number | null;
    recurring: boolean;
};
export const metrics = [
    'revenue',
    'margin',
    'income',
    'expenses',
    'profit',
    'wages',
    'rate',
    'consumption',
    'loss',
    'inventory',
    'out',
    'attendance',
] as const;
export type Metric = (typeof metrics)[number];
export type Comparison = {
    store_id: number;
    warehouse: boolean;
    partial?: boolean;
    closed?: boolean;
    unvalued: boolean;
} & Partial<Record<Metric, number | null>>;
export type Issue = {
    store_id: number;
    category: string;
    severity: string;
    record: string;
    date: string | null;
    href: string;
};
export function retailTotals(rows: Comparison[]) {
    const retail = rows.filter((r) => !r.warehouse);
    const sum = (key: Metric) => retail.reduce((s, r) => s + (r[key] ?? 0), 0);
    return Object.fromEntries(
        metrics.map((k) => [
            k,
            k === 'rate'
                ? sum('revenue') > 0
                    ? (100 * sum('wages')) / sum('revenue')
                    : null
                : sum(k),
        ]),
    ) as Record<Metric, number | null>;
}
export function loss(rows: Variance[]) {
    return rows.reduce((v, r) => v - (r.loss ? (r.value ?? 0) : 0), 0);
}
export function rankedItems(rows: Variance[], previous: Variance[]) {
    const groups = new Map<string, Variance[]>();
    for (const r of rows) {
        const key = r.store_id + '-' + r.item_id;
        const group = groups.get(key) ?? [];
        group.push(r);
        groups.set(key, group);
    }
    const prior = new Map<string, number>();
    for (const r of previous) {
        const key = r.store_id + '-' + r.item_id;
        if (r.loss) prior.set(key, (prior.get(key) ?? 0) - (r.value ?? 0));
    }
    return Array.from(groups, ([key, lines]) => ({
        key,
        latest: lines[0],
        frequency: new Set(lines.map((l) => l.session_id).filter(Boolean)).size,
        loss: loss(lines),
        prior: prior.get(key) ?? 0,
        impact: lines.reduce((s, r) => s + Math.abs(r.value ?? 0), 0),
    })).sort((a, b) => b.impact - a.impact);
}

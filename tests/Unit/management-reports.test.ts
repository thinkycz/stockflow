import { expect, test } from 'vitest';
import {
    retailTotals,
    loss,
    rankedItems,
    type Variance,
} from '@/features/reports/management';
test('wage percentages use combined retail revenue and ignore warehouse values', () => {
    const rows = [
        {
            store_id: 1,
            warehouse: false,
            revenue: 100,
            wages: 50,
            unvalued: false,
        },
        {
            store_id: 2,
            warehouse: false,
            revenue: 900,
            wages: 100,
            unvalued: false,
        },
        {
            store_id: 3,
            warehouse: true,
            revenue: 200,
            wages: 20,
            unvalued: false,
        },
    ];
    expect(retailTotals(rows).rate).toBe(15);
    expect(retailTotals([]).rate).toBeNull();
});
test('unvalued changes retain count frequency and corrections do not inflate losses', () => {
    const line: Variance = {
        store_id: 1,
        item_id: 1,
        title: 'Tea',
        unit: 'kg',
        date: '2026-03-05',
        classification: 'missing',
        expected: 1,
        counted: 0.875,
        difference: -0.125,
        percent: -12.5,
        value: -1.25,
        estimated: false,
        loss: true,
        movement_id: 1,
        session_id: 1,
        recurring: true,
    };
    const rows = [
        line,
        { ...line, session_id: 2, value: null },
        { ...line, session_id: null, loss: false, value: 5 },
    ];
    expect(loss(rows)).toBe(1.25);
    expect(rankedItems(rows, [line])[0]).toMatchObject({
        frequency: 2,
        loss: 1.25,
        impact: 6.25,
        prior: 1.25,
    });
});

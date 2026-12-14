import { describe, expect, test } from 'vitest';
import { storeSwitchRefreshUrl } from '@/lib/store-switch-navigation';

describe('store switch navigation', () => {
    test('leaves store-specific details and keeps portable period filters', () => {
        expect(
            storeSwitchRefreshUrl(
                'https://stockflow.test/bank-statements/91#review',
            ),
        ).toBe('/bank-statements');
        expect(
            storeSwitchRefreshUrl(
                'https://stockflow.test/reports?year=2026&month=9&page=3&worker_id=15',
            ),
        ).toBe('/reports?year=2026&month=9');
    });

    test('removes a stale store override while retaining unrelated filters', () => {
        expect(
            storeSwitchRefreshUrl(
                'https://stockflow.test/statements?store_id=12&year=2026&month=7#daily',
            ),
        ).toBe('/statements?year=2026&month=7#daily');
    });

    test('keeps the current URL when it has no store override', () => {
        expect(
            storeSwitchRefreshUrl(
                'https://stockflow.test/dashboard?period_days=30',
            ),
        ).toBe('/dashboard?period_days=30');
    });
});

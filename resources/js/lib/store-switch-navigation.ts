export function storeSwitchRefreshUrl(currentUrl: string): string {
    const url = new URL(currentUrl);

    if (/^\/bank-statements\/\d+\/?$/.test(url.pathname))
        return '/bank-statements';
    if (/^\/inventory-counts\/\d+\/?$/.test(url.pathname))
        return '/inventory-counts/history';
    if (/^\/payroll\/workers\/\d+\/?$/.test(url.pathname)) {
        url.pathname = '/payroll';
        url.hash = '';
    }
    for (const key of ['store_id', 'worker_id', 'page'])
        url.searchParams.delete(key);
    if (
        [
            '/items',
            '/workers',
            '/users',
            '/income-expenses',
            '/reports',
            '/payroll',
            '/stock-movements',
            '/bank-statements',
        ].includes(url.pathname)
    )
        for (const key of Array.from(url.searchParams.keys())) {
            if (
                ![
                    'year',
                    'month',
                    'period_days',
                    'sort',
                    'sort_by',
                    'direction',
                    'date_from',
                    'date_to',
                ].includes(key)
            )
                url.searchParams.delete(key);
        }

    return `${url.pathname}${url.search}${url.hash}`;
}

export function storeSwitchRefreshUrl(currentUrl: string): string {
    const url = new URL(currentUrl);

    url.searchParams.delete('store_id');
    if (
        [
            '/items',
            '/workers',
            '/users',
            '/income-expenses',
            '/reports',
            '/stock-movements',
            '/bank-statements',
        ].includes(url.pathname)
    )
        url.search = '';

    return `${url.pathname}${url.search}${url.hash}`;
}

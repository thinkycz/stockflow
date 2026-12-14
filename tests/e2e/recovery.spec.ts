import { expect, test } from '@playwright/test';
for (const email of ['test@test.com', 'limited@test.com'])
    test('stock entry keyboard and recovery ' + email, async ({ page }) => {
        await page.goto('/login');
        await page.getByLabel('Email').fill(email);
        await page.getByLabel('Password', { exact: true }).fill('password');
        await page.getByRole('button', { name: 'Log in' }).click();
        await page.waitForURL(/dashboard$/);
        await page.goto('/stock-movements/create?mode=incoming');
        const amounts = page.locator('input[step="0.001"]');
        await amounts.first().fill('0.125');
        await amounts.first().press('Enter');
        await expect(amounts).toHaveCount(2);
        await page.keyboard.press('Control+Enter');
        await expect(amounts).toHaveCount(3);
        await page.reload();
        await page.getByRole('button', { name: 'Restore draft' }).click();
        await expect(amounts.first()).toHaveValue('0.125');
        await page.getByRole('button', { name: 'Discard draft' }).click();
        await page.reload();
        await expect(
            page.getByRole('button', { name: 'Restore draft' }),
        ).toHaveCount(0);
    });
test('remember only safe filters, respect explicit links and forget on demand', async ({
    page,
}) => {
    await page.goto('/login');
    await page.getByLabel('Email').fill('test@test.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL(/dashboard$/);
    await page.goto('/bank-statements?status=failed&search=private');
    await page.getByLabel('Remember filters on this device').check();
    await expect
        .poll(() =>
            page.evaluate(() =>
                Object.entries(localStorage)
                    .filter(([k]) => k.startsWith('sf.filters'))
                    .map(([, v]) => v),
            ),
        )
        .toEqual(['status=failed']);
    await page.goto('/bank-statements');
    await expect(page).toHaveURL(/status=failed/);
    await page.goto('/bank-statements?status=review');
    await expect(page.locator('main select').first()).toHaveValue('review');
    await page.getByRole('button', { name: 'Forget filters' }).click();
    await page.goto('/bank-statements');
    await expect(
        page.getByLabel('Remember filters on this device'),
    ).not.toBeChecked();
    await page.goto('/items');
    await page.getByLabel('Remember filters on this device').check();
    await page.getByLabel('Sort order').selectOption('desc');
    await page.waitForURL(/sort=desc/);
    await page.goto('/items');
    await expect(page).toHaveURL(/sort=desc/);
    await page.getByRole('button', { name: 'Reset filters' }).click();
    await expect(page.getByLabel('Sort order')).toHaveValue('asc');
});

test('draft stays with its store and expires on logout', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Email').fill('test@test.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL(/dashboard$/);
    await page.goto('/stock-movements/create?mode=consumption');
    await page.locator('#note').fill('unsent');
    await expect(
        page.getByText('Draft saved in this tab', { exact: false }),
    ).toBeVisible();
    const store = page.locator('aside select[aria-label="Active store"]');
    const before = await store.inputValue();
    const second = await store
        .locator('option:not(:checked)')
        .first()
        .getAttribute('value');
    if (!second) throw Error('Missing fixture');
    await store.selectOption(second);
    await expect(store).toBeEnabled();
    await expect(store).toHaveValue(second);
    await page.reload();
    await expect(page.locator('#note')).toHaveValue('');
    await store.selectOption(before);
    await expect(store).toBeEnabled();
    await expect(
        page.getByRole('button', { name: 'Restore draft' }),
    ).toBeVisible();
    await page.getByRole('button', { name: 'User menu' }).click();
    await page.getByRole('menuitem', { name: 'Log out' }).click();
    await page.waitForURL(/\/login|\/$/);
    await expect
        .poll(() =>
            page.evaluate(() =>
                Object.keys(sessionStorage).filter((k) =>
                    k.startsWith('sf.draft:'),
                ),
            ),
        )
        .toEqual([]);
});
test('blocked storage keeps stock entry usable', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Email').fill('limited@test.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL(/dashboard$/);
    await page.addInitScript(() => {
        const read = Storage.prototype.getItem;
        Storage.prototype.getItem = function (key) {
            if (key.startsWith('sf.')) throw new Error('Storage disabled');
            return read.call(this, key);
        };
    });
    await page.goto('/stock-movements/create?mode=incoming');
    await expect(page.getByText(/Browser storage unavailable/)).toBeVisible();
    await page.locator('#note').fill('still usable');
    await expect(page.locator('#note')).toHaveValue('still usable');
});

test('a lost transfer source and unreviewed stock stay blocked across restores', async ({
    page,
}) => {
    await page.goto('/login');
    await page.getByLabel('Email').fill('test@test.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL(/dashboard$/);
    await page.goto('/stock-movements/create');
    await page.locator('#note').fill('interrupted transfer');
    await expect(
        page.getByText('Draft saved in this tab', { exact: false }),
    ).toBeVisible();
    const key = await page.evaluate(() => {
        const name = Object.keys(sessionStorage).find((k) =>
            k.endsWith('movement:transfer'),
        );
        if (!name) throw Error('Draft missing');
        const draft = JSON.parse(sessionStorage.getItem(name)!);
        draft.form.source_store_id = '99999999';
        draft.stock = [99];
        draft.rows[0].item_id = '55';
        draft.rows[0].quantity = '1';
        sessionStorage.setItem(name, JSON.stringify(draft));
        return draft.requestKey;
    });
    await page.route('**/items/search?**', (route) =>
        route.fulfill({
            json: {
                items: [
                    {
                        id: 55,
                        title: 'Recovery fixture',
                        quantities_by_store: {},
                    },
                ],
            },
        }),
    );
    for (let i = 0; i < 2; i++) {
        await page.reload();
        await page.getByRole('button', { name: 'Restore draft' }).click();
        await expect(page.locator('#source_store_id')).toHaveValue('');
        await expect(
            page
                .getByText('Choose a replacement source store', { exact: true })
                .filter({ visible: true })
                .first(),
        ).toBeVisible();
        await expect(
            page.getByText('Item 55 is unavailable or stock changed.', {
                exact: false,
            }),
        ).toBeVisible();
        await expect(
            page.locator('main button[type=submit]').last(),
        ).toBeDisabled();
        expect(
            await page.evaluate(
                () =>
                    JSON.parse(
                        Object.entries(sessionStorage).find(([name]) =>
                            name.endsWith('movement:transfer'),
                        )![1],
                    ).requestKey,
            ),
        ).toBe(key);
    }
});

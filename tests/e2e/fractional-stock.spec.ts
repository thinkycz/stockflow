import { expect, test } from '@playwright/test';

for (const email of ['test@test.com', 'limited@test.com'])
    test(`fractional movement quantities for ${email}`, async ({ page }) => {
        await page.goto('/login');
        await page.getByLabel('Email').fill(email);
        await page.getByLabel('Password', { exact: true }).fill('password');
        await page.getByRole('button', { name: 'Log in' }).click();
        await page.waitForURL(/\/dashboard$/);
        await page.goto('/stock-movements/create');
        const quantity = page
            .locator('input[type="number"][step="0.001"]')
            .first();
        await quantity.fill('0.125');
        await expect(quantity).toHaveJSProperty('validationMessage', '');
        if (email === 'test@test.com')
            await expect(
                page.getByText('0.125', { exact: true }).first(),
            ).toBeVisible();
        await quantity.fill('0');
        await expect(quantity).not.toHaveJSProperty('validationMessage', '');
    });

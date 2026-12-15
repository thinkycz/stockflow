import { expect, test } from '@playwright/test';
for (const locale of ['en', 'cs', 'sk']) {
    test(
        'management report navigation and responsive filters ' + locale,
        async ({ page }) => {
            await page.goto('/login');
            await page.getByLabel('Email').fill('test@test.com');
            await page.getByLabel('Password', { exact: true }).fill('password');
            await page.getByRole('button', { name: 'Log in' }).click();
            await page.waitForURL(/\/dashboard$/);
            await expect(
                page.locator('a[href$="/reports/exceptions"]').first(),
            ).toBeVisible();
            await page.route('**/reports/**', async (route) => {
                const response = await route.fetch();
                const html = await response.text();
                await route.fulfill({
                    response,
                    body: html
                        .replaceAll('"locale":"en"', `"locale":"${locale}"`)
                        .replaceAll(
                            '&quot;locale&quot;:&quot;en&quot;',
                            `&quot;locale&quot;:&quot;${locale}&quot;`,
                        ),
                });
            });
            for (const report of ['stores', 'variance', 'exceptions']) {
                await page.goto('/reports/' + report);
                await expect(page.locator('#location')).toBeVisible();
                await expect(page.locator('main')).not.toContainText(
                    'management.',
                );
                for (const width of [1440, 768, 390]) {
                    await page.setViewportSize({ width, height: 900 });
                    await expect
                        .poll(() =>
                            page.evaluate(
                                () => document.documentElement.scrollWidth,
                            ),
                        )
                        .toBeLessThanOrEqual(width);
                    if (locale === 'en')
                        await page.screenshot({
                            path: test
                                .info()
                                .outputPath(report + width + '.png'),
                        });
                }
                await page.locator('#location').selectOption({ index: 1 });
                await page
                    .locator('form')
                    .filter({ has: page.locator('#location') })
                    .getByRole('button')
                    .click();
                await expect(page).toHaveURL(/location=\d+/);
            }
        },
    );
}

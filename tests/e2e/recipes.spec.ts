import { createI18n } from 'vue-i18n';
import { formatQuantity } from '../../resources/js/features/recipes/portions';
import { expect, test, type Page } from '@playwright/test';
import cs from '../../resources/js/i18n/cs.json' with { type: 'json' };
import en from '../../resources/js/i18n/en.json' with { type: 'json' };
import sk from '../../resources/js/i18n/sk.json' with { type: 'json' };

async function login(page: Page, email = 'test@test.com'): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Log in' }).click();
    await page.waitForURL(/\/dashboard$/);
}

async function setEmployeeLocale(page: Page, locale: string): Promise<void> {
    await page.goto('/settings');
    const selector = page.locator('#locale');
    await selector.selectOption(locale);
    const response = page.waitForResponse(
        (response) =>
            response.url().endsWith('/settings/profile') &&
            response.request().method() === 'POST',
    );
    await page
        .locator('form')
        .filter({ has: selector })
        .getByRole('button', { name: /./ })
        .click();
    expect((await response).ok()).toBe(true);
    await expect(selector).toHaveValue(locale);
}

async function noOverflow(page: Page): Promise<void> {
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
    ).toBe(true);
}

async function capture(
    page: Page,
    filename: string,
    fullPage = true,
): Promise<void> {
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({
        path: test.info().outputPath(`${filename}.png`),
        fullPage,
        animations: 'disabled',
    });
}

test('the visual library filters instantly and keyboard lookup opens the correct hot drink', async ({
    page,
}) => {
    await login(page);
    await expect(page.getByTestId('recipe-lookup')).toHaveCount(0);
    await page.getByTestId('nav-item-recipes').click();
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(59);
    await expect(
        page.getByRole('button', {
            name: /create|edit|test|archive|manage categories/i,
        }),
    ).toHaveCount(0);
    await capture(page, 'recipes-library-desktop');
    const category = page.getByRole('button', {
        name: 'Browse categories',
        exact: true,
    });
    const drawer = page.getByRole('dialog', {
        name: 'Browse categories',
        exact: true,
    });
    await expect(
        page.getByTestId('recipe-lookup').getByRole('combobox'),
    ).toHaveCount(1);
    await category.click();
    await expect(drawer.getByRole('button')).toHaveCount(11);
    await expect(
        drawer.getByRole('button', { name: /^All recipes/ }),
    ).toHaveAttribute('aria-pressed', 'true');
    await capture(page, 'recipes-categories-desktop', false);
    await drawer.getByRole('button', { name: /^PREPARATIONS/ }).click();
    await expect(drawer).toHaveCount(0);
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(10);
    await category.click();
    await drawer.getByRole('button', { name: /^HOT DRINKS/ }).click();
    await expect(drawer).toHaveCount(0);
    await expect(category).toHaveAttribute('aria-expanded', 'false');
    await expect(category).toBeFocused();
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(7);
    await expect(page).toHaveURL(/category=hot-drinks/);
    await page.reload();
    await expect(category).toContainText('HOT DRINKS');
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(7);
    const search = page.getByRole('combobox', { name: 'Find a recipe' });
    await search.fill('straw cloud');
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(1);
    await page.getByRole('button', { name: 'Clear search' }).click();
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(7);
    await category.click();
    await expect(
        drawer.getByRole('button', { name: /^HOT DRINKS/ }),
    ).toHaveAttribute('aria-pressed', 'true');
    await page.keyboard.press('Escape');
    await expect(drawer).toHaveCount(0);
    await expect(category).toBeFocused();
    await category.click();
    await drawer.getByRole('button', { name: /^All recipes/ }).click();
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(59);
    await expect(page).not.toHaveURL(/category=/);
    await category.click();
    await drawer.getByRole('button', { name: /^MATCHA SPECIALS/ }).click();
    await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(8);
    await expect(
        page.getByRole('link', { name: /Bueno Matcha/ }),
    ).toBeVisible();
    await expect(
        page.getByRole('link', { name: /Pumpkin Spice Matcha/ }),
    ).toBeVisible();
    await category.click();
    await drawer.getByRole('button', { name: /^HOT DRINKS/ }).click();
    await search.fill('straw cloud');
    await expect(page.getByRole('listbox').getByRole('option')).toHaveCount(2);
    await expect(
        page.getByRole('option', { name: /Strawberry Cloud HOT DRINKS/ }),
    ).toBeVisible();
    await search.press('ArrowDown');
    await search.press('Enter');
    await page.waitForURL('/recipes/hot-drinks/strawberry-cloud');
    await expect(
        page.getByRole('heading', { name: 'Strawberry Cloud', exact: true }),
    ).toBeVisible();
    const ingredients = page.getByTestId('recipe-ingredients');
    await expect(ingredients.getByText('140 g', { exact: true })).toBeVisible();
    await expect(ingredients.getByText('3.5 g', { exact: true })).toBeVisible();
    await expect(
        ingredients.getByText('2 pieces', { exact: true }),
    ).toBeVisible();
    await expect(page.getByTestId('recipe-method-step')).toHaveCount(12);
    await capture(page, 'recipes-hot-reference-desktop');
    await noOverflow(page);
    const desktopViewport = page.viewportSize();
    for (const [query, slug, title] of [
        ['bue', 'bueno-matcha', 'Bueno Matcha'],
        ['pump', 'pumpkin-spice-matcha', 'Pumpkin Spice Matcha'],
    ] as const) {
        await search.fill(query);
        await page
            .getByRole('option', {
                name: new RegExp(`${title} MATCHA SPECIALS`),
            })
            .click();
        await page.waitForURL(`/recipes/matcha-specials/${slug}`);
        await expect(
            page.getByRole('heading', { name: title, exact: true }),
        ).toBeVisible();
        await expect(
            ingredients.getByText('140 g', { exact: true }),
        ).toBeVisible();
        await expect(
            ingredients.getByText('4.5 g', { exact: true }),
        ).toBeVisible();
        await expect(
            ingredients.getByText('60 g', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByTestId('recipe-topping-adjustments'),
        ).toHaveCount(0);
        await expect(
            ingredients.getByText('1 full serving cup', { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByTestId('recipe-method-step').filter({
                hasText:
                    'Add ice to the serving cup according to the ingredient list.',
            }),
        ).toHaveCount(1);
        await capture(page, `recipes-${slug}-desktop`);
        await page.setViewportSize({ width: 320, height: 740 });
        await noOverflow(page);
        await capture(page, `recipes-${slug}-mobile`);
        if (desktopViewport) await page.setViewportSize(desktopViewport);
    }
});

for (const [
    locale,
    lookup,
    categoryLabel,
    guided,
    scoops,
    preparations,
    hotDrinks,
    powder,
] of [
    [
        'en',
        'Find a recipe',
        'Browse categories',
        'Guided preparation',
        '3 standard scoops',
        'PREPARATIONS',
        'HOT DRINKS',
        'milk powder',
    ],
    [
        'cs',
        'Najít recept',
        'Procházet kategorie',
        'Příprava krok za krokem',
        '3 standardní odměrky',
        'Přípravy',
        'Horké nápoje',
        'sušené mléko',
    ],
    [
        'sk',
        'Nájsť recept',
        'Prechádzať kategórie',
        'Príprava krok za krokom',
        '3 štandardné odmerky',
        'Prípravy',
        'Horúce nápoje',
        'sušené mlieko',
    ],
] as const) {
    test(`recipe quantities and preparation controls remain readable in ${locale}`, async ({
        page,
    }) => {
        test.setTimeout(90000);
        await page.setViewportSize({ width: 320, height: 740 });
        await login(page);
        await setEmployeeLocale(page, locale);
        await page.goto('/recipes');
        const category = page.getByRole('button', {
            name: categoryLabel,
            exact: true,
        });
        await category.click();
        const drawer = page.getByRole('dialog', {
            name: categoryLabel,
            exact: true,
        });
        await expect(drawer.getByRole('button')).toHaveCount(11);
        await noOverflow(page);
        await capture(page, `recipes-categories-${locale}-small-mobile`, false);
        await drawer
            .getByRole('button', { name: new RegExp(`^${preparations}`) })
            .click();
        await expect(drawer).toHaveCount(0);
        await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(10);
        await category.click();
        await drawer
            .getByRole('button', { name: new RegExp(`^${hotDrinks}`) })
            .click();
        await expect(drawer).toHaveCount(0);
        await expect(category).toContainText(hotDrinks);
        await expect(category).toBeFocused();
        await expect(page.getByTestId('recipe-catalog-row')).toHaveCount(7);
        await noOverflow(page);
        await capture(page, `recipes-library-${locale}-small-mobile`);
        await page.goto('/recipes/hot-drinks/taro-milk-tea');
        await expect(
            page
                .getByTestId('recipe-ingredients')
                .getByText(scoops, { exact: true }),
        ).toBeVisible();
        await expect(
            page.getByRole('combobox', { name: lookup }),
        ).toBeVisible();
        await page.getByRole('tab', { name: guided, exact: true }).click();
        await expect(
            page.getByRole('tab', { name: guided, exact: true }),
        ).toHaveAttribute('aria-selected', 'true');
        await expect(
            page.getByRole('checkbox', { name: new RegExp(scoops) }),
        ).toBeVisible();
        const rowBounds = await page
            .getByTestId('recipe-ingredients')
            .locator('label')
            .evaluateAll((rows) =>
                rows.map((row) => {
                    const name = row.querySelector('span');
                    const amount = row.querySelector('strong');
                    if (!name || !amount)
                        throw new Error(
                            'Ingredient row is missing its name or amount.',
                        );
                    const range = document.createRange();
                    range.selectNodeContents(name);
                    return {
                        nameRight: range.getBoundingClientRect().right,
                        amountLeft: amount.getBoundingClientRect().left,
                    };
                }),
            );
        for (const row of rowBounds)
            expect(row.nameRight).toBeLessThanOrEqual(row.amountLeft);
        await expect(
            page.getByRole('checkbox', {
                name: `${powder} — ${scoops}`,
                exact: true,
            }),
        ).toBeVisible();
        await noOverflow(page);
        await capture(page, `recipes-guided-${locale}-small-mobile`);
        const labels = { en, cs, sk }[locale].recipes;
        const steam = {
            en: 'Steam the milk',
            cs: 'Napařte mléko',
            sk: 'Naparte mlieko',
        }[locale];
        for (const viewport of [
            { width: 1440, height: 1000, name: 'desktop' },
            { width: 320, height: 740, name: 'mobile' },
        ]) {
            await page.setViewportSize(viewport);
            for (const [category, slug, title] of [
                ['matcha-specials', 'bueno-hojicha', 'Bueno Hojicha'],
                ['hot-drinks', 'bueno-hojicha', 'Bueno Hojicha'],
                ['hot-drinks', 'bueno-matcha', 'Bueno Matcha'],
            ] as const) {
                const hot = category === 'hot-drinks';
                const search = page.getByRole('combobox', { name: lookup });
                await search.fill(title);
                const suggestions = page
                    .getByRole('listbox')
                    .getByRole('option')
                    .filter({ hasText: title });
                await expect(suggestions).toHaveCount(2);
                await expect(
                    suggestions.filter({ hasText: hotDrinks }),
                ).toHaveCount(1);
                await suggestions
                    .and(page.locator(`[href="/recipes/${category}/${slug}"]`))
                    .click();
                await page.waitForURL(`/recipes/${category}/${slug}`);
                await expect(
                    page.getByRole('heading', {
                        name: title,
                        exact: true,
                    }),
                ).toBeVisible();
                const ingredients = page.getByTestId('recipe-ingredients');
                await expect(
                    ingredients.getByRole('heading', {
                        name: slug === 'bueno-matcha' ? 'Matcha' : 'Hojicha',
                        exact: true,
                    }),
                ).toBeVisible();
                for (const amount of [
                    140,
                    hot ? 50 : 60,
                    hot ? 3.5 : 4.5,
                    40,
                    20,
                    15,
                ]) {
                    await expect(
                        ingredients.getByText(
                            `${new Intl.NumberFormat(locale).format(amount)} g`,
                            { exact: true },
                        ),
                    ).toBeVisible();
                }
                await expect(
                    ingredients.getByText(`${hot ? 5 : 10} g`, { exact: true }),
                ).toHaveCount(2);
                await expect(
                    ingredients.locator('[data-icon-group="ice"]'),
                ).toHaveCount(hot ? 0 : 1);
                await expect(
                    page.getByRole('heading', { name: steam, exact: true }),
                ).toHaveCount(hot ? 1 : 0);
                await expect(
                    page.getByTestId('recipe-method-step'),
                ).toHaveCount(14);
                await noOverflow(page);
                const proof = `recipes-${slug}-${hot ? 'hot' : 'cold'}-${locale}-${viewport.name}`;
                await capture(page, proof);
                const steps = await page
                    .getByTestId('recipe-method-step')
                    .evaluateAll((rows) =>
                        rows.map((row) => ({
                            title:
                                row.querySelector('h3')?.textContent?.trim() ??
                                '',
                            text:
                                row.querySelector('p')?.textContent?.trim() ??
                                '',
                        })),
                    );
                await page
                    .getByRole('tab', { name: guided, exact: true })
                    .click();
                await expect(page.getByRole('checkbox')).toHaveCount(
                    hot ? 8 : 9,
                );
                await page
                    .getByRole('button', { name: labels.begin, exact: true })
                    .click();
                for (let step = 0; step < steps.length; step++) {
                    await expect(
                        page.getByTestId('guide-step-title'),
                    ).toHaveText(steps[step]!.title);
                    await expect(
                        page.getByTestId('guide-step-text'),
                    ).toHaveText(steps[step]!.text);
                    await noOverflow(page);
                    if (step === 4) await capture(page, `${proof}-guide`);
                    await page
                        .getByRole('button', {
                            name:
                                step === steps.length - 1
                                    ? labels.finish
                                    : labels.next_step,
                            exact: true,
                        })
                        .click();
                }
                await expect(
                    page.getByRole('heading', {
                        name: labels.ready_to_serve,
                        exact: true,
                    }),
                ).toBeVisible();
            }
        }
        await setEmployeeLocale(page, 'en');
    });
}

test('variant selectors retain flavour size and ice choices with informational topping amounts', async ({
    page,
}) => {
    await login(page);
    await page.goto('/recipes/milk-tea/ceylon-jasmine-oolong-milk-tea');
    await page.getByRole('tab', { name: 'M', exact: true }).click();
    await page.getByRole('tab', { name: 'No ice', exact: true }).click();
    await page.getByRole('tab', { name: 'Jasmine', exact: true }).click();
    await expect(page.getByTestId('recipe-selected-variant')).toHaveText(
        'Jasmine — M — No ice',
    );
    await expect(
        page
            .getByTestId('recipe-ingredients')
            .getByText('2–3', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/Top up with jasmine milk tea/)).toBeVisible();
    await page.getByText('Sweetness with toppings', { exact: true }).click();
    await expect(
        page.getByTestId('recipe-topping-component').first(),
    ).toContainText('liquid sugar');
    await page
        .getByRole('tablist', { name: 'Number of toppings' })
        .getByRole('tab', { name: '2', exact: true })
        .click();
    await expect(page.getByTestId('recipe-topping-amount').first()).toHaveText(
        '30 ml',
    );
    await noOverflow(page);
});

test('an employee finds a hot recipe and completes guided preparation on mobile', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, 'limited@test.com');
    await page.goto('/recipes');
    await page.getByRole('combobox', { name: 'Find a recipe' }).fill('banana');
    await page.getByRole('option', { name: /Banana Bread Matcha/ }).click();
    await page.waitForURL('/recipes/hot-drinks/banana-bread-matcha');
    await page
        .getByRole('tab', { name: 'Guided preparation', exact: true })
        .click();
    await page
        .getByRole('checkbox', { name: 'gingerbread syrup — 5 g' })
        .check();
    await expect(page.getByText('1 of 4 ingredients ready')).toBeVisible();
    await capture(page, 'recipes-gather-mobile');
    await page.getByRole('button', { name: 'Begin preparation' }).click();
    await expect(page.getByTestId('guide-step-text')).toContainText(
        'measured gingerbread syrup',
    );
    await page.getByRole('button', { name: 'Done · Next' }).click();
    await page.getByRole('button', { name: 'Done · Next' }).click();
    await expect(page.getByTestId('guide-step-title')).toHaveText(
        'Steam the milk',
    );
    await page.getByRole('button', { name: 'Previous', exact: true }).click();
    await expect(page.getByTestId('guide-step-text')).toContainText(
        'measured banana milk',
    );
    await page.getByRole('button', { name: 'Done · Next' }).click();
    await capture(page, 'recipes-guide-mobile');
    for (let position = 3; position < 8; position++)
        await page.getByRole('button', { name: 'Done · Next' }).click();
    await page.getByRole('button', { name: 'Finish', exact: true }).click();
    await expect(
        page.getByRole('heading', { name: 'Ready to serve' }),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Make another' }).click();
    await expect(page.getByRole('checkbox').first()).not.toBeChecked();
    await noOverflow(page);
});

test('known preparation timers pause resume expire and reset without losing progress', async ({
    page,
}) => {
    await login(page);
    await page.clock.install();
    await page.goto('/recipes/preparations/ceylon-tea-preparation');
    await page
        .getByRole('tab', { name: 'Guided preparation', exact: true })
        .click();
    await page.getByRole('button', { name: 'Begin preparation' }).click();
    await page.getByRole('button', { name: 'Done · Next' }).click();
    await page.getByRole('button', { name: 'Done · Next' }).click();
    await expect(page.getByRole('timer')).toHaveText('10:00');
    await page.getByRole('button', { name: 'Start timer' }).click();
    await page.clock.fastForward(5000);
    await expect(page.getByRole('timer')).toHaveText('9:55');
    await page.getByRole('button', { name: 'Pause timer' }).click();
    await page.clock.fastForward(60000);
    await expect(page.getByRole('timer')).toHaveText('9:55');
    await page.getByRole('button', { name: 'Resume timer' }).click();
    await page.clock.fastForward(595000);
    await expect(page.getByRole('timer')).toHaveText('0:00');
    await expect(
        page.getByText('Time is up. Continue with the next step.'),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Reset timer' }).click();
    await expect(page.getByRole('timer')).toHaveText('10:00');
    await expect(page.getByTestId('guide-step-title')).toHaveText(
        'Heat the mixture',
    );
});

test('mobile search handles missing recipes escape and a second recipe on the detail page', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, 'limited@test.com');
    await page.goto('/recipes/hot-drinks/classic-matcha');
    const search = page.getByRole('combobox', { name: 'Find a recipe' });
    await search.fill('zzzz');
    await expect(page.getByText('No matching recipes')).toBeVisible();
    await search.press('Escape');
    await expect(page.getByRole('listbox')).toHaveCount(0);
    await search.fill('taro');
    await page
        .getByRole('option', { name: /Taro Milk Tea HOT DRINKS/ })
        .click();
    await page.waitForURL('/recipes/hot-drinks/taro-milk-tea');
    await expect(search).toHaveValue('');
    await expect(
        page
            .getByTestId('recipe-ingredients')
            .getByText('3 standard scoops', { exact: true }),
    ).toBeVisible();
    await noOverflow(page);
});

test('classic matcha lists a full cup of ice for iced drinks and the authored chilling cubes for no ice', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, 'limited@test.com');
    await page.goto('/recipes/matcha-latte/classic-matcha-latte');
    const ingredients = page.getByTestId('recipe-ingredients');
    for (const [size, icedMilk, noIceMilk] of [
        ['S', '100 g', '150 g'],
        ['M', '140 g', '240 g'],
    ] as const) {
        await page.getByRole('tab', { name: size, exact: true }).click();
        await page.getByRole('tab', { name: 'With ice', exact: true }).click();
        await expect(
            ingredients.getByText('1 full serving cup', { exact: true }),
        ).toBeVisible();
        await expect(
            ingredients.getByText(icedMilk, { exact: true }),
        ).toBeVisible();
        await page.getByRole('tab', { name: 'No ice', exact: true }).click();
        await expect(
            ingredients.getByText('2–3', { exact: true }),
        ).toBeVisible();
        await expect(
            ingredients.getByText(noIceMilk, { exact: true }),
        ).toBeVisible();
    }
    await page.getByRole('tab', { name: 'With ice', exact: true }).click();
    await page
        .getByRole('tab', { name: 'Guided preparation', exact: true })
        .click();
    await expect(
        page.getByRole('checkbox', { name: 'ice cubes — 1 full serving cup' }),
    ).toBeVisible();
    await capture(page, 'recipes-classic-ice-mobile');
    await page.goto('/recipes/milk-tea/taro-coco-milk-tea');
    await expect(
        ingredients.getByText('coconut milk', { exact: true }),
    ).toBeVisible();
    await expect(
        ingredients.getByText('to 300 ml total mixture', { exact: true }),
    ).toBeVisible();
    await page.getByRole('tab', { name: 'No ice', exact: true }).click();
    await expect(
        ingredients.getByText('to the serving line in each cup', {
            exact: true,
        }),
    ).toBeVisible();
    await noOverflow(page);
});

for (const [locale, reference, guided, begin, groupName] of [
    ['en', 'Recipe overview', 'Guided preparation', 'Begin preparation', 'Ice'],
    [
        'cs',
        'Přehled receptu',
        'Příprava krok za krokem',
        'Začít přípravu',
        'Led',
    ],
    [
        'sk',
        'Prehľad receptu',
        'Príprava krok za krokom',
        'Začať prípravu',
        'Ľad',
    ],
] as const) {
    test(`every recipe and variant renders its complete ingredients, grouping and method in ${locale}`, async ({
        page,
    }) => {
        test.setTimeout(180000);
        await login(page);
        await setEmployeeLocale(page, locale);
        await page.goto('/recipes');
        const links = await page
            .getByTestId('recipe-catalog-row')
            .evaluateAll((rows) =>
                rows.map(
                    (row) =>
                        row.querySelector('a')?.getAttribute('href') ??
                        row.getAttribute('href'),
                ),
            );
        expect(links).toHaveLength(59);
        let variantsChecked = 0;
        let iceRowsChecked = 0;
        for (const link of links) {
            if (!link) throw new Error('Missing recipe link.');
            const response = await page.goto(link);
            const html = await response!.text();
            const payload = html.match(
                /<script data-page="app" type="application\/json">([\s\S]*?)<\/script>/,
            )?.[1];
            if (!payload) throw new Error('Missing Inertia page script.');
            const recipe = JSON.parse(payload).props
                .recipe as import('../../resources/js/features/recipes/types').RecipeDocument;
            const selectable = [
                ...new Set(
                    recipe.variants.flatMap((variant) =>
                        Object.keys(variant.selectors),
                    ),
                ),
            ].filter(
                (dimension) =>
                    new Set(
                        recipe.variants.map(
                            (variant) => variant.selectors[dimension],
                        ),
                    ).size > 1,
            );
            for (const variant of recipe.variants) {
                await page
                    .getByRole('tab', { name: reference, exact: true })
                    .click();
                for (const dimension of selectable) {
                    const tab = page.getByRole('tab', {
                        name: variant.selector_labels[dimension],
                        exact: true,
                    });
                    if ((await tab.getAttribute('aria-selected')) !== 'true')
                        await tab.click();
                }
                if (selectable.length)
                    await expect(
                        page.getByTestId('recipe-selected-variant'),
                    ).toHaveText(variant.name);
                const expected = variant.ingredients.map((ingredient) => ({
                    name: ingredient.name,
                    group: ingredient.group,
                    icon: ingredient.icon_group,
                    amount: formatQuantity(ingredient, locale, (key, values) =>
                        createI18n({
                            legacy: false,
                            locale,
                            messages: { en, cs, sk },
                        }).global.t(key, values),
                    ),
                }));
                const rows = await page
                    .getByTestId('recipe-ingredient-row')
                    .evaluateAll((rows) =>
                        rows.map((row) => ({
                            name: row
                                .querySelector('span:last-of-type')
                                ?.textContent?.trim(),
                            group: row
                                .closest('section')
                                ?.querySelector('h3')
                                ?.textContent?.trim(),
                            icon: row.getAttribute('data-icon-group'),
                            amount: row
                                .querySelector('strong')
                                ?.textContent?.trim(),
                        })),
                    );
                expect(rows).toHaveLength(expected.length);
                for (let index = 0; index < expected.length; index++) {
                    expect(rows[index]).toMatchObject({
                        name: expected[index]!.name,
                        group: expected[index]!.group,
                        icon: expected[index]!.icon,
                    });
                    expect(rows[index]!.amount).toContain(
                        expected[index]!.amount,
                    );
                    if (expected[index]!.icon === 'ice') {
                        expect(rows[index]!.group).toBe(groupName);
                        iceRowsChecked++;
                    }
                }
                const method = await page
                    .getByTestId('recipe-method-step')
                    .evaluateAll((steps) =>
                        steps.map((step) => ({
                            title: step
                                .querySelector('h3')
                                ?.textContent?.trim(),
                            text: step.querySelector('p')?.textContent?.trim(),
                        })),
                    );
                expect(method).toEqual(
                    variant.steps.map((step) => ({
                        title: step.title,
                        text: step.text,
                    })),
                );
                const groups = await page
                    .getByTestId('recipe-ingredient-group')
                    .locator('h3')
                    .allTextContents();
                expect(groups.map((text) => text.trim())).toEqual([
                    ...new Set(
                        variant.ingredients.map(
                            (ingredient) => ingredient.group,
                        ),
                    ),
                ]);
                await page
                    .getByRole('tab', { name: guided, exact: true })
                    .click();
                await expect(page.getByRole('checkbox')).toHaveCount(
                    variant.ingredients.length,
                );
                await page
                    .getByRole('button', { name: begin, exact: true })
                    .click();
                await expect(page.getByTestId('guide-step-title')).toHaveText(
                    variant.steps[0]!.title,
                );
                await expect(page.getByTestId('guide-step-text')).toHaveText(
                    variant.steps[0]!.text,
                );
                await noOverflow(page);
                variantsChecked++;
            }
        }
        expect(variantsChecked).toBe(194);
        expect(iceRowsChecked).toBe(180);
        await setEmployeeLocale(page, 'en');
    });
}

for (const locale of ['en', 'cs', 'sk'] as const) {
    test(`milk tea topping reductions show the correct step and unit in ${locale}`, async ({
        page,
    }) => {
        test.setTimeout(60000);
        await login(page);
        await setEmployeeLocale(page, locale);
        const messages = { en, cs, sk }[locale].recipes;
        const guidance = page.getByTestId('recipe-topping-adjustments');
        const count = guidance.getByRole('tablist', {
            name: messages.topping_adjustments.count,
        });
        for (const width of [1280, 390]) {
            await page.setViewportSize({ width, height: 844 });
            for (const [slug, unit, base] of [
                ['ceylon-jasmine-oolong-milk-tea', 'ml', 40],
                ['matcha-milk-tea', 'g', 55],
            ] as const) {
                await page.goto(`/recipes/milk-tea/${slug}`);
                await page.getByRole('tab', { name: 'L', exact: true }).click();
                await expect(
                    guidance.getByTestId('recipe-topping-amount'),
                ).toHaveText(`${base} ${unit}`);
                for (const [toppings, reduction] of [
                    ['2', 10],
                    ['3', 20],
                ] as const) {
                    await count
                        .getByRole('tab', { name: toppings, exact: true })
                        .click();
                    await expect(
                        guidance.getByTestId('recipe-topping-amount'),
                    ).toHaveText(`${base - reduction} ${unit}`);
                    await expect(
                        guidance.getByTestId('recipe-topping-rule'),
                    ).toHaveText(
                        messages.topping_adjustments.reduction
                            .replace('{amount}', `${reduction} ${unit}`)
                            .replace('{minimum}', `0 ${unit}`),
                    );
                }
                await page.getByRole('tab', { name: 'M', exact: true }).click();
                await expect(
                    count.getByRole('tab', { name: '0–1', exact: true }),
                ).toHaveAttribute('aria-selected', 'true');
                await count
                    .getByRole('tab', { name: '2', exact: true })
                    .click();
                await expect(
                    guidance.getByTestId('recipe-topping-amount'),
                ).toHaveText(slug === 'matcha-milk-tea' ? '35 g' : '25 ml');
                await noOverflow(page);
                if (slug === 'matcha-milk-tea') {
                    await expect(
                        page.getByTestId('recipe-ingredients'),
                    ).not.toContainText(/\d+ ml/);
                    await capture(
                        page,
                        `recipes-matcha-grams-${locale}-${width}`,
                    );
                    await page
                        .getByRole('tab', {
                            name: messages.guided,
                            exact: true,
                        })
                        .click();
                    await page
                        .getByRole('button', {
                            name: messages.begin,
                            exact: true,
                        })
                        .click();
                    await expect(
                        page.getByTestId('guide-step-text'),
                    ).toContainText(
                        locale === 'en'
                            ? 'measured'
                            : locale === 'cs'
                              ? 'odměřené množství'
                              : 'odmerané množstvo',
                    );
                    for (let step = 1; step < 9; step++) {
                        await page
                            .getByRole('button', {
                                name: messages.next_step,
                                exact: true,
                            })
                            .click();
                    }
                    await page
                        .getByRole('button', {
                            name: messages.finish,
                            exact: true,
                        })
                        .click();
                    await expect(
                        page.getByRole('heading', {
                            name: messages.ready_to_serve,
                            exact: true,
                        }),
                    ).toBeVisible();
                }
            }
        }
        await setEmployeeLocale(page, 'en');
    });
}

test('Czech sweetness guidance handles the screenshot case, multiple sweeteners and keyboard selection on phones', async ({
    page,
}) => {
    await login(page);
    await setEmployeeLocale(page, 'cs');
    await page.goto('/recipes/matcha-cloud/milky-matcha-cloud');
    await page.getByRole('tab', { name: 'Bez ledu', exact: true }).click();
    const guidance = page.getByTestId('recipe-topping-adjustments');
    const count = guidance.getByRole('tablist', { name: 'Počet toppingů' });
    await expect(
        guidance.getByTestId('recipe-topping-component'),
    ).toContainText('tekutý cukr');
    await expect(guidance.getByTestId('recipe-topping-amount')).toHaveText(
        '5 g',
    );
    await count.getByRole('tab', { name: '2', exact: true }).click();
    await expect(guidance.getByTestId('recipe-topping-amount')).toHaveText(
        '0 g',
    );
    await expect(
        guidance.getByText('Nepřidávat', { exact: true }),
    ).toBeVisible();
    await capture(page, 'recipes-sweetness-cs-desktop');
    await guidance.screenshot({
        path: test.info().outputPath('recipes-sweetness-cs-detail.png'),
    });
    await page.setViewportSize({ width: 320, height: 740 });
    await capture(page, 'recipes-sweetness-cs-small-mobile');
    await guidance.screenshot({
        path: test.info().outputPath('recipes-sweetness-cs-mobile-detail.png'),
    });
    await noOverflow(page);
    await count
        .getByRole('tab', { name: '2', exact: true })
        .press('ArrowRight');
    await expect(
        count.getByRole('tab', { name: '3', exact: true }),
    ).toHaveAttribute('aria-selected', 'true');
    await expect(guidance.getByTestId('recipe-topping-amount')).toHaveText(
        '0 g',
    );
    await page.getByRole('tab', { name: 'M', exact: true }).click();
    await expect(
        count.getByRole('tab', { name: '0–1', exact: true }),
    ).toHaveAttribute('aria-selected', 'true');
    await expect(guidance.getByTestId('recipe-topping-amount')).toHaveText(
        '10 g',
    );
    await page.getByRole('tab', { name: 'S ledem', exact: true }).click();
    await expect(guidance).toHaveCount(0);
    await page.getByRole('tab', { name: 'Bez ledu', exact: true }).click();
    await expect(
        count.getByRole('tab', { name: '0–1', exact: true }),
    ).toHaveAttribute('aria-selected', 'true');
    await page.goto('/recipes/fresh-fruit-tea/mango-lemon-tea');
    await count.getByRole('tab', { name: '3', exact: true }).click();
    const components = await guidance
        .getByTestId('recipe-topping-component')
        .allTextContents();
    expect(components.length).toBeGreaterThan(1);
    expect(components.join(' ')).not.toMatch(
        /liquid sugar|syrup|Drink base|Top-up/,
    );
    await expect(guidance.getByTestId('recipe-topping-amount')).toHaveText([
        '10 ml',
        '0 ml',
    ]);
    await noOverflow(page);
    await page
        .getByRole('combobox', { name: 'Najít recept', exact: true })
        .fill('pernik');
    await page.getByRole('option', { name: /Banana Bread Matcha/ }).click();
    await page.waitForURL('/recipes/hot-drinks/banana-bread-matcha');
    await expect(
        page
            .getByTestId('recipe-ingredients')
            .getByText('perníkový sirup', { exact: true }),
    ).toBeVisible();
    await expect(guidance).toHaveCount(0);
    await setEmployeeLocale(page, 'en');
});

for (const locale of ['en', 'cs', 'sk'] as const) {
    test(`portions scale ingredients and reset preparation in ${locale} on desktop and mobile`, async ({
        page,
    }) => {
        await login(page);
        await setEmployeeLocale(page, locale);
        const messages = { en, cs, sk }[locale].recipes;
        for (const width of [1280, 390]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto('/recipes/matcha-latte/classic-matcha-latte');
            const portions = page.getByTestId('recipe-portions');
            const plus = page.getByTestId('recipe-portions-plus');
            const minus = page.getByTestId('recipe-portions-minus');
            const amounts = page.getByTestId('ingredient-amount');
            await expect(portions).toHaveText('1');
            await minus.click();
            await expect(portions).toHaveText(locale === 'en' ? '0.5' : '0,5');
            await expect(minus).toBeDisabled();
            await expect(amounts.first()).toHaveText('50 g');
            await plus.click();
            await plus.click();
            await plus.click();
            await expect(portions).toHaveText('3');
            await expect(amounts.first()).toHaveText('300 g');
            await expect(
                page.getByTestId('recipe-method-step').first(),
            ).not.toContainText('100 g');
            await page
                .getByRole('tab', { name: messages.no_ice, exact: true })
                .click();
            await expect(portions).toHaveText('3');
            await expect(amounts.first()).toHaveText('450 g');
            await expect(page.getByTestId('recipe-ingredients')).toContainText(
                '6–9',
            );
            await page
                .getByRole('tab', { name: messages.guided, exact: true })
                .click();
            await expect(portions).toHaveText('3');
            await page.getByRole('checkbox').first().check();
            await minus.click();
            await expect(page.getByRole('checkbox').first()).not.toBeChecked();
            await page
                .getByRole('button', { name: messages.begin, exact: true })
                .click();
            await expect(page.getByTestId('guide-step-title')).toBeVisible();
            await plus.click();
            await expect(page.getByTestId('guide-step-title')).toHaveCount(0);
            await expect(page.getByRole('checkbox').first()).not.toBeChecked();
            await noOverflow(page);
            await capture(page, `recipe-portions-${locale}-${width}`);
            await page.reload();
            await expect(portions).toHaveText('1');
            await plus.click();
            await page
                .getByTestId('recipe-lookup')
                .getByRole('combobox')
                .fill('banana bread');
            await page.getByRole('listbox').getByRole('option').first().click();
            await expect(portions).toHaveText('1');
        }
        await setEmployeeLocale(page, 'en');
    });
}

test('portion changes reset active timers and scale topping guidance', async ({
    page,
}) => {
    await login(page);
    await setEmployeeLocale(page, 'en');
    await page.goto('/recipes/matcha-latte/classic-matcha-latte');
    await page.getByTestId('recipe-portions-plus').click();
    await page.getByTestId('recipe-portions-plus').click();
    const toppings = page.getByTestId('recipe-topping-adjustments');
    await toppings.getByRole('tab', { name: '2', exact: true }).click();
    await expect(page.getByTestId('recipe-topping-amount').first()).toHaveText(
        '45 g',
    );
    await page.getByTestId('recipe-portions-minus').click();
    await expect(page.getByTestId('recipe-topping-amount').first()).toHaveText(
        '30 g',
    );
    await page.goto('/recipes/preparations/black-tapioca');
    await page
        .getByRole('tab', { name: 'Guided preparation', exact: true })
        .click();
    await page
        .getByRole('button', { name: 'Begin preparation', exact: true })
        .click();
    for (let index = 0; index < 4; index++)
        await page
            .getByRole('button', { name: 'Done · Next', exact: true })
            .click();
    await page
        .getByRole('button', { name: 'Start timer', exact: true })
        .click();
    await expect(
        page.getByRole('button', { name: 'Pause timer', exact: true }),
    ).toBeVisible();
    await page.getByTestId('recipe-portions-plus').click();
    await expect(page.getByRole('timer')).toHaveCount(0);
    await page
        .getByRole('button', { name: 'Begin preparation', exact: true })
        .click();
    for (let index = 0; index < 4; index++)
        await page
            .getByRole('button', { name: 'Done · Next', exact: true })
            .click();
    await expect(page.getByRole('timer')).toHaveText('40:00');
    await expect(
        page.getByRole('button', { name: 'Start timer', exact: true }),
    ).toBeVisible();
});

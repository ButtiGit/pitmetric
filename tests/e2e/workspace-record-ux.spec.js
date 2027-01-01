import { expect, test } from '@playwright/test';

test('setup duplication and list filters work without modifying source records', async ({ page }, testInfo) => {
    if (testInfo.project.name.includes('mobile')) await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/setups');

    let filters = page.locator('[data-pm-list-filters]');
    await filters.locator('[name="q"]').fill('E2E Print Setup');
    await filters.locator('[name="filter"]').selectOption('active');
    await filters.locator('[name="sort"]').selectOption('name_desc');
    await filters.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/q=E2E\+Print\+Setup/);
    const source = page.locator('article[id^="setup-"]').filter({ has: page.getByRole('heading', { name: 'E2E Print Setup', exact: true }) });
    await expect(source).toBeVisible();
    await source.getByRole('button', { name: 'Duplicate', exact: true }).click();
    const modal = page.locator('dialog[open]');
    await expect(modal).toBeVisible();
    const copyName = 'E2E Filter Copy ' + testInfo.project.name;
    await modal.locator('input[name="name"]').fill(copyName);
    await modal.getByRole('button', { name: 'Create copy' }).click();
    await expect(page.getByRole('heading', { name: copyName, exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'E2E Print Setup', exact: true })).toBeVisible();

    filters = page.locator('[data-pm-list-filters]');
    await filters.locator('[name="q"]').fill(copyName);
    await filters.locator('button[type="submit"]').click();
    await expect(page.getByRole('heading', { name: copyName, exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'E2E Print Setup', exact: true })).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
    await filters.getByRole('link', { name: 'Reset filters', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'E2E Print Setup', exact: true })).toBeVisible();
});

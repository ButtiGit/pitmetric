import { expect, test } from '@playwright/test';

test('garage links filter related records and allow returning to the exact vehicle', async ({ page }, testInfo) => {
    if (testInfo.project.name.includes('mobile')) await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/garage');
    const vehicle = page.locator('article[id^="vehicle-"]').filter({ has: page.getByRole('heading', { name: 'E2E Baseline Kart', exact: true }) });
    await expect(vehicle).toBeVisible();
    const id = (await vehicle.getAttribute('id')).replace('vehicle-', '');
    await vehicle.locator('[data-pm-vehicle-related] a[href*="/configurations?"]').click();
    await expect(page).toHaveURL(new RegExp(`/configurations\\?vehicle_id=${id}$`));
    const filter = page.locator('[data-pm-vehicle-filter]');
    await expect(filter).toContainText('E2E Baseline Kart');
    await filter.locator('[data-pm-related-record]').click();
    await expect(page).toHaveURL(new RegExp(`/garage#vehicle-${id}$`));
    await expect(page.locator(`#vehicle-${id}`)).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});

test('mobile quick actions launch existing forms even on the current page', async ({ page }, testInfo) => {
    test.skip(!testInfo.project.name.includes('mobile'), 'Mobile navigation only.');
    await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    const tour = page.locator('.pm-tour-card');
    await expect(tour).toBeVisible();
    await tour.locator('[data-pm-tour-skip]').click();
    await expect(tour).toBeHidden();
    const more = page.locator('[data-pm-mobile-more-trigger]');
    const sheet = page.locator('[data-pm-mobile-more]');
    const openAction = async id => {
        await more.click();
        await expect(sheet).toBeVisible();
        await expect(more).toHaveAttribute('aria-expanded', 'true');
        await sheet.locator(`[data-pm-mobile-quick-action="${id}"]`).click();
        await expect(page.locator(`#${id}`)).toBeVisible();
        await expect(sheet).toBeHidden();
        await expect(more).toHaveAttribute('aria-expanded', 'false');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
    };
    await openAction('record-session');
    await page.locator('#record-session [data-pm-dialog-close]').click();
    await expect(page.locator('#record-session')).toBeHidden();
    await openAction('record-session');
    await page.locator('#record-session [data-pm-dialog-close]').click();
    await openAction('create-expense');
    await page.locator('#create-expense [data-pm-dialog-close]').click();
});

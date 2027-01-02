import { expect, test } from '@playwright/test';

test('driver cockpit connects a real contract and creates a new driver and agreement in place', async ({ page }, testInfo) => {
    test.setTimeout(60_000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const mobile = testInfo.project.name.includes('mobile');
    if (mobile) await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/drivers/cockpit');
    const cockpit = page.locator('[data-pm-driver-cockpit]');
    const search = cockpit.locator('input[name="q"]');
    await search.fill('E2E Contract Driver');
    await search.press('Enter');
    await cockpit.locator('[data-pm-cockpit-driver]').filter({ hasText: 'E2E Contract Driver' }).click();
    await expect(cockpit.locator('[data-pm-cockpit-selected-driver]')).toHaveText('E2E Contract Driver');
    await expect(cockpit.locator('[data-pm-cockpit-step]')).toHaveCount(4);
    await expect(cockpit.locator('[data-pm-cockpit-step="kart"]')).toContainText('E2E Contract Kart');
    await expect(cockpit.locator('[data-pm-cockpit-installation]')).toContainText('E2E Contract Engine');
    await expect(cockpit.locator('[data-pm-cockpit-remaining]')).toContainText('5');
    async function noHorizontalScroll() {
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
    }
    await noHorizontalScroll();
    if (!mobile) {
        await page.setViewportSize({ width: 768, height: 1024 });
        await noHorizontalScroll();
    }
    await cockpit.getByRole('link', { name: 'Change driver', exact: true }).click();
    await cockpit.getByRole('button', { name: 'New driver', exact: true }).click();
    const createDriver = page.locator('#cockpit-create-driver');
    const name = `Cockpit New ${testInfo.project.name}`;
    await createDriver.locator('input[name="display_name"]').fill(name);
    await createDriver.locator('input[name="racing_number"]').fill(mobile ? '91' : '90');
    await createDriver.locator('button[type="submit"]').click();
    await expect(cockpit.locator('[data-pm-cockpit-selected-driver]')).toHaveText(name);
    await expect(cockpit.locator('[data-pm-cockpit-next]')).toHaveAttribute('data-pm-cockpit-next', 'new_contract');
    await cockpit.getByRole('button', { name: 'New contract', exact: true }).click();
    const createContract = page.locator('#cockpit-create-contract');
    const year = mobile ? '2033' : '2032';
    await createContract.locator('input[name="season"]').fill(`Cockpit ${year}`);
    await createContract.locator('input[name="initial_races"]').fill('4');
    await createContract.locator('input[name="starts_on"]').fill(`${year}-01-01`);
    await createContract.locator('input[name="ends_on"]').fill(`${year}-12-31`);
    await createContract.locator('select[name="vehicle_id"]').selectOption({ label: 'E2E Contract Kart' });
    await createContract.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/drivers\/cockpit\?driver_id=\d+&contract_id=\d+/);
    await expect(cockpit.locator('[data-pm-cockpit-remaining]')).toContainText('4');
    await expect(cockpit.locator('[data-pm-cockpit-selected-driver]')).toHaveText(name);
    await noHorizontalScroll();
    expect(errors).toEqual([]);
});

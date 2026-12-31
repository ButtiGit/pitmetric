import { expect, test } from '@playwright/test';

test('workspace controls, CRUD dialogs and data tables share light and dark styling', async ({ page }, testInfo) => {
    const mobile = testInfo.project.name.includes('mobile');
    await page.setViewportSize({ width: mobile ? 320 : 1440, height: 900 });
    await page.emulateMedia({ colorScheme: 'dark' });

    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    await page.goto('/components');
    const trigger = page.locator('button[aria-controls="create-component"]');
    const dialog = page.locator('#create-component');
    const field = dialog.locator('input[name="name"]');
    const select = dialog.locator('select[name="metric_key"]');
    const submit = dialog.locator('button[type="submit"]');
    const close = dialog.locator('[data-pm-dialog-close]');
    const table = page.locator('table.pm-data-table[data-pm-responsive-table]').first();

    await expect(table).toBeVisible();
    await expect(trigger).toHaveCSS('background-color', 'rgb(225, 6, 0)');
    await expect(trigger).toHaveCSS('border-radius', '6px');
    await trigger.click();
    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveCSS('background-color', 'rgb(17, 20, 25)');
    await expect(field).toHaveCSS('border-radius', '6px');
    await expect(select).toHaveCSS('border-radius', '6px');
    await expect(close).toHaveCSS('min-width', '44px');
    await expect(field).not.toHaveCSS('border-top-color', 'rgb(239, 123, 123)');

    const bounds = await dialog.boundingBox();
    expect(bounds.x).toBeGreaterThanOrEqual(-1);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(page.viewportSize().width + 1);
    expect(bounds.y + bounds.height).toBeLessThanOrEqual(page.viewportSize().height + 1);
    if (!mobile) {
        expect(bounds.width).toBeLessThanOrEqual(768 + 1);
    }
    await field.fill('Temporary browser check');
    await select.selectOption('distance');
    await expect(select).toHaveValue('distance');
    // Pointer hover must not override the visible keyboard/input focus ring.
    if (!mobile) await field.hover();
    await field.focus();
    await expect(field).toBeFocused();
    await expect(field).toHaveCSS('border-top-color', 'rgb(255, 98, 94)');
    await submit.evaluate(element => { element.disabled = true; });
    await expect(submit).toHaveCSS('cursor', 'not-allowed');
    await expect(submit).toHaveCSS('background-color', 'rgb(36, 41, 48)');
    await submit.evaluate(element => { element.disabled = false; });

    await page.evaluate(() => { window.Flux.appearance = 'light'; });
    await expect(dialog).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(field).toHaveCSS('color', 'rgb(21, 25, 31)');
    await expect(table.locator('thead')).toHaveCSS('background-color', 'rgb(240, 242, 244)');
    await close.click();
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
    await trigger.click();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();

    await page.goto('/expenses');
    const card = page.locator('.pm-stat-card').first();
    await expect(card).toBeVisible();
    await expect(card).toHaveCSS('border-radius', '8px');
    await expect(card).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(page.locator('table.pm-data-table').first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});

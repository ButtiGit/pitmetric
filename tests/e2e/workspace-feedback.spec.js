import { expect, test } from '@playwright/test';

test('CRUD forms announce saving, reopen with one error summary and report success', async ({ page }, testInfo) => {
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/circuits');

    const dialog = page.locator('#create-circuit');
    const trigger = page.locator('button[aria-controls="create-circuit"]');
    const form = dialog.locator('form');
    const name = `E2E feedback ${testInfo.project.name}`;
    const length = form.locator('[name="length_meters"]');
    const summary = page.locator('[data-pm-page-errors]');
    await trigger.click();
    await form.locator('[name="name"]').fill(name);
    await form.locator('[name="layout_name"]').fill('Feedback layout');
    await length.evaluate(element => element.removeAttribute('min'));
    await length.fill('0');

    // Delay the request, not the response, to observe the busy UI.
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**/circuits', async route => {
        if (route.request().method() === 'POST') await gate;
        await route.continue();
    });
    const clicking = form.locator('button[type="submit"]').click();
    try {
        await expect(form).toHaveAttribute('aria-busy', 'true');
        await expect(dialog.locator('[data-pm-submit-status]')).toBeVisible();
    } finally {
        release();
    }
    await clicking;
    await expect(dialog.locator('[data-pm-form-errors]')).toBeVisible();
    await expect(dialog.locator('[data-pm-form-errors]')).toBeFocused();
    await expect(summary).toBeHidden();
    await expect(length).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('[name="name"]')).toHaveValue(name);
    await expect(length).toHaveValue('0');

    await dialog.locator('[data-pm-dialog-close]').click();
    await expect(summary).toBeVisible();
    await trigger.click();
    await length.fill('1024');
    await form.locator('button[type="submit"]').click();
    await expect(page.locator('[data-pm-feedback="success"]')).toBeVisible();
    await expect(page.getByRole('heading', { name, exact: true })).toBeVisible();
});

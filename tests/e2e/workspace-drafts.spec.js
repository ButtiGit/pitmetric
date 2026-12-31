import { expect, test } from '@playwright/test';

async function login(page, testInfo) {
    if (testInfo.project.name.includes('mobile')) await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/garage');
}

const draftKeys = page => page.evaluate(() => Object.keys(sessionStorage).filter(key => key.startsWith('pitmetric:workspace-draft:v1:')));

test('draft survives closing and reload, warns before leaving, retains validation errors and clears after save', async ({ page }, testInfo) => {
    await login(page, testInfo);
    const trigger = page.locator('button[aria-controls="create-vehicle"]');
    const modal = page.locator('#create-vehicle');
    const form = modal.locator('form[data-pm-draft]');
    const name = `E2E draft ${testInfo.project.name}`;
    await trigger.click();
    await form.locator('[name="name"]').fill(name);
    await form.locator('[name="category"]').selectOption('formula');
    await form.locator('[name="notes"]').fill('Draft notes');
    await expect(modal.locator('[data-pm-draft-state="saved"]')).toBeVisible();
    expect((await draftKeys(page)).length).toBe(1);

    // Check the real navigation hook without leaving the current draft.
    page.once('dialog', async dialog => {
        expect(dialog.type()).toBe('confirm');
        await dialog.dismiss();
    });
    await page.evaluate(() => window.Livewire.navigate('/circuits'));
    await expect(page).toHaveURL(/\/garage$/);
    expect(await page.evaluate(() => {
        const event = new Event('beforeunload', { cancelable: true });
        window.dispatchEvent(event);
        return event.defaultPrevented;
    })).toBe(true);
    await modal.locator('[data-pm-dialog-close]').click();
    await expect(modal).toBeHidden();
    await page.reload();
    await trigger.click();
    await expect(modal.locator('[data-pm-draft-state="restored"]')).toBeVisible();
    await expect(form.locator('[name="name"]')).toHaveValue(name);
    await expect(form.locator('[name="category"]')).toHaveValue('formula');
    await expect(form.locator('[name="notes"]')).toHaveValue('Draft notes');

    const year = form.locator('[name="year"]');
    await year.evaluate(element => element.removeAttribute('min'));
    await year.fill('1800');
    await form.locator('button[type="submit"]').click();
    await expect(modal.locator('[data-pm-form-errors]')).toBeVisible();
    await expect(form.locator('[name="name"]')).toHaveValue(name);
    await expect(year).toHaveValue('1800');
    expect((await draftKeys(page)).length).toBe(1);
    await year.fill('2026');
    await form.locator('button[type="submit"]').click();
    await expect(page.getByRole('heading', { name, exact: true })).toBeVisible();
    await expect.poll(async () => (await draftKeys(page)).length).toBe(0);
    await trigger.click();
    await expect(form.locator('[name="name"]')).toHaveValue('');
    await form.locator('[name="name"]').fill('Discard this');
    page.once('dialog', dialog => dialog.accept());
    await modal.locator('[data-pm-draft-discard]').click();
    await expect(form.locator('[name="name"]')).toHaveValue('');
    expect((await draftKeys(page)).length).toBe(0);
    await modal.locator('[data-pm-dialog-close]').click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});

test('blocked browser storage never claims a draft was saved and warns before closing', async ({ page }, testInfo) => {
    await page.addInitScript(() => {
        const original = Storage.prototype.setItem;
        Storage.prototype.setItem = function (key, value) {
            if (key.startsWith('pitmetric:workspace-draft:v1:')) throw new DOMException('Storage blocked', 'QuotaExceededError');
            return original.call(this, key, value);
        };
    });
    await login(page, testInfo);
    const modal = page.locator('#create-vehicle');
    await page.locator('button[aria-controls="create-vehicle"]').click();
    await modal.locator('[name="name"]').fill('Not persisted');
    await expect(modal.locator('[data-pm-draft-state="unavailable"]')).toBeVisible();
    page.once('dialog', dialog => dialog.dismiss());
    await modal.locator('[data-pm-dialog-close]').click();
    await expect(modal).toBeVisible();
    page.once('dialog', dialog => dialog.accept());
    await modal.locator('[data-pm-dialog-close]').click();
    await expect(modal).toBeHidden();
});

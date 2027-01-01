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

test('offline and unconfirmed submissions preserve data without an automatic retry', async ({ page, context }, testInfo) => {
    await login(page, testInfo);
    const trigger = page.locator('button[aria-controls="create-vehicle"]');
    const modal = page.locator('#create-vehicle');
    const form = modal.locator('form[data-pm-draft]');
    const name = `E2E recovery ${testInfo.project.name}`;
    await trigger.click();
    await form.locator('[name="name"]').fill(name);
    await form.locator('[name="notes"]').fill('Recover after interruption');
    let posts = 0;
    await page.route('**/garage', async route => {
        if (route.request().method() === 'POST') {
            posts++;
            await route.fulfill({ status: 503, contentType: 'text/plain', body: 'Temporary interruption' });
        } else await route.continue();
    });

    await context.setOffline(true);
    await form.locator('button[type="submit"]').click();
    await expect(modal.locator('[data-pm-draft-state="offline"]')).toBeVisible();
    await expect(form.locator('[name="name"]')).toHaveValue(name);
    await expect(form).not.toHaveAttribute('aria-busy', 'true');
    expect(posts).toBe(0);
    await context.setOffline(false);

    await form.locator('button[type="submit"]').click();
    await expect(page.getByText('Temporary interruption')).toBeVisible();
    expect(posts).toBe(1);
    await page.goto('/garage');
    await trigger.click();
    await expect(modal.locator('[data-pm-draft-state="unconfirmed"]')).toBeVisible();
    await expect(form.locator('[name="name"]')).toHaveValue(name);
    await expect(form.locator('[name="notes"]')).toHaveValue('Recover after interruption');
    expect(posts).toBe(1);
    await page.unroute('**/garage');
    await form.locator('button[type="submit"]').click();
    await expect(page.getByRole('heading', { name, exact: true })).toBeVisible();
    await expect.poll(async () => (await draftKeys(page)).length).toBe(0);
});

test('a rejected edit never prefills the create form or another vehicle', async ({ page }, testInfo) => {
    await login(page, testInfo);
    const trigger = page.locator('button[aria-controls^="edit-vehicle-"]').first();
    const id = await trigger.getAttribute('aria-controls');
    const modal = page.locator(`#${id}`);
    const form = modal.locator('form[data-pm-draft]');
    const siblings = page.locator(`dialog[id^="edit-vehicle-"]:not(#${id}) input[name="name"]`);
    const defaults = await siblings.evaluateAll(fields => fields.map(field => field.value));
    await trigger.click();
    await form.locator('[name="name"]').fill('Rejected change');
    const year = form.locator('[name="year"]');
    await year.evaluate(element => element.removeAttribute('min'));
    await year.fill('1800');
    await form.locator('button[type="submit"]').click();
    await expect(modal.locator('[data-pm-form-errors]')).toBeVisible();
    await expect(form).toHaveAttribute('data-pm-validation-target', '');
    await expect(form.locator('[name="name"]')).toHaveValue('Rejected change');
    await expect(year).toHaveValue('1800');
    await expect(page.locator('#create-vehicle input[name="name"]')).toHaveValue('');
    expect(await siblings.evaluateAll(fields => fields.map(field => field.value))).toEqual(defaults);
    await expect(form.locator('input[name="_method"]')).toHaveValue('PUT');
    await expect(form.locator('input[name="_pm_dialog"]')).toHaveCount(1);
    await modal.locator('[data-pm-dialog-close]').click();
});

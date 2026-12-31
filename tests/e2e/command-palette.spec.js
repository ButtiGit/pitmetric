import { expect, test } from '@playwright/test';

test('workspace command palette searches and opens an exact record on desktop and at 320px', async ({ page }, testInfo) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const mobile = testInfo.project.name.includes('mobile');
    if (mobile) await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    // A real first-time user dismisses the onboarding tour before using the workspace.
    const tour = page.locator('.pm-tour-card');
    await expect(tour).toBeVisible();
    await tour.locator('[data-pm-tour-skip]').click();
    await expect(tour).toBeHidden();
    const dialog = page.locator('[data-pm-command-palette]');
    const input = dialog.locator('[data-pm-command-input]');
    const open = async () => {
        if (mobile) {
            await page.locator('[data-pm-mobile-more-trigger]').click();
            await page.locator('[data-pm-mobile-more] [data-pm-command-open]').click();
        } else {
            await page.keyboard.press('Control+k');
        }
        await expect(dialog).toBeVisible();
        await expect(input).toBeFocused();
    };
    await open();
    await expect(dialog.locator('[role="option"]').first()).toBeVisible();
    await expect(input).toHaveAttribute('aria-activedescendant', 'pm-command-option-0');
    await input.press('ArrowDown');
    await expect(input).toHaveAttribute('aria-activedescendant', 'pm-command-option-1');
    await input.press('Escape');
    await expect(dialog).toBeHidden();
    await open();
    await input.fill('E2E Baseline Kart');
    const vehicle = dialog.locator('[role="option"][href^="/garage#vehicle-"]').filter({ hasText: 'E2E Baseline Kart' });
    await expect(vehicle).toBeVisible();
    const href = await vehicle.getAttribute('href');
    expect(await page.evaluate(() => {
        const rect = document.querySelector('[data-pm-command-palette]').getBoundingClientRect();
        return rect.left >= 0 && rect.right <= innerWidth + 1 && document.documentElement.scrollWidth <= innerWidth + 1;
    })).toBeTruthy();
    if (mobile) await vehicle.click();
    else await input.press('Enter');
    await expect(page).toHaveURL(/\/garage#vehicle-\d+$/);
    await expect(page.locator(href.slice(href.indexOf('#')))).toBeVisible();
    await expect(dialog).toBeHidden();
    expect(errors).toEqual([]);
});

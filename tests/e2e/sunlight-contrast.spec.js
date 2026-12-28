import { expect, test } from '@playwright/test';

test('sunlight mode is accessible, survives navigation and respects the selected appearance', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    await page.goto('/settings/appearance');

    const workspace = page.locator('[data-pm-workspace]');
    const setting = workspace.locator('[data-pm-sunlight-toggle]');
    await expect(setting).toHaveAccessibleName(/Alto contrasto|High contrast/i);
    await expect(setting).toHaveAttribute('aria-pressed', 'false');
    await page.evaluate(() => { window.Flux.appearance = 'dark'; });
    await setting.focus();
    await page.keyboard.press('Space');
    await expect(setting).toHaveAttribute('aria-pressed', 'true');
    await expect(workspace).toHaveCSS('background-color', 'rgb(0, 0, 0)');
    expect(await page.evaluate(() => window.Flux.appearance)).toBe('dark');

    await page.evaluate(() => { window.Flux.appearance = 'light'; });
    await expect(workspace).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await page.reload();
    await expect(setting).toHaveAttribute('aria-pressed', 'true');
    await expect(workspace).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    expect(await page.evaluate(() => window.Flux.appearance)).toBe('light');

    await page.setViewportSize({ width: 320, height: 844 });
    await page.goto('/pit');
    const quick = page.locator('[data-pm-mobile-header] [data-pm-sunlight-toggle]');
    await expect(quick).toBeVisible();
    await expect(quick).toHaveAttribute('aria-pressed', 'true');
    const box = await quick.boundingBox();
    expect(box.width).toBeGreaterThanOrEqual(44);
    expect(box.height).toBeGreaterThanOrEqual(44);
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(320);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();

    await quick.click();
    await expect(quick).toHaveAttribute('aria-pressed', 'false');
    await expect(workspace).toHaveCSS('background-color', 'rgb(245, 246, 248)');
    await page.reload();
    await expect(quick).toHaveAttribute('aria-pressed', 'false');
});

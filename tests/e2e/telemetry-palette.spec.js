import { expect, test } from '@playwright/test';

test('telemetry controls, comparison legend and canvases use the semantic palette', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    // Check an authenticated response after the same cache refresh used in deployment.
    const response = await page.goto('/telemetry');
    expect(response.status()).toBe(200);
    const comparisons = page.locator('input[name="compare[]"]');
    await expect(comparisons).toHaveCount(2);
    for (const comparison of await comparisons.all()) {
        await comparison.check();
        await expect(comparison).toHaveCSS('accent-color', 'rgb(225, 6, 0)');
    }
    await page.getByRole('button', { name: /aggiorna confronto|update comparison/i }).click();

    const series = page.locator('[data-pm-telemetry-series]');
    await expect(series).toHaveCount(2);
    await expect(series.nth(0)).toContainText(/E2E telemetry/);
    await expect(series.nth(0).locator('.pm-telemetry-series-key')).toHaveCSS('color', 'rgb(255, 119, 115)');
    await expect(series.nth(1).locator('.pm-telemetry-series-key')).toHaveCSS('color', 'rgb(126, 179, 255)');
    const canvas = page.locator('#telemetry-charts canvas').first();
    await expect(canvas).toBeVisible();
    await expect.poll(() => canvas.evaluate(element => Array.from(element.getContext('2d').getImageData(0, 0, 1, 1).data))).toEqual([11, 13, 16, 255]);
    await expect(page.locator('#telemetry-channel-controls input').first()).toHaveCSS('accent-color', 'rgb(225, 6, 0)');

    // Theme changes redraw both canvas types; leave layout and controls intact.
    await page.evaluate(() => { window.Flux.appearance = 'light'; });
    await expect(series.nth(0).locator('.pm-telemetry-series-key')).toHaveCSS('color', 'rgb(185, 5, 0)');
    await expect.poll(() => canvas.evaluate(element => Array.from(element.getContext('2d').getImageData(0, 0, 1, 1).data))).toEqual([245, 246, 248, 255]);
    await expect(page.locator('#telemetry-map')).toBeVisible();
    expect(pageErrors).toEqual([]);
});

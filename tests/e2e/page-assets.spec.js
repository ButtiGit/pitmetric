import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

const manifest = JSON.parse(readFileSync(new URL('../../public/build/manifest.json', import.meta.url), 'utf8'));

test('workspace loads Pit Mode assets only when navigating into Pit Mode', async ({ page }) => {
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    await page.goto('/dashboard');
    await expect(page.locator('[data-pm-workspace]')).toBeVisible();
    await page.waitForFunction(() => window.Livewire && document.readyState === 'complete');
    const resourceNames = () => page.evaluate(() => performance.getEntriesByType('resource').map(entry => new URL(entry.name).pathname));
    const pitAssets = [manifest['resources/js/in-pista.js'].file, manifest['resources/css/in-pista.css'].file];
    const otherAssets = ['pitmetric-demo', 'championship-import', 'session-weather', 'circuit-geolocation', 'telemetry-comparison', 'f1-live']
        .map(name => manifest[`resources/js/${name}.js`].file);
    const report = manifest['resources/css/weekend-report.css'].file;
    for (const file of [...pitAssets, ...otherAssets, report]) {
        expect((await resourceNames()).some(path => path.endsWith(file)), file).toBe(false);
    }

    for (let visit = 0; visit < 2; visit++) {
        await page.evaluate(() => window.Livewire.navigate('/pit'));
        await expect(page).toHaveURL(/\/pit(?:\?|$)/);
        await expect(page.locator('[data-in-pista]')).toHaveAttribute('data-in-pista-initialized', 'true');
        for (const file of pitAssets) {
            await expect.poll(async () => (await resourceNames()).some(path => path.endsWith(file))).toBe(true);
        }
        await page.evaluate(() => window.Livewire.navigate('/dashboard'));
        await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
        await expect(page.locator('[data-in-pista]')).toHaveCount(0);
    }
    expect(pageErrors).toEqual([]);
});

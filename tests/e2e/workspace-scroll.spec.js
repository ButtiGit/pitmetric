import { expect, test } from '@playwright/test';

test('workspace uses one invisible document scrollbar without blocking long pages', async ({ page }) => {
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    for (const route of ['/dashboard', '/garage', '/sessions']) {
        await page.goto(route);
        const workspace = page.locator('[data-pm-workspace]');
        await expect(workspace).toBeVisible();

        // Guarantee a long page even when the seeded workspace has few records.
        await workspace.evaluate(element => {
            const tail = document.createElement('div');
            tail.style.height = '1800px';
            tail.style.flexShrink = '0';
            tail.dataset.scrollTestTail = '';
            element.append(tail);
        });

        const layout = await workspace.evaluate(element => ({
            rootScrollbar: getComputedStyle(document.documentElement).scrollbarWidth,
            mainOverflowY: getComputedStyle(element).overflowY,
            mainOverflowX: getComputedStyle(element).overflowX,
            rootScrollable: document.scrollingElement.scrollHeight > window.innerHeight,
        }));
        expect(layout.rootScrollbar).toBe('none');
        expect(layout.mainOverflowY).toBe('visible');
        expect(layout.mainOverflowX).toBe('clip');
        expect(layout.rootScrollable).toBe(true);

        await page.evaluate(() => window.scrollTo(0, 0));
        await page.locator('[data-scroll-test-tail]').scrollIntoViewIfNeeded();
        await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
        expect(await workspace.evaluate(element => element.scrollTop)).toBe(0);
    }
});

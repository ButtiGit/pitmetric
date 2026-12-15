import { expect, test } from '@playwright/test';

test('workspace keeps navigation stationary and scrolls long content without visible tracks', async ({ page }, testInfo) => {
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);
    const mobile = testInfo.project.name.includes('mobile');

    for (const route of ['/dashboard', '/garage', '/sessions']) {
        await page.goto(route);
        const workspace = page.locator('[data-pm-workspace]');
        await expect(workspace).toBeVisible();

        // Guarantee a long page even when the seeded workspace has few records.
        await workspace.evaluate(element => {
            const tail = document.createElement('div');
            tail.style.height = '1800px';
            tail.dataset.scrollTestTail = '';
            element.append(tail);
        });

        const layout = await workspace.evaluate(element => ({
            rootScrollbar: getComputedStyle(document.documentElement).scrollbarWidth,
            mainScrollbar: getComputedStyle(element).scrollbarWidth,
            mainOverflowY: getComputedStyle(element).overflowY,
            rootScrollable: document.scrollingElement.scrollHeight > window.innerHeight + 1,
            mainScrollable: element.scrollHeight > element.clientHeight + 1,
        }));
        expect(layout.rootScrollbar).toBe('none');
        if (mobile) {
            expect(layout.mainOverflowY).toBe('visible');
            expect(layout.rootScrollable).toBe(true);
        } else {
            expect(layout.mainScrollbar).toBe('none');
            expect(layout.mainOverflowY).toBe('auto');
            expect(layout.rootScrollable).toBe(false);
            expect(layout.mainScrollable).toBe(true);
        }

        const chrome = page.locator(mobile ? '[data-pm-mobile-header]' : '.pm-mobile-sidebar');
        await expect(chrome).toBeVisible();
        const initial = await chrome.boundingBox();

        await page.locator('[data-scroll-test-tail]').scrollIntoViewIfNeeded();
        await expect.poll(() => mobile
            ? page.evaluate(() => window.scrollY)
            : workspace.evaluate(element => element.scrollTop)).toBeGreaterThan(0);

        const after = await chrome.boundingBox();
        expect(initial).not.toBeNull();
        expect(after).not.toBeNull();
        expect(Math.abs(after.y - initial.y)).toBeLessThanOrEqual(2);
        if (!mobile) {
            expect(await page.evaluate(() => window.scrollY)).toBe(0);
            expect(Math.abs(after.y + after.height - page.viewportSize().height)).toBeLessThanOrEqual(2);
        } else {
            expect(await workspace.evaluate(element => element.scrollTop)).toBe(0);
        }

        const area = page.locator('[data-pm-area-nav]');
        if (await area.count()) {
            const bar = await area.boundingBox();
            expect(bar).not.toBeNull();
            expect(Math.abs(bar.y - (mobile ? after.y + after.height : 0))).toBeLessThanOrEqual(2);
        }
    }
});

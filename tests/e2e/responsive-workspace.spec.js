import { expect, test } from '@playwright/test';

test('phone, tablet and desktop use one dashboard and reserve their own navigation space', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name.includes('mobile'), 'Viewport transition is covered once; touch regression is separate.');
    test.setTimeout(120_000);
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    for (const [width, height] of [[640, 800], [672, 800], [673, 800], [768, 1024], [834, 1194], [844, 390], [1024, 768], [1440, 900]]) {
        await page.setViewportSize({ width, height });
        await page.goto('/dashboard');
        const workspace = page.locator('body.pm-document-scroll > [data-pm-workspace]');
        const cockpit = page.locator('[data-pm-mobile-cockpit]');
        const next = page.locator('[data-pm-dashboard-next]');
        const stats = page.locator('[data-pm-dashboard-stats]');
        const nav = page.locator('[data-pm-mobile-bottom-nav]');
        const sidebar = page.locator('.pm-mobile-sidebar');

        if (width <= 672) {
            await expect(cockpit).toBeVisible();
            await expect(next).toBeHidden();
            await expect(stats).toBeHidden();
        } else {
            await expect(cockpit).toBeHidden();
            await expect(next).toBeVisible();
            await expect(stats).toBeVisible();
            const grid = await stats.evaluate(element => ({
                columns: getComputedStyle(element).gridTemplateColumns.split(' ').length,
                contentWidth: element.closest('[data-pm-mobile-dashboard]').getBoundingClientRect().width
                    - parseFloat(getComputedStyle(element.closest('[data-pm-mobile-dashboard]')).paddingLeft)
                    - parseFloat(getComputedStyle(element.closest('[data-pm-mobile-dashboard]')).paddingRight),
            }));
            expect(grid.columns, `Dashboard at ${width}px`).toBe(grid.contentWidth >= 832 ? 4 : 2);
        }

        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();

        if (width < 1024) {
            await expect(nav).toBeVisible();
            const navigationBox = await nav.boundingBox();
            if (width > 672) {
                expect(navigationBox.width).toBeLessThanOrEqual(544 + 1);
                expect(Math.abs(navigationBox.x + navigationBox.width / 2 - width / 2)).toBeLessThanOrEqual(1);
            }
            await workspace.evaluate(element => {
                const end = document.createElement('button');
                end.textContent = 'Last workspace action';
                end.dataset.pmResponsiveTestEnd = '';
                end.style.cssText = 'display:block;height:44px;margin:0;';
                element.insertBefore(end, element.querySelector('[data-pm-mobile-bottom-nav]'));
                window.scrollTo(0, document.scrollingElement.scrollHeight);
            });
            await expect.poll(async () => {
                const last = await page.locator('[data-pm-responsive-test-end]').boundingBox();
                const bar = await nav.boundingBox();
                return bar.y - last.y - last.height;
            }, { message: `Last action is not covered at ${width} × ${height}` }).toBeGreaterThanOrEqual(0);
        } else {
            await expect(nav).toBeHidden();
            await expect(sidebar).toBeVisible();
            await expect(workspace).toHaveCSS('overflow-y', 'auto');
        }
    }
});

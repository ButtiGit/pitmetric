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
        const workspace = page.locator('body.pm-document-scroll > [data-pm-workspace]');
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
        const area = workspace.locator('[data-pm-area-nav]');
        const initialArea = await area.count() ? await area.boundingBox() : null;

        await page.locator('[data-scroll-test-tail]').scrollIntoViewIfNeeded();
        await expect.poll(() => mobile
            ? page.evaluate(() => window.scrollY)
            : workspace.evaluate(element => element.scrollTop)).toBeGreaterThan(0);

        const after = await chrome.boundingBox();
        expect(initial).not.toBeNull();
        expect(after).not.toBeNull();
        expect(Math.abs(after.y - initial.y), `${route}: primary navigation stays in place`).toBeLessThanOrEqual(2);
        expect(Math.abs(after.y)).toBeLessThanOrEqual(2);
        if (!mobile) {
            expect(await page.evaluate(() => window.scrollY)).toBe(0);
            expect(Math.abs(after.y + after.height - page.viewportSize().height)).toBeLessThanOrEqual(2);
        } else {
            expect(await workspace.evaluate(element => element.scrollTop)).toBe(0);
        }

        if (initialArea) {
            const bar = await area.boundingBox();
            expect(bar).not.toBeNull();
            expect(Math.abs(bar.y - initialArea.y), `${route}: area navigation stays in place`).toBeLessThanOrEqual(2);
            expect(bar.y).toBeGreaterThanOrEqual(mobile ? after.y + after.height - 2 : 0);
            expect(bar.y + bar.height).toBeLessThanOrEqual(page.viewportSize().height);
        }
    }
});

test('area navigation reserves its initial height and the floating actions never overlap', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    const mobile = testInfo.project.name.includes('mobile');
    const widths = mobile ? [320, 390] : [768, 1024, 1440, 1845];

    for (const width of widths) {
        await page.setViewportSize({ width, height: mobile ? 844 : width === 1845 ? 893 : 1000 });

        for (const route of ['/garage', '/sessions', '/telemetry', '/expenses']) {
            await page.goto(route);
            const shell = page.locator('[data-pm-area-nav-shell]');
            await expect(shell).toBeVisible();

            const placement = await shell.evaluate(element => {
                const shellRect = element.getBoundingClientRect();
                const navRect = element.querySelector('[data-pm-area-nav]').getBoundingClientRect();
                const following = Array.from(element.parentElement.children)
                    .slice(Array.from(element.parentElement.children).indexOf(element) + 1)
                    .filter(child => {
                        const style = getComputedStyle(child);
                        return !['fixed', 'absolute'].includes(style.position)
                            && style.display !== 'none'
                            && child.getBoundingClientRect().height > 0;
                    });
                return {
                    navBottom: navRect.bottom,
                    shellBottom: shellRect.bottom,
                    firstContentTop: Math.min(...following.map(child => child.getBoundingClientRect().top)),
                    count: following.length,
                };
            });
            expect(placement.count).toBeGreaterThan(0);
            expect(placement.shellBottom - placement.navBottom).toBeGreaterThanOrEqual(10);
            expect(placement.firstContentTop, `${route} at ${width}px`).toBeGreaterThanOrEqual(placement.shellBottom - 1);
        }

        const help = page.locator('[data-pm-guide-toggle]');
        const quick = page.locator('[data-pm-quick-capture] > summary');
        await expect(help).toBeVisible();
        const helpBox = await help.boundingBox();
        if (width <= 672) {
            await expect(quick).toBeHidden();
            const bottomBar = await page.locator('[data-pm-mobile-bottom-nav]').boundingBox();
            expect(helpBox.y + helpBox.height).toBeLessThan(bottomBar.y);
        } else {
            await expect(quick).toBeVisible();
            const quickBox = await quick.boundingBox();
            expect(helpBox.x + helpBox.width + 4).toBeLessThanOrEqual(quickBox.x);
            await quick.click();
            await expect(page.locator('[data-pm-quick-capture]')).toHaveAttribute('open', '');
            await help.click();
            await expect(page.locator('[data-pm-quick-capture]')).not.toHaveAttribute('open', '');
            await expect(page.locator('[data-pm-guide-panel]')).toBeVisible();
            await quick.click();
            await expect(page.locator('[data-pm-guide-panel]')).toBeHidden();
        }
    }
});

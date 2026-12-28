import { expect, test } from '@playwright/test';

test('Studio catalogue previews real tokens, components and unified workspace navigation', async ({ page }, testInfo) => {
    const mobile = testInfo.project.name.includes('mobile');
    await page.setViewportSize({ width: mobile ? 320 : 1440, height: 900 });
    await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    await page.goto('/studio/design-system');
    const catalogue = page.locator('[data-pm-design-system]');
    await expect(catalogue).toBeVisible();
    const token = name => catalogue.locator(`[data-pm-ds-token="--pm-${name}"] [data-pm-ds-value]`);
    await expect(token('brand')).toHaveText(/#e10600/i);
    await expect(token('page')).toHaveText('#0b0d10');
    await expect(token('control-height')).toHaveText('2.75rem');
    await expect(catalogue.locator('[data-pitmetric-component="metric-card"]')).toHaveCount(4);
    await expect(catalogue.locator('[data-pm-ds-value]').filter({ hasText: /^—$/ })).toHaveCount(0);

    await page.evaluate(() => { window.Flux.appearance = 'light'; });
    await expect(token('page')).toHaveText('#f5f6f8');
    const contrast = catalogue.locator('[data-pm-sunlight-toggle]');
    await contrast.click();
    await expect(token('page')).toHaveText(/^#(?:fff|ffffff)$/i);
    await expect(catalogue.locator('[data-pm-ds-token="--pm-page"] [data-pm-ds-swatch]')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await contrast.click();
    await expect(token('page')).toHaveText('#f5f6f8');

    const trigger = catalogue.locator('[aria-controls="ds-preview-dialog"]');
    await trigger.click();
    const dialog = page.locator('#ds-preview-dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-pm-dialog-close]')).toBeVisible();
    await dialog.locator('[data-pm-dialog-close]').click();
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();

    await page.goto('/sessions');
    const group = '[data-pm-nav-section="track"]';
    const sidebar = page.locator('.pm-mobile-sidebar').locator(group);
    await expect(sidebar).toHaveAttribute('open', '');
    await expect(sidebar.locator('[data-pm-nav-route="sessions.index"]')).toHaveAttribute('aria-current', 'page');
    const area = page.locator('[data-pm-area-nav]');
    const routes = locator => locator.locator('[data-pm-nav-route]').evaluateAll(elements => elements.map(element => element.dataset.pmNavRoute));
    const sidebarRoutes = await routes(sidebar);
    expect(await routes(area)).toEqual(sidebarRoutes.filter(route => !['pit-mode.index', 'follow-ups.index'].includes(route)));
    if (mobile) {
        await page.locator('[data-pm-mobile-more-trigger]').click();
        const more = page.locator('[data-pm-mobile-more]').locator(group);
        await expect(more).toBeVisible();
        expect(await routes(more)).toEqual(sidebarRoutes);
        await expect(more.locator('[data-pm-nav-route="sessions.index"]')).toHaveAttribute('aria-current', 'page');
    }
    expect(pageErrors).toEqual([]);
});

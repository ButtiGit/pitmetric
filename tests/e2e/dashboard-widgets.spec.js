import { expect, test } from '@playwright/test';

test('dashboard islands load on visibility and refresh independently without affecting mobile navigation', async ({ page }, testInfo) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    const mobile = testInfo.project.name.includes('mobile');
    if (!mobile) {
        await page.setViewportSize({ width: 1440, height: 640 });
    }

    const initial = await page.goto('/dashboard');
    expect(await initial.text()).toContain('data-pm-dashboard-loading');
    const spend = page.locator('[data-pm-dashboard-widget="monthly-expense"]');
    const session = page.locator('[data-pm-dashboard-widget="recent-session"]');
    const activity = page.locator('[data-pm-dashboard-widget="recent-activity"]');

    if (mobile) {
        await expect(page.locator('[data-pm-mobile-cockpit]')).toBeVisible();
        await expect(spend).toBeHidden();
        await expect(session).toBeHidden();
        await expect(spend).toHaveAttribute('aria-busy', 'true');
        await expect(session).toHaveAttribute('aria-busy', 'true');
    } else {
        await expect(page.locator('[data-pm-dashboard-next]')).toBeVisible();
        await spend.scrollIntoViewIfNeeded();
        await expect(spend.locator('[data-pm-dashboard-amount]')).toBeVisible();
        await expect(spend).toHaveAttribute('data-pm-dashboard-loaded', '');
        await session.scrollIntoViewIfNeeded();
        await expect(session).toHaveAttribute('data-pm-dashboard-loaded', '');
        await expect(session.locator('[data-pm-dashboard-error]')).toHaveCount(0);

        const refreshed = page.waitForResponse(response => {
            const request = response.request();
            if (request.method() !== 'POST' || !response.url().includes('/livewire')) return false;
            const data = request.postDataJSON();
            return data?.components?.some(component => component.calls?.some(call =>
                call.method === '$refresh' && call.metadata?.island?.name === 'monthly-expense'
            ));
        });

        await spend.locator('[data-pm-dashboard-refresh="monthly-expense"]').click();
        const response = await refreshed;
        expect(response.ok()).toBe(true);
        const body = await response.json();
        const effects = body.components[0].effects;
        expect(effects.islandFragments).toHaveLength(1);
        expect(effects.islandFragments[0]).toContain('data-pm-dashboard-widget="monthly-expense"');
        expect(effects.islandFragments[0]).not.toContain('data-pm-dashboard-widget="recent-session"');
        await expect(spend.locator('[data-pm-dashboard-amount]')).toBeVisible();
        await expect(session).toHaveAttribute('data-pm-dashboard-loaded', '');
    }

    await activity.scrollIntoViewIfNeeded();
    await expect(activity).toBeVisible();
    await expect(activity).toHaveAttribute('data-pm-dashboard-loaded', '');
    await expect(activity.locator('[data-pm-dashboard-error]')).toHaveCount(0);
    await activity.locator('[data-pm-dashboard-refresh="recent-activity"]').click();
    await expect(activity.locator('[data-pm-dashboard-refresh="recent-activity"]')).toBeEnabled();

    expect(errors).toEqual([]);
});

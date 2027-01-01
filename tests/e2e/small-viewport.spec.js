import { expect, test } from '@playwright/test';

async function setLocale(page, locale) {
    const token = await page.locator('input[name="_token"]').first().inputValue();
    const response = await page.request.post('/locale', {
        form: { _token: token, locale, redirect: '/dashboard' },
    });
    expect(response.ok()).toBeTruthy();
}

async function expectWithinViewport(locator, { text = false } = {}) {
    await expect.poll(async () => locator.evaluateAll((elements, checkText) => {
        return elements.flatMap(element => {
            const rect = element.getBoundingClientRect();
            const style = getComputedStyle(element);
            if (!rect.width || !rect.height || style.visibility === 'hidden') {
                return [];
            }
            const problems = [];
            if (rect.left < -1 || rect.right > innerWidth + 1) {
                problems.push(`Outside viewport: ${element.tagName} ${element.textContent.trim().slice(0, 60)}`);
            }
            if (checkText) {
                const range = document.createRange();
                range.selectNodeContents(element);
                for (const fragment of range.getClientRects()) {
                    if (fragment.width && (fragment.left < rect.left - 1 || fragment.right > rect.right + 1)) {
                        problems.push(`Clipped label: ${element.textContent.trim().slice(0, 60)}`);
                        break;
                    }
                }
            }
            return problems;
        });
    }, text)).toEqual([]);
}

async function expectNoDocumentOverflow(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
}

test('320px mobile workspace reflows real controls, dialogs and fixed actions in Italian and English', async ({ page }, testInfo) => {
    test.skip(!testInfo.project.name.includes('mobile'), 'Narrow touch layout regression only.');
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 320, height: 568 });
    await page.emulateMedia({ reducedMotion: 'reduce' });

    await page.goto('/login');
    for (const locale of ['it', 'en']) {
        await setLocale(page, locale);
        await page.goto('/login');
        const password = page.locator('input[name="password"]');
        const recovery = page.locator('a[href$="/forgot-password"]');
        await expect(password).toBeVisible();
        await expect(recovery).toBeVisible();
        await expectWithinViewport(page.locator('input[name="email"], input[name="password"], a[href$="/forgot-password"]'));
        const passwordBox = await password.boundingBox();
        const recoveryBox = await recovery.boundingBox();
        expect(recoveryBox.y).toBeGreaterThanOrEqual(passwordBox.y + passwordBox.height - 1);
        await expectNoDocumentOverflow(page);
    }
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    for (const locale of ['it', 'en']) {
        await setLocale(page, locale);
        await page.goto('/dashboard');
        const roleGuide = page.locator('[data-pm-role-guide="owner"]');
        await expect(roleGuide).toBeVisible();
        if (!await roleGuide.evaluate(element => element.open)) {
            await roleGuide.locator('summary').click();
        }
        await expect(roleGuide.locator('[data-pm-role-step="configure_team"]')).toBeVisible();
        await expectWithinViewport(roleGuide.locator('[data-pm-role-step]'), { text: true });
        await expectNoDocumentOverflow(page);

        const nav = page.locator('[data-pm-mobile-bottom-nav]');
        await expect(nav).toBeVisible();
        await expectWithinViewport(nav.locator('a, button'), { text: true });

        await page.locator('[data-pm-mobile-more-trigger]').click();
        const more = page.locator('[data-pm-mobile-more]');
        await expect(more).toBeVisible();
        await expectWithinViewport(more.locator('.pm-mobile-more-grid a'), { text: true });
        await more.locator('[data-pm-mobile-more-close]').click();
        await expect(more).toBeHidden();

        await page.locator('[data-pm-dashboard-customize]').click();
        const customize = page.locator('[data-pm-dashboard-settings]');
        await expect(customize).toBeVisible();
        await expectWithinViewport(customize.locator('[data-pm-dashboard-preset]'), { text: true });
        await customize.locator('[data-pm-dashboard-settings-close]').first().click();

        for (const path of ['/garage', '/components', '/setups', '/sessions', '/maintenance', '/telemetry', '/expenses', '/pit', '/settings/profile', '/settings/appearance']) {
            await page.goto(path);
            await expect(page.locator('[data-pm-workspace]')).toBeVisible();
            await expectNoDocumentOverflow(page);
            await expectWithinViewport(page.locator('[data-pm-workspace] > div:not(.fixed):not([hidden]), [data-pm-area-nav]'));
        }

        await page.goto('/settings/profile');
        await expectWithinViewport(page.locator('form[wire\\:submit="updateProfileInformation"] input, [data-test="update-profile-button"]'));
        await page.goto('/sessions');
        const dock = page.locator('[data-pm-mobile-action-dock]');
        const help = page.locator('[data-pm-guide-toggle]');
        await expect(dock).toBeVisible();
        await expect(help).toBeVisible();
        await expectWithinViewport(dock.locator('.pm-mobile-action-item'), { text: true });
        await expect.poll(async () => {
            const dockBox = await dock.boundingBox();
            const helpBox = await help.boundingBox();
            const navBox = await nav.boundingBox();
            return Math.min(dockBox.y - helpBox.y - helpBox.height, navBox.y - dockBox.y - dockBox.height);
        }).toBeGreaterThanOrEqual(3);
        await help.click();
        const guide = page.locator('[data-pm-guide-panel]');
        await expect(guide).toBeVisible();
        const guideBox = await guide.boundingBox();
        expect(guideBox.y).toBeGreaterThanOrEqual(0);
        const documentation = guide.locator('[data-pm-context-documentation]');
        await documentation.locator('summary').click();
        const editorHelp = documentation.locator('[data-pm-context-write-help]');
        await expect(editorHelp).toBeVisible();
        await editorHelp.scrollIntoViewIfNeeded();
        await expectWithinViewport(guide.locator('summary, li, [data-pm-context-write-help]'), { text: true });
        expect(await guide.evaluate(element => element.getBoundingClientRect().top >= -1
            && element.getBoundingClientRect().bottom <= innerHeight + 1
            && element.scrollWidth <= element.clientWidth + 1)).toBeTruthy();
        await help.click();

        await page.locator('[data-pm-mobile-primary-action]').click();
        const dialog = page.locator('#record-session');
        await expect(dialog).toBeVisible();
        await expectWithinViewport(dialog.locator('input, select, textarea, button'));
        expect(await dialog.locator('[data-pm-dialog-scroll]').evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBeTruthy();
        await dialog.locator('[data-pm-dialog-close]').click();
        await expect(dialog).toBeHidden();
    }
});

import { expect, test } from '@playwright/test';

test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
        window.pitmetricCspViolations = [];
        document.addEventListener('securitypolicyviolation', event => {
            if (event.disposition === 'enforce') {
                window.pitmetricCspViolations.push({
                    directive: event.effectiveDirective,
                    blocked: event.blockedURI,
                });
            }
        });
    });
});

test('public policy allows the real site but denies injected inline and remote scripts', async ({ page }) => {
    const response = await page.goto('/en/about');
    expect(response.headers()['content-security-policy']).toContain("script-src 'self';");
    await expect(page.getByRole('link', { name: 'Follow me on LinkedIn' })).toBeVisible();
    await expect(page.locator('body')).toHaveClass(/pm-motion-ready/);
    expect(await page.evaluate(() => window.pitmetricCspViolations)).toEqual([]);

    await page.route('https://csp-probe.invalid/**', route => route.fulfill({
        contentType: 'application/javascript',
        body: 'window.pitmetricRemoteScriptRan = true;',
    }));

    await page.evaluate(() => {
        const inlineScript = document.createElement('script');
        inlineScript.textContent = 'window.pitmetricInlineScriptRan = true;';
        document.head.append(inlineScript);

        const remoteScript = document.createElement('script');
        remoteScript.src = 'https://csp-probe.invalid/probe.js';
        document.head.append(remoteScript);
    });

    await expect.poll(() => page.evaluate(() => window.pitmetricCspViolations)).toEqual(expect.arrayContaining([
        expect.objectContaining({ directive: 'script-src-elem', blocked: 'inline' }),
        expect.objectContaining({ directive: 'script-src-elem', blocked: expect.stringContaining('https://csp-probe.invalid') }),
    ]));
    expect(await page.evaluate(() => Boolean(window.pitmetricInlineScriptRan || window.pitmetricRemoteScriptRan))).toBe(false);
});

test('login and a real Livewire profile submission work under enforced CSP', async ({ page }) => {
    const login = await page.goto('/login');
    expect(login.headers()['content-security-policy']).toContain("script-src 'self' 'unsafe-inline' 'unsafe-eval';");
    await page.locator('input[name="email"]').fill('e2e@pitmetric.test');
    await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
    await page.locator('form').filter({ has: page.locator('input[name="email"]') }).locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/dashboard(?:\?|$)/);

    const profile = await page.goto('/settings/profile');
    expect(profile.headers()['content-security-policy']).toContain("object-src 'none'");
    const update = page.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('/livewire') && response.ok());
    await page.locator('[data-test="update-profile-button"]').click();
    await update;
    expect(await page.evaluate(() => window.pitmetricCspViolations)).toEqual([]);

    await page.goto('/settings/security');
    if (page.url().includes('confirm-password')) {
        await page.locator('input[name="password"]').fill('PitMetric-E2E-2026!');
        await page.locator('[data-test="confirm-password-button"]').click();
    }
    await expect(page).toHaveURL(/\/settings\/security(?:\?|$)/);
    await expect(page.getByRole('heading', { name: /Login history|Cronologia accessi/i })).toBeVisible();
    await expect(page.getByText('Chrome', { exact: false }).last()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect(await page.evaluate(() => window.pitmetricCspViolations)).toEqual([]);

    await page.goto('/team');
    await expect(page.getByRole('heading', { name: /Team security|Sicurezza del team/i })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});

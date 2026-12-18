import { expect, test } from '@playwright/test';

test('public about page provides the LinkedIn link and preserves the animation', async ({ page, context }, testInfo) => {
    await context.addCookies([
        { name: 'pitmetric_locale', value: 'en', url: 'http://127.0.0.1:8000' },
        { name: 'pitmetric_cookie_consent', value: 'necessary', url: 'http://127.0.0.1:8000' },
    ]);
    await page.addInitScript(() => sessionStorage.setItem('pitmetric_partner_notice_hidden', '1'));
    await page.goto('/en/about');

    const followLink = page.getByRole('link', { name: 'Follow me on LinkedIn' });
    const label = followLink.locator('span');
    const icon = followLink.locator('svg');

    await expect(followLink).toBeVisible();
    await expect(label).toHaveText('Follow me');
    await expect(followLink).toHaveAttribute('href', 'https://it.linkedin.com/in/simone-buttice-b8a73523a');
    await expect(followLink).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(label).toHaveCSS('color', 'rgb(0, 119, 181)');
    await expect(icon).toHaveCSS('opacity', '0');

    if (!testInfo.project.name.includes('mobile')) {
        const originalLabelLeft = await label.evaluate(element => parseFloat(getComputedStyle(element).left));
        await followLink.hover();
        await expect(followLink).toHaveCSS('background-color', 'rgb(0, 119, 181)');
        await expect(label).toHaveCSS('color', 'rgb(255, 255, 255)');
        await expect(icon).toHaveCSS('opacity', '1');
        const animatedLabelLeft = await label.evaluate(element => parseFloat(getComputedStyle(element).left));
        expect(animatedLabelLeft).toBeLessThan(originalLabelLeft);
        await page.mouse.move(0, 0);
        await expect(icon).toHaveCSS('opacity', '0');

        await followLink.focus();
        await page.keyboard.press('Shift+Tab');
        await page.keyboard.press('Tab');
        await expect(followLink).toBeFocused();
        await expect(icon).toHaveCSS('opacity', '1');
    }

    const hasHorizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    expect(hasHorizontalOverflow).toBe(false);

    await page.goto('/it/about');
    await expect(page.getByRole('link', { name: 'Seguimi su LinkedIn' })).toBeVisible();
});

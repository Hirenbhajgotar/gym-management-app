import { expect, test } from '@playwright/test';
import { login } from './support/auth';
import { contrastRatio, luminance, parseRgb } from './support/contrast';

const baseUrl = process.env.PW_BASE_URL;
const email = process.env.PW_ADMIN_EMAIL;
const password = process.env.PW_ADMIN_PASSWORD;
const tenant = process.env.PW_TENANT_SLUG;

test.describe('Broadcast page dark mode', () => {
    test.skip(
        !baseUrl || !email || !password || !tenant,
        'Set PW_BASE_URL, PW_ADMIN_EMAIL, PW_ADMIN_PASSWORD and PW_TENANT_SLUG to run this test.',
    );

    test.use({ colorScheme: 'dark' });

    test('template preview text stays readable on the dark WhatsApp surface', async ({ page }) => {
        test.setTimeout(90000);
        await login(page);

        await page.waitForLoadState('load');
        await page.waitForTimeout(500);
        await page.goto(`${baseUrl}/admin/${tenant}/broadcast`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('.wa-preview-empty')).toBeVisible();

        const colors = await page.evaluate(() => {
            const surface = document.querySelector('.wa-preview-surface');
            const card = document.querySelector('.wa-preview-empty');
            const text = card?.querySelector('p');

            if (!surface || !card || !text) {
                return null;
            }

            return {
                surface: getComputedStyle(surface).backgroundColor,
                card: getComputedStyle(card).backgroundColor,
                text: getComputedStyle(text).color,
            };
        });

        expect(colors, 'the preview must render the scoped WhatsApp surface, card and text').not.toBeNull();

        const surface = parseRgb(colors!.surface);
        expect(luminance(surface), 'the WhatsApp surface must use the dark palette').toBeLessThan(0.05);

        const ratio = contrastRatio(parseRgb(colors!.text), parseRgb(colors!.card));
        expect(ratio, 'preview text must meet WCAG AA contrast on its card').toBeGreaterThanOrEqual(4.5);
    });
});

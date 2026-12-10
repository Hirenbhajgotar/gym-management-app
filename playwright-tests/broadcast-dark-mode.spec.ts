import { expect, test } from '@playwright/test';

const baseUrl = process.env.PW_BASE_URL;
const email = process.env.PW_ADMIN_EMAIL;
const password = process.env.PW_ADMIN_PASSWORD;
const tenant = process.env.PW_TENANT_SLUG;

function parseRgb(value: string): [number, number, number] {
    const match = value.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
    if (!match) {
        throw new Error(`Unexpected CSS color: ${value}`);
    }

    return [Number(match[1]), Number(match[2]), Number(match[3])];
}

function luminance(color: [number, number, number]): number {
    const [r, g, b] = color.map((channel) => {
        const value = channel / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    }) as [number, number, number];

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrastRatio(a: [number, number, number], b: [number, number, number]): number {
    const first = luminance(a);
    const second = luminance(b);

    return (Math.max(first, second) + 0.05) / (Math.min(first, second) + 0.05);
}

test.describe('Broadcast page dark mode', () => {
    test.skip(
        !baseUrl || !email || !password || !tenant,
        'Set PW_BASE_URL, PW_ADMIN_EMAIL, PW_ADMIN_PASSWORD and PW_TENANT_SLUG to run this test.',
    );

    test.use({ colorScheme: 'dark' });

    test('template preview text stays readable on the dark WhatsApp surface', async ({ page }) => {
        test.setTimeout(90000);
        await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'domcontentloaded' });
        await page.getByRole('textbox', { name: 'Email address' }).fill(email!);
        await page.getByRole('textbox', { name: 'Password' }).fill(password!);
        await Promise.all([
            page.waitForURL((url) => !url.pathname.endsWith('/admin/login')),
            page.getByRole('button', { name: /sign in|log in/i }).click(),
        ]);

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

import { expect, test } from '@playwright/test';

const baseUrl = process.env.PW_BASE_URL;
const email = process.env.PW_ADMIN_EMAIL;
const password = process.env.PW_ADMIN_PASSWORD;
const tenant = process.env.PW_TENANT_SLUG;

test.describe('Broadcast right rail', () => {
    test.skip(
        !baseUrl || !email || !password || !tenant,
        'Set PW_BASE_URL, PW_ADMIN_EMAIL, PW_ADMIN_PASSWORD and PW_TENANT_SLUG to run this test.',
    );

    test.use({ viewport: { width: 1440, height: 900 } });

    test('stays sticky without an inner scrollbar after a template is selected', async ({ page }) => {
        test.setTimeout(90000);

        await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'domcontentloaded' });
        await page.getByRole('textbox', { name: 'Email address' }).fill(email!);
        await page.getByRole('textbox', { name: 'Password' }).fill(password!);
        await Promise.all([
            page.waitForURL((url) => !url.pathname.endsWith('/admin/login')),
            page.getByRole('button', { name: /sign in|log in/i }).click(),
        ]);

        await page.goto(`${baseUrl}/admin/${tenant}/broadcast`, { waitUntil: 'domcontentloaded' });

        const rail = page.locator('.wa-broadcast-rail');
        await expect(rail).toBeVisible();

        const before = await rail.evaluate((el) => ({
            position: getComputedStyle(el).position,
            overflowY: getComputedStyle(el).overflowY,
        }));
        expect(before.position, 'the rail must stick before selection').toBe('sticky');
        expect(before.overflowY, 'the rail must never be its own scroll container').toBe('visible');

        await page.locator('.tpl-card').first().click();
        await expect(page.locator('.wa-preview-template-name')).toBeVisible();

        const after = await rail.evaluate((el) => ({
            position: getComputedStyle(el).position,
            overflowY: getComputedStyle(el).overflowY,
        }));
        expect(after.position, 'the rail must stay sticky after selection grows it').toBe('sticky');
        expect(after.overflowY, 'selection must not add a scrollbar').toBe('visible');

        await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight / 2));

        const pinned = await rail.evaluate((el) => {
            const rect = el.getBoundingClientRect();

            return {
                top: rect.top,
                bottom: rect.bottom,
                viewportHeight: window.innerHeight,
                scrollY: window.scrollY,
            };
        });

        expect(pinned.scrollY, 'the page must actually be scrolled').toBeGreaterThan(0);
        expect(pinned.top, 'the rail must be pinned at or above its 5rem offset').toBeLessThanOrEqual(81);
        expect(pinned.bottom, 'the send control must stay inside the viewport').toBeLessThanOrEqual(pinned.viewportHeight);
    });
});

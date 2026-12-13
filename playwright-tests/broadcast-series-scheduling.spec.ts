import { expect, test } from '@playwright/test';
import { login } from './support/auth';
import { contrastRatio, parseRgb } from './support/contrast';

const baseUrl = process.env.PW_BASE_URL;
const email = process.env.PW_ADMIN_EMAIL;
const password = process.env.PW_ADMIN_PASSWORD;
const tenant = process.env.PW_TENANT_SLUG;

const skipMessage = 'Set PW_BASE_URL, PW_ADMIN_EMAIL, PW_ADMIN_PASSWORD and PW_TENANT_SLUG to run this test.';

async function openComposer(page: import('@playwright/test').Page): Promise<void> {
    test.setTimeout(90000);

    await login(page);
    await page.goto(`${baseUrl}/admin/${tenant}/broadcast`, { waitUntil: 'domcontentloaded' });
}

async function enableRecurringSeries(page: import('@playwright/test').Page): Promise<void> {
    await page.getByText('Schedule for Later', { exact: true }).first().click();
    await page.getByText('Repeat as a series', { exact: true }).first().click();
    await expect(page.locator('.wa-series-schedule')).toBeVisible();
}

test.describe('Broadcast series scheduling', () => {
    test.skip(!baseUrl || !email || !password || !tenant, skipMessage);

    test.use({ viewport: { width: 1440, height: 900 } });

    test('the schedule strip reflects live send times and uses the panel primary token', async ({ page }) => {
        await openComposer(page);
        await enableRecurringSeries(page);

        const summary = page.locator('.wa-series-schedule-value');
        await expect(summary).toContainText('Daily at 9:00 AM');

        await page.getByRole('button', { name: 'Add another time' }).click();
        await expect(summary).toContainText(' and ');

        const tokens = await page.evaluate(() => {
            const root = getComputedStyle(document.documentElement);
            const mark = document.querySelector('.wa-series-schedule-mark');

            return {
                primary100: root.getPropertyValue('--primary-100').trim(),
                primary700: root.getPropertyValue('--primary-700').trim(),
                markColor: mark ? getComputedStyle(mark).color : null,
                markBackground: mark ? getComputedStyle(mark).backgroundColor : null,
            };
        });

        expect(tokens.primary100, 'Filament must expose the primary palette').not.toBe('');
        expect(tokens.primary700, 'Filament must expose the primary palette').not.toBe('');

        const [red, green, blue] = tokens.primary700.split(',').map(Number);
        expect(tokens.markColor, 'the schedule mark must use the panel primary colour').toBe(`rgb(${red}, ${green}, ${blue})`);
        expect(tokens.markBackground).not.toBeNull();
    });
});

test.describe('Broadcast series scheduling dark mode', () => {
    test.skip(!baseUrl || !email || !password || !tenant, skipMessage);

    test.use({ colorScheme: 'dark', viewport: { width: 1440, height: 900 } });

    test('the schedule strip stays readable on the dark panel', async ({ page }) => {
        await openComposer(page);
        await enableRecurringSeries(page);

        const colours = await page.evaluate(() => {
            const strip = document.querySelector('.wa-series-schedule');
            const label = document.querySelector('.wa-series-schedule-label');
            const value = document.querySelector('.wa-series-schedule-value');

            if (!strip || !label || !value) {
                return null;
            }

            return {
                strip: getComputedStyle(strip).backgroundColor,
                label: getComputedStyle(label).color,
                value: getComputedStyle(value).color,
            };
        });

        expect(colours, 'the schedule strip must render in dark mode').not.toBeNull();
        expect(contrastRatio(parseRgb(colours!.label), parseRgb(colours!.strip))).toBeGreaterThanOrEqual(4.5);
        expect(contrastRatio(parseRgb(colours!.value), parseRgb(colours!.strip))).toBeGreaterThanOrEqual(4.5);
    });
});

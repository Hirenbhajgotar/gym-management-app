import { expect, test } from '@playwright/test';

const baseUrl = process.env.PW_BASE_URL;
const email = process.env.PW_ADMIN_EMAIL;
const password = process.env.PW_ADMIN_PASSWORD;
const tenant = process.env.PW_TENANT_SLUG;

const skipMessage = 'Set PW_BASE_URL, PW_ADMIN_EMAIL, PW_ADMIN_PASSWORD and PW_TENANT_SLUG to run this test.';

async function openComposer(page: import('@playwright/test').Page): Promise<void> {
    test.setTimeout(90000);

    await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('textbox', { name: 'Email address' }).fill(email!);
    await page.getByRole('textbox', { name: 'Password' }).fill(password!);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.endsWith('/admin/login')),
        page.getByRole('button', { name: /sign in|log in/i }).click(),
    ]);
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

function parseRgb(value: string): [number, number, number] {
    const match = value.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
    if (!match) {
        throw new Error(`Unexpected CSS colour: ${value}`);
    }

    return [Number(match[1]), Number(match[2]), Number(match[3])];
}

function luminance(colour: [number, number, number]): number {
    const [red, green, blue] = colour.map((channel) => {
        const value = channel / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    }) as [number, number, number];

    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

function contrastRatio(first: [number, number, number], second: [number, number, number]): number {
    const a = luminance(first);
    const b = luminance(second);

    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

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

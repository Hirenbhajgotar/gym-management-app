import type { Page } from '@playwright/test';

export async function login(page: Page): Promise<void> {
    const baseUrl = process.env.PW_BASE_URL;
    const email = process.env.PW_ADMIN_EMAIL;
    const password = process.env.PW_ADMIN_PASSWORD;

    if (!baseUrl || !email || !password) {
        throw new Error('PW_BASE_URL, PW_ADMIN_EMAIL and PW_ADMIN_PASSWORD must be set.');
    }

    await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('textbox', { name: 'Email address' }).fill(email);
    await page.getByRole('textbox', { name: 'Password' }).fill(password);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.endsWith('/admin/login')),
        page.getByRole('button', { name: /sign in|log in/i }).click(),
    ]);
}

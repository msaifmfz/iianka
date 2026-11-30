import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

const password = 'password';

async function login(
    page: Page,
    loginId: string,
    destination = /\/schedule-overview(?:\?.*)?$/,
) {
    await page.goto('/login');
    await page.getByLabel('ログインID').fill(loginId);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'ログイン', exact: true }).click();
    await expect(page).toHaveURL(destination);
}

test('admin can deactivate a signed-in employee and restore access', async ({
    page,
    browser,
    baseURL,
}) => {
    const loginId = 'e2e-offboarding';
    const employeeName = 'Offboarding Employee';

    await login(page, 'e2e-admin');
    await page.goto('/admin/users/create');
    await page.locator('input[autocomplete="name"]').fill(employeeName);
    await page.getByPlaceholder('例）0001').fill(loginId);
    const passwordFields = page.locator('input[type="password"]');
    await passwordFields.first().fill(password);
    await passwordFields.last().fill(password);
    await page.getByRole('button', { name: 'ユーザーを追加' }).click();
    await expect(page).toHaveURL(/\/admin\/users$/);

    await page.goto(`/admin/users?search=${loginId}`);
    const employee = page.getByRole('row').filter({ hasText: employeeName });

    const employeeContext = await browser.newContext({ baseURL });

    try {
        const employeePage = await employeeContext.newPage();
        await login(employeePage, loginId);

        await employee
            .getByRole('button', { name: '無効化', exact: true })
            .click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: '無効化', exact: true })
            .click();
        await expect(employee.getByText('無効', { exact: true })).toBeVisible();

        await employeePage.goto('/settings/profile');
        await expect(employeePage).toHaveURL(/\/login$/);

        await employee
            .getByRole('button', { name: '再有効化', exact: true })
            .click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: '再有効化', exact: true })
            .click();
        await expect(employee.getByText('無効', { exact: true })).toHaveCount(
            0,
        );

        await login(employeePage, loginId, /\/settings\/profile$/);
    } finally {
        await employeeContext.close();
    }
});

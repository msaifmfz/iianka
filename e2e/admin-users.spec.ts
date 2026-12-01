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

test('deactivation revokes access and preserves the existing reception assignment', async ({
    page,
    browser,
    baseURL,
}) => {
    const loginId = 'e2e-offboarding';
    const employeeName = 'Offboarding Employee';
    const companyName = 'E2E Offboarding Reception';

    await login(page, 'e2e-admin');
    await page.goto('/admin/users/create');
    await page.locator('input[autocomplete="name"]').fill(employeeName);
    await page.getByPlaceholder('例）0001').fill(loginId);
    const passwordFields = page.locator('input[type="password"]');
    await passwordFields.first().fill(password);
    await passwordFields.last().fill(password);
    await page.getByRole('button', { name: 'ユーザーを追加' }).click();
    await expect(page).toHaveURL(/\/admin\/users$/);

    await page.goto('/reception/cases/create');
    await page.getByLabel('会社名').fill(companyName);
    await page.getByLabel('現場名').fill('E2E Offboarding 現場');
    await page.getByLabel('案件書類').selectOption({ label: '見積依頼' });
    await page.getByLabel('受付内容').fill('E2E offboarding assignment');
    await page.getByLabel('期限').fill('2026-12-10');
    await page.getByRole('button', { name: '受付完了' }).click();
    await expect(page.getByText('受付を完了しました。')).toBeVisible();

    await page.goto('/reception/cases');
    const caseItem = page
        .locator('[data-reception-case-item="true"]')
        .filter({ hasText: companyName });
    await caseItem.getByLabel('担当者').selectOption({ label: employeeName });
    await caseItem.getByRole('button', { name: '担当者を設定する' }).click();
    await expect(page.getByText('担当者を設定しました。')).toBeVisible();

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

        await page.goto('/reception/cases');
        const currentAssignee = caseItem
            .getByLabel('担当者')
            .locator('option:checked');
        await expect(currentAssignee).toHaveText(`${employeeName}（無効）`);
        await expect(currentAssignee).toHaveJSProperty('disabled', true);
        await expect(
            caseItem.getByRole('button', { name: '担当者を設定する' }),
        ).toBeDisabled();

        await caseItem.getByRole('link', { name: '開く' }).click();
        await expect(
            page.getByRole('button', { name: '担当者を保存' }),
        ).toBeDisabled();
        const detailAssignee = page.locator('select').filter({
            hasText: `${employeeName}（無効）`,
        });
        await expect(detailAssignee.locator('option:checked')).toHaveJSProperty(
            'disabled',
            true,
        );
        await detailAssignee.selectOption({ label: 'E2E Timeline Worker' });
        await page.getByRole('button', { name: '担当者を保存' }).click();
        await expect(page.getByText('担当者を設定しました。')).toBeVisible();
        await expect(detailAssignee).toHaveCount(0);

        await page.goto(`/admin/users?search=${loginId}`);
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

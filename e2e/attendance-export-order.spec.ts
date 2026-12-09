import { expect, test } from '@playwright/test';

test('reorders excel columns with buttons and drag, then saves and resets the shared order', async ({
    page,
}) => {
    await page.goto('/login');
    await page.getByLabel('ログインID').fill('e2e-editor');
    await page.locator('input[name="password"]').fill('password');
    await page.getByRole('button', { name: 'ログイン' }).click();
    await expect(page).toHaveURL(/\/schedule-overview(?:\?.*)?$/);

    await page.goto('/attendance-records?month=2026-04-01');
    const openOrder = page.getByRole('button', {
        name: '出力順を変更',
        exact: true,
    });
    const dialog = page.getByRole('dialog', { name: 'Excelの出力順' });
    const handles = dialog.getByRole('button', { name: /の表示順を変更$/ });
    const editorOrderLabel = 'E2E Editor Userの表示順を変更';
    const loginOrderLabel = 'E2E Login Userの表示順を変更';

    await openOrder.click();
    await expect(handles.first()).toHaveAttribute(
        'aria-label',
        editorOrderLabel,
    );
    await dialog
        .getByRole('button', { name: 'E2E Login Userを上へ移動' })
        .click();
    await expect(handles.first()).toHaveAttribute(
        'aria-label',
        loginOrderLabel,
    );

    const source = await dialog
        .getByRole('button', { name: editorOrderLabel })
        .boundingBox();
    const destination = await handles.first().boundingBox();

    if (!source || !destination) {
        throw new Error('Could not find the drag handles.');
    }

    await page.mouse.move(
        source.x + source.width / 2,
        source.y + source.height / 2,
    );
    await page.mouse.down();
    await page.mouse.move(
        destination.x + destination.width / 2,
        destination.y + destination.height / 2,
        {
            steps: 12,
        },
    );
    await page.mouse.up();
    await expect(handles.first()).toHaveAttribute(
        'aria-label',
        editorOrderLabel,
    );
    await expect(
        dialog.getByRole('button', { name: '出力順を保存' }),
    ).toBeDisabled();

    // dnd-kit suppresses clicks briefly after a pointer drop.
    await page.waitForTimeout(100);
    await dialog
        .getByRole('button', { name: 'E2E Editor Userを下へ移動' })
        .click();
    await dialog.getByRole('button', { name: '出力順を保存' }).click();
    await expect(dialog).toBeHidden();
    await expect(page).toHaveURL(/month=2026-04-01$/);

    await page.getByRole('link', { name: '翌月' }).click();
    await expect(page).toHaveURL(/month=2026-05-01$/);
    await page.reload();
    await openOrder.click();
    await expect(handles.first()).toHaveAttribute(
        'aria-label',
        loginOrderLabel,
    );
    await dialog.getByRole('button', { name: '名前順に戻す' }).click();
    await expect(dialog).toBeHidden();
    await openOrder.click();
    await expect(handles.first()).toHaveAttribute(
        'aria-label',
        editorOrderLabel,
    );
});

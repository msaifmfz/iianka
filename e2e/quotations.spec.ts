import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

async function login(page: Page) {
    await page.goto('/login');
    await page.getByLabel('ログインID').fill('e2e-editor');
    await page.locator('input[name="password"]').fill('password');
    await page.getByRole('button', { name: 'ログイン', exact: true }).click();
    await expect(page).toHaveURL(/schedule-overview/);
    await page.goto('/quotations');
    await page.getByRole('link', { name: '見積書を作成' }).click();
}

async function selectItem(page: Page, code: string, itemIndex = 0) {
    await page
        .locator(`#quotation-item-${itemIndex}`)
        .getByRole('button', { name: '品目を選択', exact: true })
        .click();
    await page.getByRole('textbox', { name: '品目を検索' }).fill(code);
    await page
        .getByRole('dialog')
        .getByRole('button')
        .filter({ hasText: code })
        .click();
}

test('creates a quotation with item-aware inputs and downloads both Japanese PDFs', async ({
    page,
}, testInfo) => {
    const companyName = `QA_RC1_20261101 ${testInfo.project.name} 株式会社 山田建設`;
    const workerResponses: { status: number; contentType: string }[] = [];
    const workerUrls: string[] = [];
    const fakeWorkerWarnings: string[] = [];
    page.on('worker', (worker) => workerUrls.push(worker.url()));
    page.on('response', (response) => {
        if (response.url().includes('pdf.worker')) {
            workerResponses.push({
                status: response.status(),
                contentType: response.headers()['content-type'] ?? '',
            });
        }
    });
    page.on('console', (message) => {
        if (message.text().includes('Setting up fake worker')) {
            fakeWorkerWarnings.push(message.text());
        }
    });
    await login(page);
    await expect(
        page.getByLabel('真空ポンプ使用', { exact: true }),
    ).toBeDisabled();
    await expect(
        page.getByRole('button', { name: 'PDFを確認', exact: true }),
    ).toBeDisabled();
    await page.getByLabel(/^得意先/).fill(companyName);
    await page.getByLabel(/^工事名/).fill('栗東倉庫 アンカー取付工事');
    await selectItem(page, '0001');
    await page.getByLabel(/^数量（本）/).fill('100');
    const internalPricingCard = page.getByRole('region', {
        name: '単価（社内用）',
    });
    await expect(page.locator('aside > :first-child')).toContainText(
        '見積金額',
    );
    await expect(page.locator('aside > :nth-child(2)')).toContainText(
        '単価（社内用）',
    );
    const internalPrice = internalPricingCard.getByRole('spinbutton');
    await internalPrice.fill('145');
    await expect(
        internalPricingCard.getByText(/^単価を下回っています/),
    ).toBeVisible();
    await page.getByLabel('施工寸法（mm）', { exact: true }).fill('300');
    await page.getByLabel('デッキ貫通', { exact: true }).check();
    await expect(
        page.locator('aside').getByText('¥15,000', { exact: true }).first(),
    ).toBeVisible();
    await expect(internalPrice).toHaveValue('145');
    await expect(page.getByText('利益 ¥5／単位')).toBeVisible();
    await expect(
        page.getByRole('button', { name: '見積を発行' }),
    ).toBeEnabled();
    await page.screenshot({
        path: testInfo.outputPath('quotation-editor-desktop.png'),
        fullPage: true,
    });
    await page.getByRole('button', { name: 'PDFを確認', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(
        dialog.getByRole('img', { name: '見積書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    // Assert on the preview region so a failure reports the extracted text it actually received.
    await expect(
        dialog.getByRole('region', { name: '見積書PDFプレビュー' }),
    ).toContainText(/株\s*式\s*会\s*社\s*山\s*田\s*建\s*設\s*御\s*中/u);
    const canvas = dialog.getByRole('img', {
        name: '見積書 1ページ',
        exact: true,
    });
    expect(
        await canvas.evaluate((element: HTMLCanvasElement) => {
            const pixels = element
                .getContext('2d')!
                .getImageData(0, 0, element.width, element.height).data;

            for (let i = 0; i < pixels.length; i += 4) {
                if (
                    pixels[i + 3] > 0 &&
                    pixels[i] < 180 &&
                    pixels[i + 1] < 180 &&
                    pixels[i + 2] < 180
                ) {
                    return true;
                }
            }

            return false;
        }),
    ).toBe(true);
    await page.screenshot({
        path: testInfo.outputPath('quotation-pdf-preview.png'),
    });
    const widthBefore = await canvas.evaluate(
        (element: HTMLCanvasElement) => element.width,
    );
    await dialog.getByRole('button', { name: '拡大', exact: true }).click();
    await expect
        .poll(() =>
            canvas.evaluate((element: HTMLCanvasElement) => element.width),
        )
        .toBeGreaterThan(widthBefore);
    await dialog
        .getByRole('button', { name: '幅に合わせる', exact: true })
        .click();
    await expect
        .poll(() =>
            canvas.evaluate((element: HTMLCanvasElement) => element.width),
        )
        .toBe(widthBefore);
    await dialog.getByRole('button', { name: '内訳書', exact: true }).click();
    await expect(
        dialog.getByRole('img', { name: '内訳書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    expect(workerUrls.some((url) => url.includes('pdf.worker'))).toBe(true);
    expect(workerResponses.length).toBeGreaterThan(0);

    for (const response of workerResponses) {
        expect(response.status).toBe(200);
        expect(response.contentType).toMatch(/javascript/);
    }

    expect(fakeWorkerWarnings).toEqual([]);
    await expect(page).toHaveURL(/\/quotations\/create$/);
    await page.keyboard.press('Escape');
    await expect(page.getByLabel(/^数量（本）/)).toHaveValue('100');
    await page.getByRole('button', { name: '見積を発行' }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+$/);
    await expect(page.getByText('D10（有効長=300L）')).toBeVisible();

    for (const [label, file] of [
        ['見積書PDF', 'quotation.pdf'],
        ['内訳書PDF', 'breakdown.pdf'],
    ]) {
        const downloadPromise = page.waitForEvent('download');
        await page.getByRole('link', { name: label, exact: true }).click();
        const download = await downloadPromise;
        await download.saveAs(testInfo.outputPath(file));
        expect(await download.failure()).toBeNull();
        const content = await readFile(testInfo.outputPath(file));
        expect(content.subarray(0, 5).toString()).toBe('%PDF-');
    }

    const detailUrl = page.url();
    await page.getByRole('link', { name: '一覧へ', exact: true }).click();
    // Match by id: repeated runs against the same database reuse the company name.
    const card = page.locator('article').filter({
        has: page.locator(
            `a[href$="${new URL(detailUrl).pathname}/pdf/quotation"]`,
        ),
    });

    for (const label of ['見積書PDF', '内訳書PDF']) {
        const downloadPromise = page.waitForEvent('download');
        await card.getByRole('link', { name: label, exact: true }).click();
        expect(await (await downloadPromise).failure()).toBeNull();
        await expect(page).toHaveURL(/\/quotations$/);
    }

    await page.goto(detailUrl);
    await page.getByRole('link', { name: '編集', exact: true }).click();
    await expect(
        page.getByLabel('施工寸法（mm）', { exact: true }),
    ).toHaveValue('300');
    await expect(page.getByLabel('デッキ貫通', { exact: true })).toBeChecked();
    await expect(internalPrice).toHaveValue('145');

    await page.getByRole('button', { name: '項目を追加' }).first().click();
    await expect(internalPrice).toHaveCount(2);
    await expect(internalPrice.nth(1)).toHaveValue('');
    await internalPrice.nth(1).fill('1000');
    await expect(internalPrice.first()).toHaveValue('145');
    await page.getByRole('button', { name: '項目2を上へ' }).click();
    await expect(internalPrice.first()).toHaveValue('1000');
    await expect(internalPrice.nth(1)).toHaveValue('145');
});

test('quotation items expand independently and keep their state when reordered or removed', async ({
    page,
}) => {
    await login(page);
    const first = page.locator('button[aria-controls="quotation-item-0"]');
    const second = page.locator('button[aria-controls="quotation-item-1"]');
    const firstEditor = page.locator('#quotation-item-0');
    const secondEditor = page.locator('#quotation-item-1');

    await expect(firstEditor).toBeVisible();
    await page.getByRole('button', { name: '項目を追加' }).first().click();
    await expect(firstEditor).toBeVisible();
    await expect(secondEditor).toBeVisible();

    await first.click();
    await expect(first).toHaveAttribute('aria-expanded', 'false');
    await expect(firstEditor).toBeHidden();
    await expect(secondEditor).toBeVisible();

    await page.getByRole('button', { name: '項目2を上へ' }).click();
    await expect(firstEditor).toBeVisible();
    await expect(second).toHaveAttribute('aria-expanded', 'false');
    await expect(secondEditor).toBeHidden();

    await page.getByRole('button', { name: '項目1を削除' }).click();
    await expect(first).toHaveAttribute('aria-expanded', 'false');
    await first.click();
    await expect(firstEditor).toBeVisible();
});

test('the quotation editor can add more than thirty items', async ({
    page,
}) => {
    await login(page);
    const addItem = page.getByRole('button', {
        name: '項目を追加',
        exact: true,
    });

    for (let itemCount = 1; itemCount < 30; itemCount++) {
        await addItem.first().click();
    }

    await addItem.last().click();
    await expect(page.locator('#quotation-item-30')).toBeVisible();
});

test('deleting a populated quotation item requires confirmation in a modal', async ({
    page,
}) => {
    await login(page);
    await selectItem(page, '0001');
    await page.getByRole('button', { name: '項目を追加' }).first().click();

    const remove = page.getByRole('button', { name: '項目1を削除' });
    const dialog = page.getByRole('dialog', {
        name: 'この項目を削除しますか？',
    });
    const secondItem = page.getByRole('button', { name: '項目2を削除' });

    await remove.click();
    await dialog
        .getByRole('button', { name: 'キャンセル', exact: true })
        .click();
    await expect(secondItem).toBeVisible();

    await remove.click();
    await dialog.getByRole('button', { name: '削除する', exact: true }).click();
    await expect(secondItem).toHaveCount(0);
    await expect(
        page.getByRole('button', { name: '品目を選択', exact: true }),
    ).toBeVisible();
});

test('previews saved PDFs from the quotation list and detail page', async ({
    page,
}) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('PDF確認株式会社');
    await page.getByLabel(/^工事名/).fill('保存済みPDF確認');
    await selectItem(page, '0001');
    await page.getByLabel('施工寸法（mm）', { exact: true }).fill('300');
    await page.getByRole('button', { name: '見積を発行', exact: true }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+$/);
    const detailPath = new URL(page.url()).pathname;
    const dialog = page.getByRole('dialog', { name: 'PDFを確認' });
    const detailPreview = page.getByRole('button', {
        name: 'PDFを確認',
        exact: true,
    });

    await detailPreview.click();
    await expect(
        dialog.getByRole('img', { name: '見積書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    await expect(
        dialog.getByRole('region', { name: '見積書PDFプレビュー' }),
    ).toContainText(/PDF\s*確\s*認\s*株\s*式\s*会\s*社/u);
    await page.keyboard.press('Escape');
    await expect(detailPreview).toBeFocused();

    await page.getByRole('link', { name: '一覧へ', exact: true }).click();
    const card = page.locator('article').filter({
        has: page.locator(`a[href="${detailPath}"]`),
    });
    const listPreview = card.getByRole('button', {
        name: 'PDFを確認',
        exact: true,
    });
    await listPreview.click();
    await dialog.getByRole('button', { name: '内訳書', exact: true }).click();
    await expect(
        dialog.getByRole('img', { name: '内訳書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    await expect(
        dialog.getByRole('link', { name: '別タブで開く' }),
    ).toHaveAttribute('href', `${detailPath}/pdf/breakdown?inline=1`);
    await page.keyboard.press('Escape');
    await expect(listPreview).toBeFocused();
});

test('reviews the saved internal unit price and remark from the quotation list', async ({
    page,
}) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('単価確認株式会社');
    await page.getByLabel(/^工事名/).fill('社内単価確認');
    await selectItem(page, '0001');
    await page.getByRole('button', { name: '見積を発行', exact: true }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+$/);
    const detailPath = new URL(page.url()).pathname;

    await page.getByRole('link', { name: '単価確認', exact: true }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+\/unit-prices$/);
    await page.goBack();
    await page.getByRole('link', { name: '編集', exact: true }).click();
    const internalPricingCard = page.getByRole('region', {
        name: '単価（社内用）',
    });
    await internalPricingCard.getByRole('spinbutton').fill('145');
    await internalPricingCard
        .getByLabel('備考（社内用）')
        .fill('仕入先に確認中');
    await page.getByRole('button', { name: '変更を保存', exact: true }).click();
    await expect(page).toHaveURL(detailPath);

    await page.getByRole('link', { name: '一覧へ', exact: true }).click();
    const card = page.locator('article').filter({
        has: page.locator(`a[href="${detailPath}"]`),
    });
    await card.getByRole('link', { name: '単価確認', exact: true }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+\/unit-prices$/);
    const breakdown = page.getByRole('table');
    await expect(breakdown.getByRole('columnheader').last()).toHaveText(
        '単価（社内用）',
    );
    const internalPrice = breakdown.getByRole('cell').last();
    await expect(internalPrice).toContainText('¥145');
    await expect(internalPrice).toContainText('仕入先に確認中');
});

test('rounds line amounts and expenses to whole yen while preserving rates through preview and issuance', async ({
    page,
}, testInfo) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('端数確認株式会社');
    await page.getByLabel(/^工事名/).fill('円単位の見積確認');
    await page.getByLabel(/^入力方法/).selectOption('free');
    await page.getByLabel(/^品名/).fill('端数材料');
    await page.getByLabel(/^単価（税別・円）/).fill('123.45');
    await page.getByLabel(/^数量/).fill('2.5');
    const sidebar = page.locator('aside');
    const roundingNote = '明細金額・諸経費は1円未満を四捨五入しています。';

    await expect(
        sidebar.getByText('¥309', { exact: true }).first(),
    ).toBeVisible();
    await expect(page.getByLabel(/^単価（税別・円）/)).toHaveValue('123.45');
    await expect(
        sidebar.getByText(roundingNote, { exact: true }),
    ).toBeVisible();
    await page.getByLabel('交通費・諸経費（円）', { exact: true }).fill('12.5');
    await expect(
        sidebar.getByText('¥322', { exact: true }).first(),
    ).toBeVisible();
    await expect(sidebar.getByText('¥13', { exact: true })).toBeVisible();
    await page.screenshot({
        path: testInfo.outputPath('quotation-yen-rounding-editor.png'),
        fullPage: true,
    });
    await page.getByRole('button', { name: 'PDFを確認', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(
        dialog.getByRole('img', { name: '見積書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    await expect(dialog.getByText(/￥322/).first()).toBeAttached();
    await expect(dialog.getByText(/123\.45/)).toBeAttached();
    await expect(dialog.getByText(roundingNote)).toBeAttached();
    await page.screenshot({
        path: testInfo.outputPath('quotation-yen-rounding-pdf.png'),
    });
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: '見積を発行', exact: true }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+$/);
    await expect(
        page
            .locator('section')
            .filter({ hasText: '見積合計（税別）' })
            .getByText('¥322', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(roundingNote, { exact: true })).toBeVisible();
    const material = page.getByRole('row').filter({ hasText: '端数材料' });
    await expect(material.getByText('¥123.45', { exact: true })).toBeVisible();
    await expect(material.getByText('¥309', { exact: true })).toBeVisible();
});

test('bundled and unrelated conditions are disabled and reset when changing input mode on mobile', async ({
    page,
}, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await selectItem(page, '0025');
    await expect(page.getByLabel('デッキ貫通', { exact: true })).toBeDisabled();
    await expect(page.getByLabel('高所作業', { exact: true })).toBeDisabled();
    await expect(
        page.getByLabel('施工寸法（mm）', { exact: true }),
    ).toBeDisabled();
    await page.getByLabel('上向き施工', { exact: true }).check();
    await expect(
        page.locator('aside').getByText('¥290', { exact: true }).first(),
    ).toBeVisible();
    await page.screenshot({
        path: testInfo.outputPath('quotation-editor-mobile.png'),
        fullPage: true,
    });
    await page.getByLabel(/^入力方法/).selectOption('free');
    await expect(page.getByLabel('上向き施工', { exact: true })).toBeDisabled();
    await page.getByLabel(/^品名/).fill('納品材料');
    await page.getByLabel(/^単価（税別・円）/).fill('123.45');
    await expect(
        page.locator('aside').getByText('¥123', { exact: true }).first(),
    ).toBeVisible();
    await expect(
        page.getByLabel('少量施工を適用する', { exact: false }),
    ).toBeDisabled();
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
    ).toBe(true);
});

test('unsaved quotation changes prompt in a modal on navigation, with silent hover prefetch', async ({
    page,
}) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('変更あり');
    const nativeMessages: string[] = [];
    page.on('dialog', async (dialog) => {
        nativeMessages.push(dialog.message());
        await dialog.dismiss();
    });
    const link = page.getByRole('link', { name: '予定検索', exact: true });
    const dialog = page.getByRole('dialog', { name: 'この画面を離れますか？' });
    const href = await link.getAttribute('href');
    const prefetch = page.waitForResponse(
        (response) =>
            response.url().endsWith(href!) &&
            response.request().headers()['purpose'] === 'prefetch',
    );
    await link.hover();
    await prefetch;
    await expect(dialog).toBeHidden();

    await link.click();
    await expect(dialog).toContainText('未保存の変更');
    await expect(page).toHaveURL(/\/quotations\/create$/);
    await dialog
        .getByRole('button', { name: 'キャンセル', exact: true })
        .click();
    await expect(page.getByLabel(/^得意先/)).toHaveValue('変更あり');

    await link.click();
    await dialog
        .getByRole('button', { name: '変更を破棄して移動', exact: true })
        .click();
    await expect(page).toHaveURL(href!);
    expect(nativeMessages).toEqual([]);
});

test('explains why saving and PDF preview are disabled when required details are missing', async ({
    page,
}) => {
    await login(page);
    await page.getByLabel(/^担当者/).clear();
    await page.getByLabel(/^作成日/).clear();
    await selectItem(page, '0001');
    await page.getByLabel(/^数量（本）/).fill('100');

    const issue = page.getByRole('button', { name: '見積を発行', exact: true });
    const preview = page.getByRole('button', {
        name: 'PDFを確認',
        exact: true,
    });

    for (const [label, message, value] of [
        [/^得意先/, '得意先を入力してください', '入力確認株式会社'],
        [/^工事名/, '工事名を入力してください', '必須項目の入力確認'],
        [/^担当者/, '担当者を入力してください', '山田'],
        [/^作成日/, '作成日を入力してください', '2026-12-10'],
    ] as const) {
        const input = page.getByLabel(label);
        const field = page.locator('label').filter({ has: input });
        const fieldError = field.getByText(message, { exact: true });
        const summaryError = page
            .locator('aside')
            .getByText(message, { exact: true });

        await expect(fieldError).toBeVisible();
        await expect(summaryError).toBeVisible();
        await expect(issue).toBeDisabled();
        await expect(preview).toBeDisabled();

        await input.fill(value);
        await expect(fieldError).toBeHidden();
        await expect(summaryError).toBeHidden();
    }

    await expect(issue).toBeEnabled();
    await expect(preview).toBeEnabled();
});

test('recalculation keeps totals and line details in place while blocking stale PDF previews', async ({
    page,
}) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('表示確認株式会社');
    await page.getByLabel(/^工事名/).fill('更新中の表示');
    await selectItem(page, '0001');
    await page.getByLabel(/^数量（本）/).fill('100');
    const sidebar = page.locator('aside');
    await expect(
        sidebar.getByText('¥12,000', { exact: true }).first(),
    ).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'PDFを確認', exact: true }),
    ).toBeEnabled();
    const before = await page.evaluate(() => ({
        height: document.documentElement.scrollHeight,
        panelHeight: document.querySelector('aside')!.getBoundingClientRect()
            .height,
    }));
    let release!: () => void;
    const paused = new Promise<void>((resolve) => {
        release = resolve;
    });
    await page.route('**/quotations/preview', async (route) => {
        await paused;
        await route.continue();
    });
    await page.getByLabel(/^数量（本）/).fill('110');
    await expect(sidebar.getByText('計算中…', { exact: true })).toBeVisible();
    await expect(
        sidebar.getByText('¥12,000', { exact: true }).first(),
    ).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'PDFを確認', exact: true }),
    ).toBeDisabled();
    const during = await page.evaluate(() => ({
        height: document.documentElement.scrollHeight,
        panelHeight: document.querySelector('aside')!.getBoundingClientRect()
            .height,
    }));
    expect(during).toEqual(before);
    release();
    await expect(
        sidebar.getByText('¥13,200', { exact: true }).first(),
    ).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'PDFを確認', exact: true }),
    ).toBeEnabled();
});

test('reordering an incomplete quotation keeps the last calculated amount with its item', async ({
    page,
}) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('並び替え確認株式会社');
    await page.getByLabel(/^工事名/).fill('明細金額の並び替え確認');
    await selectItem(page, '0001');
    await page.getByLabel(/^数量（本）/).fill('100');
    const sidebar = page.locator('aside');
    const issue = page.getByRole('button', { name: '見積を発行', exact: true });
    const preview = page.getByRole('button', {
        name: 'PDFを確認',
        exact: true,
    });
    const first = page.locator('button[aria-controls="quotation-item-0"]');
    const second = page.locator('button[aria-controls="quotation-item-1"]');
    await expect(issue).toBeEnabled();
    await expect(first).toContainText('¥12,000');

    await page.getByRole('button', { name: '項目を追加' }).first().click();
    await page.getByRole('button', { name: '項目2を上へ' }).click();
    await expect(first).toContainText('—');
    await expect(first).not.toContainText('¥12,000');
    await expect(second).toContainText('¥12,000');
    await expect(
        sidebar.getByText('¥12,000', { exact: true }).first(),
    ).toBeVisible();
    await expect(issue).toBeDisabled();
    await expect(preview).toBeDisabled();

    await expect(
        sidebar.getByText('入力を確認してください（前回の計算結果）'),
    ).toBeVisible();
    await expect(first).not.toContainText('¥12,000');
    await expect(second).toContainText('¥12,000');

    await page.getByRole('button', { name: '項目1を削除' }).click();
    await expect(first).toContainText('¥12,000');
    await expect(issue).toBeEnabled();
    await expect(preview).toBeEnabled();
});

test('a mobile multipage breakdown renders every page without issuing the quotation', async ({
    page,
}, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.getByLabel(/^得意先/).fill('ページ確認株式会社');
    await page.getByLabel(/^工事名/).fill('複数ページ確認');

    for (let i = 0; i < 13; i++) {
        if (i > 0) {
            await page
                .getByRole('button', { name: '項目を追加', exact: true })
                .first()
                .click();
        }

        await selectItem(page, '0001', i);
    }

    await page.getByRole('button', { name: 'PDFを確認', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: '内訳書', exact: true }).click();
    await expect(
        dialog.getByRole('img', { name: '内訳書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    await expect(
        dialog.getByText('1 / 2 ページ', { exact: true }),
    ).toBeVisible();
    await dialog
        .getByRole('button', { name: '次のページ', exact: true })
        .click();
    await expect(
        dialog.getByRole('img', { name: '内訳書 2ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    await expect(
        dialog.getByRole('button', { name: '次のページ', exact: true }),
    ).toBeDisabled();
    await expect(dialog.getByText(/合計（税別・法定福利費含）/)).toBeAttached();
    await page.screenshot({
        path: testInfo.outputPath('quotation-pdf-preview-mobile.png'),
    });
    expect(
        await dialog.evaluate(
            (element) =>
                element.getBoundingClientRect().right <= window.innerWidth,
        ),
    ).toBe(true);
    await dialog
        .getByRole('button', { name: '前のページ', exact: true })
        .click();
    await expect(
        dialog.getByRole('img', { name: '内訳書 1ページ', exact: true }),
    ).toHaveAttribute('data-rendered', 'true');
    await page.keyboard.press('Escape');
    await expect(page).toHaveURL(/\/quotations\/create$/);
});

test('shows internal cost and signed profit totals in the quotation editor', async ({
    page,
}, testInfo) => {
    await login(page);
    await page.getByLabel(/^得意先/).fill('社内原価確認株式会社');
    await page.getByLabel(/^工事名/).fill('社内原価合計確認');
    await selectItem(page, '0001');
    await page.getByLabel(/^数量（本）/).fill('100');
    const card = page.getByRole('region', { name: '単価（社内用）' });
    const internalPrice = card.getByRole('spinbutton');
    const profit = card.getByRole('definition');
    await expect(profit).toHaveText('—');
    await internalPrice.fill('145');
    await expect(card.getByText('¥14,500', { exact: true })).toBeVisible();
    await expect(profit).toHaveText('-¥2,500');
    await internalPrice.fill('120');
    await expect(profit).toHaveText('¥0');
    await internalPrice.fill('100');
    await expect(card.getByText('¥10,000', { exact: true })).toBeVisible();
    await expect(profit).toHaveText('+¥2,000');
    await page.getByRole('button', { name: '見積を発行', exact: true }).click();
    await expect(page).toHaveURL(/\/quotations\/\d+$/);
    await page.getByRole('link', { name: '編集', exact: true }).click();
    await expect(card.getByText('¥10,000', { exact: true })).toBeVisible();
    await expect(profit).toHaveText('+¥2,000');
    await card.screenshot({
        path: testInfo.outputPath('internal-pricing-totals.png'),
    });
    await page.getByRole('button', { name: '項目を追加' }).first().click();
    await selectItem(page, '0001', 1);
    await expect(profit).toHaveText('—');
    await internalPrice.nth(1).fill('200');
    await expect(profit).toHaveText('+¥1,920');
    await expect(card.getByText('¥10,200', { exact: true })).toBeVisible();
    await internalPrice.first().fill('');
    await expect(profit).toHaveText('—');
    await expect(card.getByText('¥10,000', { exact: true })).toHaveCount(0);
});

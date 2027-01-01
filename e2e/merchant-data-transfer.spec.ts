import { expect, test } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';

test.beforeEach(async ({ page }) => {
  await page.setContent(`
    <input id="merchant_id" value="8">
    <meta name="csrf-token" content="fixture-token">
    <button id="merchant-data-open">Open</button>
    <section id="merchant-data-transfer">
      <label><input class="merchant-data-section" type="checkbox" value="general">General</label>
      <label><input class="merchant-data-section" type="checkbox" value="storefront">Storefront</label>
      <label><input class="merchant-data-section" type="checkbox" value="menu" checked>Menu</label>
      <input id="merchant-data-file" type="file">
      <button id="merchant-data-export">Export</button>
      <button id="merchant-data-preview">Preview</button>
      <button id="merchant-data-import" disabled>Import</button>
      <div id="merchant-data-status"></div><div id="merchant-data-summary"></div>
    </section>
  `);
  await page.evaluate(() => {
    (window as any).requests = [];
    window.fetch = async (input, options) => {
      (window as any).requests.push({ url: String(input), body: JSON.parse(String(options?.body)) });
      if (String(input).includes('merchant_data_preview')) {
        return new Response(JSON.stringify({
          success: true,
          preview_token: 'preview-token',
          summary: { sections: ['menu'], existing_menus: 1, existing_products: 2, imported_menus: 1, imported_products: 1 },
        }), { status: 200 });
      }
      return new Response(JSON.stringify({ success: true, message: 'Merchant data imported.' }), { status: 200 });
    };
  });
  await page.addScriptTag({ path: path.resolve('html/apps/neighborhub/js/merchant-data-transfer.js') });
});

test('requires a preview and sends the selected file and confirmation token', async ({ page }) => {
  await page.locator('#merchant-data-file').setInputFiles({
    name: 'merchant.json',
    mimeType: 'application/json',
    buffer: Buffer.from(JSON.stringify({ sections: { menu: { products: [], menus: [] } } })),
  });
  await expect(page.locator('#merchant-data-import')).toBeDisabled();
  await page.locator('#merchant-data-preview').click();
  await expect(page.locator('#merchant-data-summary')).toContainText('mark 2 existing product(s) unavailable');
  await expect(page.locator('#merchant-data-import')).toBeEnabled();
  await page.locator('#merchant-data-import').click();
  await expect(page.locator('#merchant-data-status')).toContainText('Merchant data imported.');
  const requests = await page.evaluate(() => (window as any).requests);
  expect(requests[0].body.sections).toEqual(['menu']);
  expect(requests[1].body.preview_token).toBe('preview-token');
  expect(requests[1].body.file).toEqual(requests[0].body.file);
  await expect(page.locator('#merchant-data-import')).toBeDisabled();
});

test('changing the selection invalidates the preview', async ({ page }) => {
  await page.locator('#merchant-data-file').setInputFiles({
    name: 'merchant.json',
    mimeType: 'application/json',
    buffer: Buffer.from(JSON.stringify({ sections: { menu: { products: [], menus: [] } } })),
  });
  await page.locator('#merchant-data-preview').click();
  await expect(page.locator('#merchant-data-import')).toBeEnabled();
  await page.getByLabel('General').check();
  await expect(page.locator('#merchant-data-import')).toBeDisabled();
});

test('invalid JSON is reported without sending a request', async ({ page }) => {
  await page.locator('#merchant-data-file').setInputFiles({
    name: 'bad.json', mimeType: 'application/json', buffer: Buffer.from('{'),
  });
  await page.locator('#merchant-data-preview').click();
  await expect(page.locator('#merchant-data-status')).toContainText('not valid JSON');
  expect(await page.evaluate(() => (window as any).requests)).toHaveLength(0);
});

test('opens the rendered transfer modal with the manager and closes on back', async ({ page }) => {
  const management = execFileSync('php', [path.resolve('tests/fixtures/merchant-management-render-worker.php')], { encoding: 'utf8' });
  await page.setContent(management.replace(/<script[^>]*>[\s\S]*?<\/script>/g, ''));
  await page.evaluate(() => {
    const meta = document.createElement('meta');
    meta.name = 'csrf-token';
    meta.content = 'fixture-token';
    document.head.appendChild(meta);
  });
  await page.addStyleTag({ path: path.resolve('html/css/materialize.min.css') });
  await page.addStyleTag({ path: path.resolve('html/css/style.css') });
  await page.addStyleTag({ path: path.resolve('html/apps/neighborhub/css/neighborhub.css') });
  await page.addScriptTag({ path: path.resolve('html/js/jquery-2.1.1.min.js') });
  await page.addScriptTag({ path: path.resolve('html/js/materialize.min.js') });
  await page.addScriptTag({ path: path.resolve('html/js/modal-manager.js') });
  await page.evaluate(() => (window as any).M.Modal.init(document.querySelector('#merchant-data-transfer')));
  await page.addScriptTag({ path: path.resolve('html/apps/neighborhub/js/merchant-data-transfer.js') });

  const modal = page.locator('#merchant-data-transfer');
  await expect(modal).toBeHidden();
  await page.locator('#merchant-data-open').click();
  await expect(modal).toBeVisible();
  await expect(modal.locator('#merchant-data-export')).toBeVisible();
  expect(await page.evaluate(() => (window as any).CloudEatsModals.stack)).toEqual(['merchant-data-transfer']);
  await modal.getByText('General store information').click();
  await modal.getByText('Storefront designer draft and images').click();
  await modal.locator('#merchant-data-file').setInputFiles({
    name: 'merchant.json',
    mimeType: 'application/json',
    buffer: Buffer.from(JSON.stringify({ sections: { menu: { products: [], menus: [] } } })),
  });
  await modal.locator('#merchant-data-preview').click();
  await expect(modal.locator('#merchant-data-import')).toBeEnabled();
  await page.goBack();
  await expect(modal).toBeHidden();
  expect(await page.evaluate(() => (window as any).CloudEatsModals.stack)).toEqual([]);
  await page.locator('#merchant-data-open').click();
  await expect(modal).toBeVisible();
  await expect(modal.locator('#merchant-data-import')).toBeEnabled();
  await modal.locator('#merchant-data-import').click();
  await expect(modal.locator('#merchant-data-status')).toContainText('Merchant data imported.');
  await modal.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(modal).toBeHidden();
});

import { expect, test } from '@playwright/test';
import path from 'path';

const script = path.resolve('html/apps/neighborhub/js/walkInCheckout.js');

test('cash checkout recovers an ambiguous submission without collecting twice', async ({ page }) => {
  await page.route('https://pos.test/', route => route.fulfill({ contentType: 'text/html', body: '<html></html>' }));
  await page.goto('https://pos.test/');
  await page.setContent(`
    <div id="walk-in-checkout" data-merchant-id="10" data-user-id="7">
      <div id="walk-in-status"></div>
      <button id="walk-in-cash">Prepare cash</button><button id="walk-in-card">Prepare external card</button>
      <button id="walk-in-confirm" hidden></button><button id="walk-in-discard" hidden></button>
    </div><input id="nh-cart-tips-display" value="1.00">
  `);
  await page.evaluate(() => {
    const state = {
      requests: [] as Array<{ action: string; data: any }>,
      failCompletion: true,
      wrongCompletion: true,
      failStorage: false,
      items: [{ product_id: 1, quantity: 2, customizations: null }],
      cleared: false,
    };
    const setItem = Storage.prototype.setItem;
    Storage.prototype.setItem = function (key, value) {
      if (state.failStorage) throw new Error('Storage unavailable');
      setItem.call(this, key, value);
    };
    Object.assign(window, {
      posTestState: state,
      $: (arg: string | (() => void)) => {
        if (typeof arg === 'function') { arg(); return; }
        return { val: () => (document.querySelector(arg) as HTMLInputElement).value };
      },
      NHCart: {
        activeMerchantId: 10,
        getActiveMerchantItems: () => state.items,
        clear: () => { state.cleared = true; state.items = []; },
      },
      mb: {
        ajax: (options: any) => {
          const data = JSON.parse(options.data);
          const action = options.url.split('action=')[1];
          state.requests.push({ action, data });
          if (action === 'quote_pos_order') {
            options.success({ success: true, quote: {
              quote_id: data.quote_id, merchant_id: 10, payment_method: data.payment_method, sandbox_mode: false,
              items: [{ name: 'Sandwich', quantity: 2 }],
              subtotal_cents: 2000, tax_cents: 165, tips_cents: 100, total_cents: 2265,
            } });
          } else if (state.failCompletion) {
            state.failCompletion = false;
            options.error({});
          } else {
            options.success({ success: true, order: {
              order_id: 55, quote_id: data.quote_id, payment_method: 'CASH',
              sandbox_mode: false, total_cents: state.wrongCompletion ? 1 : 2265,
            } });
            state.wrongCompletion = false;
          }
        },
      },
    });
  });
  await page.addScriptTag({ path: script });
  await page.locator('#walk-in-cash').click();
  await expect(page.locator('#walk-in-status')).toContainText('total $22.65');
  page.once('dialog', dialog => dialog.accept());
  await page.locator('#walk-in-confirm').click();
  await expect(page.locator('#walk-in-status')).toContainText('Do not collect payment again');
  await expect(page.locator('#walk-in-discard')).toBeHidden();
  await page.locator('#walk-in-confirm').click();
  await expect(page.locator('#walk-in-status')).toContainText('could not be verified');
  expect(await page.evaluate(() => (window as any).posTestState.cleared)).toBe(false);
  await page.locator('#walk-in-confirm').click();
  await expect(page.locator('#walk-in-status')).toContainText('Order #55 recorded');
  const result = await page.evaluate(() => (window as any).posTestState);
  expect(result.cleared).toBe(true);
  expect(result.requests.map((request: any) => request.action)).toEqual([
    'quote_pos_order', 'create_pos_order', 'create_pos_order', 'create_pos_order',
  ]);
  expect(result.requests[1].data.quote_id).toBe(result.requests[2].data.quote_id);
  expect(result.requests[1].data.quote_id).toBe(result.requests[3].data.quote_id);
  expect(result.requests[1].data.payment_confirmed).toBe(true);

  await page.evaluate(() => { (window as any).posTestState.items = [{ product_id: 1, quantity: 2, customizations: null }]; });
  await page.locator('#walk-in-cash').click();
  await page.evaluate(() => { (window as any).posTestState.failStorage = true; });
  page.once('dialog', dialog => dialog.accept());
  await page.locator('#walk-in-confirm').click();
  await expect(page.locator('#walk-in-status')).toContainText('do not reload or collect it again');
  await expect(page.locator('#walk-in-confirm')).toBeDisabled();
  await expect(page.locator('#walk-in-discard')).toBeDisabled();
  expect((await page.evaluate(() => (window as any).posTestState.requests)).map((request: any) => request.action)).toEqual([
    'quote_pos_order', 'create_pos_order', 'create_pos_order', 'create_pos_order', 'quote_pos_order',
  ]);
});

test('sandbox external-card checkout can be recovered after reloading', async ({ page }) => {
  const markup = `
    <div id="walk-in-checkout" data-merchant-id="10" data-user-id="7">
      <div id="walk-in-status"></div>
      <button id="walk-in-cash">Prepare cash</button><button id="walk-in-card">Prepare external card</button>
      <button id="walk-in-confirm" hidden></button><button id="walk-in-discard" hidden></button>
    </div><input id="nh-cart-tips-display" value="0">
  `;
  await page.route('https://pos.test/', route => route.fulfill({ contentType: 'text/html', body: markup }));
  await page.addInitScript(() => {
    const items = [{ product_id: 1, quantity: 1, customizations: null }];
    Object.assign(window, {
      $: (arg: string | (() => void)) => {
        if (typeof arg === 'function') { arg(); return; }
        return { val: () => (document.querySelector(arg) as HTMLInputElement).value };
      },
      NHCart: { activeMerchantId: 10, getActiveMerchantItems: () => items, clear: () => {} },
      mb: {
        ajax: (options: any) => {
          const data = JSON.parse(options.data);
          if (options.url.includes('quote_pos_order')) {
            options.success({ success: true, quote: {
              quote_id: data.quote_id, merchant_id: 10, payment_method: data.payment_method, sandbox_mode: true,
              items: [{ name: 'Sandwich', quantity: 1 }],
              subtotal_cents: 1000, tax_cents: 83, tips_cents: 0, total_cents: 1083,
            } });
          } else if (!localStorage.getItem('test-completion-attempted')) {
            localStorage.setItem('test-completion-attempted', '1');
            options.error({});
          } else {
            options.success({ success: true, order: {
              order_id: 56, quote_id: data.quote_id, payment_method: 'EXTERNAL_CARD',
              sandbox_mode: true, total_cents: 1083,
            } });
          }
        },
      },
    });
  });
  await page.goto('https://pos.test/');
  await page.addScriptTag({ path: script });
  await page.locator('#walk-in-card').click();
  await expect(page.locator('#walk-in-status')).toContainText('SANDBOX: no payment will be collected');
  page.once('dialog', dialog => dialog.accept());
  await page.locator('#walk-in-confirm').click();
  await expect(page.locator('#walk-in-status')).toContainText('No payment was collected');
  await page.reload();
  await page.addScriptTag({ path: script });
  await expect(page.locator('#walk-in-status')).toContainText('No payment was collected');
  await page.locator('#walk-in-confirm').click();
  await expect(page.locator('#walk-in-status')).toContainText('Order #56 recorded');
  await expect(page.locator('#walk-in-status')).toContainText('SANDBOX: no payment was collected');
});

const { test, after } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('@playwright/test');

let browser;
after(async () => { if (browser) await browser.close(); });

async function openDashboard(lobby = false) {
  browser ||= await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <section class="nh-pending-queue ${lobby ? 'nh-lobby-board' : ''}">
      <div data-orders-section="pending">
        <span data-pending-count>2</span>
        <div data-orders-list>
          <div class="nh-order-card" data-order-id="2"></div>
          <div class="nh-order-card" data-order-id="4"></div>
        </div>
      </div>
    </section>
  `);
  await page.addScriptTag({ path: path.resolve('html', 'js', 'jquery-2.1.1.min.js') });
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'polling.js') });
  await page.evaluate(() => {
    window.lastPendingOrderCount = 2;
    window.alertCount = 0;
    window.mp3 = () => window.alertCount++;
    window.poller = Object.create(NeighborhubPoller.prototype);
    window.animateOrderStateTransition = (id, state, html) => {
      document.querySelector('[data-orders-section="pending"] [data-orders-list]')
        .insertAdjacentHTML('beforeend', html);
    };
  });
  return page;
}

test('merchant polling inserts new cards in response order without double-counting scheduled orders', async () => {
  const page = await openDashboard();
  const result = await page.evaluate(() => {
    const order = (id, state) => ({ id, state, html: `<div class="nh-order-card" data-order-id="${id}"></div>` });
    const orders = {
      pending: [order(1, 'PENDING_CONFIRMATION'), order(2, 'PENDING_CONFIRMATION')],
      scheduled: [order(3, 'SCHEDULED_PENDING'), order(4, 'SCHEDULED_PENDING')],
      confirmed: [], ready: []
    };
    window.poller.updateMerchantUI(orders);
    return {
      ids: [...document.querySelectorAll('[data-orders-list] [data-order-id]')].map(card => card.dataset.orderId),
      count: document.querySelector('[data-pending-count]').textContent,
      alertCount: window.alertCount
    };
  });
  assert.deepEqual(result.ids, ['1', '2', '3', '4']);
  assert.equal(result.count, '4');
  assert.equal(result.alertCount, 1);
  await page.close();
});

test('polling resets the alert baseline after removals and orders lobby tiles', async () => {
  const page = await openDashboard(true);
  const result = await page.evaluate(() => {
    const order = id => ({ id, state: 'SCHEDULED_PENDING', order_number: String(id) });
    window.poller.updateMerchantUI({ pending: [], scheduled: [order(4)], confirmed: [], ready: [] });
    window.poller.updateMerchantUI({ pending: [], scheduled: [order(3), order(4)], confirmed: [], ready: [] });
    return {
      ids: [...document.querySelectorAll('[data-orders-list] [data-order-id]')].map(card => card.dataset.orderId),
      count: document.querySelector('[data-pending-count]').textContent,
      alertCount: window.alertCount
    };
  });
  assert.deepEqual(result.ids, ['3', '4']);
  assert.equal(result.count, '2');
  assert.equal(result.alertCount, 1);
  await page.close();
});

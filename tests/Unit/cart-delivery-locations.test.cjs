const { test, after } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('@playwright/test');

let browser;
after(async () => { if (browser) await browser.close(); });

async function openCart(locations) {
  browser ||= await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <select id="nh-cart-location-select"></select>
    <button id="nh-cart-location-remove"></button><button id="nh-cart-location-refresh"></button>
    <button id="nh-cart-verify-location-btn"></button><button id="nh-cart-location-edit"></button><p id="nh-cart-location-message"></p>
    <input id="nh-cart-address-string"><input id="nh-cart-lat"><input id="nh-cart-lon">
    <input id="nh-cart-notes-input">
  `);
  await page.addScriptTag({ path: path.resolve('html', 'js', 'jquery-2.1.1.min.js') });
  await page.evaluate((initial) => {
    window.state = { locations: initial, ready: true, busy: false };
    window.NHCart = { updates: 0, updateUI() { this.updates++; } };
    window.confirm = () => true;
    window.CustomerLocationManager = {
      getState: () => window.state,
      openAdd: () => { window.opened = true; },
      openEdit: (index) => { window.edited = index; },
      refresh: () => { window.refreshed = true; },
      remove: (index) => {
        window.removed = index;
        window.state.locations = window.state.locations.filter((_, i) => i !== index);
        $(document).trigger('customerLocationsChanged', [{ locations: window.state.locations, operation: 'remove', index }]);
      }
    };
  }, locations);
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'cart-delivery-locations.js') });
  await page.waitForFunction(() => window.NHCart.updates > 0);
  return page;
}

const locations = [
  { address: 'First', latitude: '40', longitude: '-85', delivery_notes: 'Front' },
  { address: 'Second', latitude: '41', longitude: '-86', delivery_notes: 'Side' },
  { address: 'Incomplete', latitude: '', longitude: '' }
];

test('selecting addresses updates checkout fields and rejects incomplete locations', async () => {
  const page = await openCart(locations);
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'multiTenantShoppingCart.js') });
  await page.evaluate(() => {
    const toggle = document.createElement('input');
    toggle.type = 'checkbox';
    toggle.id = 'nh-cart-delivery-toggle';
    toggle.checked = true;
    document.body.appendChild(toggle);
    window.testCart = Object.create(ShoppingCart.prototype);
    window.testCart.merchant = { id: 1, delivery_max_distance: 1000 };
    window.testCart.cart = { items: { one: { merchant_id: 1, merchant_lat: 40, merchant_lon: -85, unit_price: 10, quantity: 1 } } };
  });
  assert.equal(await page.inputValue('#nh-cart-address-string'), 'First');
  assert.equal(await page.inputValue('#nh-cart-notes-input'), 'Front');
  const firstFee = await page.evaluate(() => window.testCart.getTotals().deliveryFee);
  await page.selectOption('#nh-cart-location-select', '1');
  await page.click('#nh-cart-location-edit');
  assert.equal(await page.evaluate(() => window.edited), 1);
  assert.equal(await page.inputValue('#nh-cart-address-string'), 'Second');
  assert.equal(await page.inputValue('#nh-cart-lat'), '41');
  assert.equal(await page.inputValue('#nh-cart-lon'), '-86');
  assert.equal(await page.inputValue('#nh-cart-notes-input'), 'Side');
  assert.notEqual(await page.evaluate(() => window.testCart.getTotals().deliveryFee), firstFee);
  await page.selectOption('#nh-cart-location-select', '2');
  assert.equal(await page.inputValue('#nh-cart-address-string'), '');
  assert.equal(await page.inputValue('#nh-cart-lat'), '');
  assert.equal(await page.isEnabled('#nh-cart-location-edit'), true);
  assert.match(await page.textContent('#nh-cart-location-message'), /needs a valid/);
  await page.selectOption('#nh-cart-location-select', '');
  assert.equal(await page.isDisabled('#nh-cart-location-edit'), true);
  assert.ok(await page.evaluate(() => NHCart.updates >= 3));
  await page.close();
});

test('editing a cart location moves the pin and saves the selected record', async () => {
  browser ||= await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <select id="nh-cart-location-select"></select>
    <button id="nh-cart-location-remove"></button><button id="nh-cart-location-refresh"></button>
    <button id="nh-cart-verify-location-btn"></button><button id="nh-cart-location-edit"></button><p id="nh-cart-location-message"></p>
    <input id="nh-cart-address-string"><input id="nh-cart-lat"><input id="nh-cart-lon">
    <input id="nh-cart-notes-input">
    <div id="customer-location-modal">
      <h5 id="customer-location-title"></h5><input id="customer-location-address">
      <button id="customer-location-search-button"></button><div id="customer-location-results"></div>
      <div id="customer-location-map"></div><p id="customer-location-coordinates"></p>
      <textarea id="customer-location-notes"></textarea><p id="customer-location-error"></p>
      <button id="customer-location-save"></button>
    </div>
  `);
  await page.addScriptTag({ path: path.resolve('html', 'js', 'jquery-2.1.1.min.js') });
  await page.evaluate((initial) => {
    window.NHCart = { updateUI() {} };
    window.M = { Modal: { getInstance: () => ({ open() {}, close() {} }) } };
    window.testLocations = initial;
    window.mb = { ajax(options) {
      if (options.url.includes('get_customer_delivery_locations')) {
        options.success({ success: true, locations: window.testLocations, version: 'v1' });
      } else if (options.url.includes('reverse_geocode_proxy')) {
        if (window.deferReverse) window.reverseRequest = options;
        else options.success({ display_name: 'Dragged address' });
      } else if (options.url.includes('geocode_proxy')) {
        window.searchQuery = options.data.q;
        options.success([{ display_name: 'Found address', lat: '42', lon: '-87' }]);
      } else if (options.url.includes('update_customer_delivery_locations')) {
        window.savedRequest = JSON.parse(options.data);
        window.testLocations[window.savedRequest.index] = {
          ...window.testLocations[window.savedRequest.index], ...window.savedRequest.location
        };
        options.success({ success: true, locations: window.testLocations, version: 'v2' });
      }
      if (options.complete) options.complete({ status: 200 });
    } };
    const map = {
      layers: new Set(), setView(coords) { this.center = coords; return this; },
      on() {}, invalidateSize() {}, hasLayer(layer) { return this.layers.has(layer); },
      removeLayer(layer) { this.layers.delete(layer); }
    };
    window.L = {
      map: () => map,
      tileLayer: () => ({ addTo() {} }),
      marker(coords, options) {
        window.testMarker = {
          coords, options, handlers: {},
          addTo(target) { target.layers.add(this); return this; },
          on(event, handler) { this.handlers[event] = handler; },
          setLatLng(next) { this.coords = next; },
          getLatLng() { return { lat: this.coords[0], lng: this.coords[1] }; }
        };
        return window.testMarker;
      }
    };
  }, locations.map((location, index) => ({ ...location, extra: index })));
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'customer-settings-locations.js') });
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'cart-delivery-locations.js') });
  await page.waitForFunction(() => CustomerLocationManager.getState().ready && $('#nh-cart-location-select option').length === 4);
  await page.selectOption('#nh-cart-location-select', '1');
  await page.click('#nh-cart-location-edit');
  await page.waitForFunction(() => window.testMarker);
  assert.equal(await page.textContent('#customer-location-title'), 'Edit delivery location');
  assert.equal(await page.inputValue('#customer-location-address'), 'Second');
  assert.deepEqual(await page.evaluate(() => testMarker.coords), [41, -86]);
  assert.equal(await page.evaluate(() => testMarker.options.draggable), true);
  await page.evaluate(() => {
    testMarker.setLatLng([41.1, -86.1]);
    testMarker.handlers.dragend();
  });
  assert.equal(await page.inputValue('#customer-location-address'), 'Dragged address');
  assert.match(await page.textContent('#customer-location-coordinates'), /41\.100000.*-86\.100000/);
  await page.evaluate(() => {
    window.deferReverse = true;
    testMarker.setLatLng([41.2, -86.2]);
    testMarker.handlers.dragend();
  });
  await page.fill('#customer-location-address', 'Search for a new address');
  await page.evaluate(() => window.reverseRequest.success({ display_name: 'Stale address' }));
  assert.equal(await page.inputValue('#customer-location-address'), 'Search for a new address');
  await page.click('#customer-location-search-button');
  assert.equal(await page.evaluate(() => window.searchQuery), 'Search for a new address');
  await page.click('#customer-location-results button');
  assert.deepEqual(await page.evaluate(() => testMarker.coords), [42, -87]);
  await page.click('#customer-location-save');
  assert.deepEqual(await page.evaluate(() => window.savedRequest), {
    operation: 'edit', version: 'v1', index: 1,
    location: { address: 'Found address', latitude: '42.000000', longitude: '-87.000000', delivery_notes: 'Side' }
  });
  assert.equal(await page.inputValue('#nh-cart-location-select'), '1');
  assert.equal(await page.inputValue('#nh-cart-address-string'), 'Found address');
  assert.equal(await page.inputValue('#nh-cart-lat'), '42.000000');
  assert.equal(await page.evaluate(() => window.testLocations[1].extra), 1);
  await page.close();
});

test('delivery summary validates the selected address against the active merchant on load and changes', async () => {
  browser ||= await chromium.launch({ headless: true });
  const page = await browser.newPage();
  await page.setContent(`
    <select id="nh-cart-location-select"></select>
    <button id="nh-cart-location-remove"></button><button id="nh-cart-location-refresh"></button>
    <button id="nh-cart-verify-location-btn"></button><p id="nh-cart-location-message"></p>
    <input id="nh-cart-address-string"><input id="nh-cart-lat"><input id="nh-cart-lon">
    <input id="nh-cart-notes-input"><input type="checkbox" id="nh-cart-delivery-toggle">
    <div id="nh-cart-delivery-summary-box">
      Delivering To: <span id="nh-summary-address-text"></span><span id="nh-summary-coords-text"></span>
      <div id="nh-summary-distance-message"></div>
    </div>
    <span class="nh-cart-delivery-distance-mi"></span><span class="nh-cart-delivery-fee"></span>
  `);
  await page.addScriptTag({ path: path.resolve('html', 'js', 'jquery-2.1.1.min.js') });
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'multiTenantShoppingCart.js') });
  await page.evaluate(() => {
    $.fx.off = true;
    const latForMiles = miles => String(miles / 3958.8 * 180 / Math.PI);
    window.state = {
      ready: true, busy: false,
      locations: [
        { address: 'Nearby <b>home</b>', latitude: latForMiles(2), longitude: '0' },
        { address: 'Just outside', latitude: latForMiles(7.004), longitude: '0' },
        { address: 'No pin', latitude: '  ', longitude: '0' }
      ]
    };
    window.CustomerLocationManager = {
      getState: () => window.state,
      openAdd() {}, remove() {}, refresh() {}
    };
    window.NHCart = Object.create(ShoppingCart.prototype);
    NHCart.merchant = { id: 1, latitude: '0', longitude: '0', delivery_max_distance: 7 };
    NHCart.cart = { items: {
      current: { merchant_id: 1, merchant_lat: 0, merchant_lon: 0, unit_price: 10, quantity: 1 },
      other: { merchant_id: 2, merchant_lat: 50, merchant_lon: 50, unit_price: 10, quantity: 1 }
    } };
    NHCart.deliveryDisabled = false;
  });
  await page.addScriptTag({ path: path.resolve('html', 'apps', 'neighborhub', 'js', 'cart-delivery-locations.js') });
  await page.waitForFunction(() => $('#nh-summary-address-text').text() !== '');
  assert.equal(await page.textContent('#nh-summary-address-text'), 'Nearby <b>home</b>');
  assert.equal(await page.locator('#nh-summary-address-text b').count(), 0);
  assert.equal(await page.evaluate(() => NHCart.getDeliveryLocationStatus().state), 'eligible');
  assert.equal(await page.textContent('#nh-summary-distance-message'), '');
  await page.check('#nh-cart-delivery-toggle');
  await page.evaluate(() => NHCart.updateUI());
  assert.match(await page.textContent('.nh-cart-delivery-distance-mi'), /2\.00 mi/);
  await page.selectOption('#nh-cart-location-select', '1');
  assert.equal(await page.textContent('#nh-summary-address-text'), 'Just outside');
  assert.match(await page.textContent('#nh-summary-distance-message'), /outside the 7 mile/);
  assert.equal(await page.evaluate(() => NHCart.getDeliveryLocationStatus().state), 'out_of_range');
  assert.equal(await page.locator('.nh-cart-delivery-fee').isVisible(), false);
  await page.evaluate(() => {
    NHCart.merchant.delivery_max_distance = NHCart.getDeliveryLocationStatus().distance;
    NHCart.updateUI();
  });
  assert.equal(await page.evaluate(() => NHCart.getDeliveryLocationStatus().state), 'eligible');
  assert.equal(await page.textContent('#nh-summary-distance-message'), '');
  await page.selectOption('#nh-cart-location-select', '2');
  assert.equal(await page.locator('#nh-cart-delivery-summary-box').isVisible(), false);
  await page.evaluate(() => {
    window.state.locations.unshift({ address: 'New address', latitude: '0', longitude: '0' });
    $(document).trigger('customerLocationsChanged', [{ locations: window.state.locations, operation: 'add', index: null }]);
  });
  assert.equal(await page.textContent('#nh-summary-address-text'), 'New address');
  assert.equal(await page.evaluate(() => NHCart.getDeliveryLocationStatus().state), 'eligible');
  await page.evaluate(() => {
    window.state.locations.shift();
    $(document).trigger('customerLocationsChanged', [{ locations: window.state.locations, operation: 'remove', index: 0 }]);
  });
  assert.equal(await page.textContent('#nh-summary-address-text'), 'Nearby <b>home</b>');
  await page.evaluate(() => {
    NHCart.merchant.latitude = null;
    NHCart.merchant.longitude = null;
    NHCart.updateUI();
  });
  assert.equal(await page.evaluate(() => NHCart.getDeliveryLocationStatus().state), 'eligible');
  await page.evaluate(() => {
    NHCart.cart.items.current.merchant_lat = null;
    NHCart.updateUI();
  });
  assert.equal(await page.evaluate(() => NHCart.getDeliveryLocationStatus().state), 'unavailable');
  assert.match(await page.textContent('#nh-summary-distance-message'), /Unable to validate/);
  await page.close();
});

test('removing and adding addresses updates the selection without losing other order notes', async () => {
  const page = await openCart(locations);
  await page.selectOption('#nh-cart-location-select', '1');
  await page.fill('#nh-cart-notes-input', 'Order-specific note');
  await page.evaluate(() => {
    window.state.locations = window.state.locations.slice(1);
    $(document).trigger('customerLocationsChanged', [{ locations: window.state.locations, operation: 'remove', index: 0 }]);
  });
  assert.equal(await page.inputValue('#nh-cart-location-select'), '0');
  assert.equal(await page.inputValue('#nh-cart-notes-input'), 'Order-specific note');
  await page.click('#nh-cart-location-remove');
  assert.equal(await page.evaluate(() => window.removed), 0);
  assert.equal(await page.inputValue('#nh-cart-address-string'), '');
  await page.evaluate(() => {
    const added = { address: 'New', latitude: '0', longitude: '0', delivery_notes: 'New note' };
    window.state.locations = [added, ...window.state.locations];
    $(document).trigger('customerLocationsChanged', [{ locations: window.state.locations, operation: 'add', index: null }]);
    NHCart.verifyLocation();
  });
  assert.equal(await page.inputValue('#nh-cart-address-string'), 'New');
  assert.equal(await page.inputValue('#nh-cart-lat'), '0');
  assert.equal(await page.inputValue('#nh-cart-notes-input'), 'New note');
  assert.equal(await page.evaluate(() => window.opened), true);
  await page.close();
});

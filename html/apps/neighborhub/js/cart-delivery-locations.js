$(document).ready(function () {
  const $select = $('#nh-cart-location-select');
  if (!$select.length) return;

  const $remove = $('#nh-cart-location-remove');
  const $refresh = $('#nh-cart-location-refresh');
  const $add = $('#nh-cart-verify-location-btn');
  const $edit = $('#nh-cart-location-edit');
  const $message = $('#nh-cart-location-message');
  const manager = window.CustomerLocationManager;
  if (!manager) {
    $add.prop('disabled', true);
    $edit.prop('disabled', true);
    $refresh.prop('disabled', true);
    $message.addClass('red-text').text('Saved addresses could not be loaded. Please reload the page.');
    return;
  }

  let locations = [];
  let selected = null;
  let loaded = false;

  function usable(location) {
    if (!location || typeof location !== 'object' || Array.isArray(location)
      || typeof location.address !== 'string' || !location.address.trim()) return false;
    const lat = location.latitude;
    const lng = location.longitude;
    return (typeof lat === 'string' || typeof lat === 'number') && String(lat).trim() !== ''
      && (typeof lng === 'string' || typeof lng === 'number') && String(lng).trim() !== ''
      && Number.isFinite(Number(lat)) && Number.isFinite(Number(lng))
      && Number(lat) >= -90 && Number(lat) <= 90 && Number(lng) >= -180 && Number(lng) <= 180;
  }

  function applySelection() {
    const location = selected === null ? null : locations[selected];
    const valid = usable(location);
    $('#nh-cart-address-string').val(valid ? location.address : '');
    $('#nh-cart-lat').val(valid ? String(location.latitude) : '');
    $('#nh-cart-lon').val(valid ? String(location.longitude) : '');
    $('#nh-cart-notes-input').val(valid && typeof location.delivery_notes === 'string' ? location.delivery_notes : '');
    if (location && !valid) {
      $message.addClass('red-text').text('This address needs a valid address and map pin. Edit or remove it.');
    } else {
      $message.removeClass('red-text').text('');
    }
    if (window.NHCart) NHCart.updateUI();
  }

  function updateControls() {
    const state = manager.getState();
    const disabled = state.busy || !state.ready;
    $select.prop('disabled', disabled);
    $add.prop('disabled', disabled);
    $refresh.prop('disabled', state.busy);
    $remove.prop('disabled', disabled || selected === null);
    const location = selected === null ? null : locations[selected];
    $edit.prop('disabled', disabled || !location || typeof location !== 'object' || Array.isArray(location));
  }

  function updateLocations(change) {
    const previous = selected === null ? null : locations[selected];
    const wasLoaded = loaded;
    locations = change.locations;
    loaded = true;
    let next = null;
    let apply = true;

    if (change.operation === 'add') {
      next = locations.length ? 0 : null;
    } else if (change.operation === 'remove' && selected !== null) {
      if (change.index === selected) {
        next = locations.length && usable(locations[0]) ? 0 : null;
      } else {
        next = selected > change.index ? selected - 1 : selected;
        apply = false;
      }
    } else if (change.operation === 'edit' && selected === change.index) {
      next = selected;
    } else if (previous !== null) {
      const previousJson = JSON.stringify(previous);
      const index = locations.findIndex(function (location) { return JSON.stringify(location) === previousJson; });
      if (index !== -1) {
        next = index;
        apply = false;
      }
    } else if (!wasLoaded && locations.length && usable(locations[0])) {
      next = 0;
    }

    selected = next;
    $select.empty().append($('<option>').val('').text('Choose a delivery address'));
    locations.forEach(function (location, index) {
      const address = location && typeof location.address === 'string' && location.address.trim()
        ? location.address : 'Location without an address';
      $select.append($('<option>').val(String(index)).text(address + (index === 0 ? ' (default)' : '') + (!usable(location) ? ' (needs a pin)' : '')));
    });
    $select.val(selected === null ? '' : String(selected));
    if (apply) applySelection();
    updateControls();
  }

  $select.on('change', function () {
    selected = this.value === '' ? null : Number(this.value);
    applySelection();
    updateControls();
  });
  $remove.on('click', function () {
    if (selected !== null && confirm('Remove this saved delivery address?')) manager.remove(selected);
  });
  $edit.on('click', function () { if (selected !== null) manager.openEdit(selected); });
  $refresh.on('click', function () { manager.refresh(); });
  NHCart.verifyLocation = function () { manager.openAdd(); };

  $(document).on('customerLocationsChanged', function (event, change) { updateLocations(change); });
  $(document).on('customerLocationsBusy', function () { updateControls(); });
  $(document).on('customerLocationsMessage', function (event, text, isError) {
    $message.toggleClass('red-text', isError).text(text);
  });
  const state = manager.getState();
  if (state.ready) updateLocations({ locations: state.locations, operation: 'load' });
  updateControls();
});

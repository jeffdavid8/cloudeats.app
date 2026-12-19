$(document).ready(function () {
  const modalElement = document.getElementById('customer-location-modal');
  if (!modalElement) return;

  const $message = $('#customer-locations-message');
  const $error = $('#customer-location-error');
  const $list = $('#customer-locations-list');
  const $add = $('#customer-location-add');
  const $save = $('#customer-location-save');
  let locations = [];
  let version = null;
  let editing = null;
  let map = null;
  let marker = null;
  let coordinates = null;
  let lookupSequence = 0;
  let editorSequence = 0;
  let saving = false;

  const modal = M.Modal.getInstance(modalElement) || M.Modal.init(modalElement);

  function showMessage(text, isError) {
    $message.toggleClass('red-text', !!isError).text(text);
    $(document).trigger('customerLocationsMessage', [text, !!isError]);
  }

  function setBusy(busy) {
    saving = busy;
    $add.prop('disabled', busy || !version);
    $('#customer-locations-refresh').prop('disabled', busy);
    $save.prop('disabled', busy);
    $list.find('button').prop('disabled', busy);
    $(document).trigger('customerLocationsBusy', [busy, !!version]);
  }

  function render() {
    $list.empty();
    if (!locations.length) {
      $list.append($('<p>').text('No saved delivery locations.'));
      return;
    }
    locations.forEach(function (location, index) {
      const valid = location && typeof location === 'object' && !Array.isArray(location);
      const $item = $('<div>').addClass('customer-location');
      const address = valid && typeof location.address === 'string' && location.address.trim()
        ? location.address : 'Location without an address';
      $item.append($('<strong>').text(address + (index === 0 ? ' (default)' : '')));
      if (valid && typeof location.delivery_notes === 'string' && location.delivery_notes) {
        $item.append($('<p>').text(location.delivery_notes));
      }
      const $actions = $('<div>').addClass('customer-location-actions');
      if (valid) $actions.append($('<button type="button" class="btn-flat waves-effect">').text('Edit').on('click', function () { openEditor(index); }));
      if (index !== 0 && valid && typeof location.address === 'string' && location.address.trim()
        && validCoordinates(location.latitude, location.longitude)) {
        $actions.append($('<button type="button" class="btn-flat waves-effect">').text('Use as default').on('click', function () { change('default', index); }));
      }
      $actions.append($('<button type="button" class="btn-flat waves-effect">').text('Remove').on('click', function () {
        if (confirm('Remove this delivery location?')) change('remove', index);
      }));
      $item.append($actions);
      $list.append($item);
    });
  }

  function loadLocations(message) {
    setBusy(true);
    showMessage('Loading delivery locations...', false);
    mb.ajax({
      type: 'GET',
      url: '/?api=neighborhub&action=get_customer_delivery_locations',
      dataType: 'json',
      statusCode: { 401: function () {} },
      success: function (response) {
        if (!response.success || !Array.isArray(response.locations) || typeof response.version !== 'string') {
          version = null;
          showMessage(response.error || 'Could not load delivery locations.', true);
          return;
        }
        locations = response.locations;
        version = response.version;
        render();
        $(document).trigger('customerLocationsChanged', [{ locations: locations, operation: 'load' }]);
        showMessage(message || '', !!message);
      },
      error: function (xhr) {
        version = null;
        $list.empty();
        showMessage(xhr.responseJSON && xhr.responseJSON.error || 'Could not load delivery locations. Try refreshing.', true);
      },
      complete: function () { setBusy(false); }
    });
  }

  function change(operation, index, location) {
    if (saving || !version) return;
    const data = { operation: operation, version: version };
    if (index !== null) data.index = index;
    if (location) data.location = location;
    setBusy(true);
    showMessage('', false);
    $error.text('');
    mb.ajax({
      type: 'POST',
      url: '/?api=neighborhub&action=update_customer_delivery_locations',
      data: JSON.stringify(data),
      dataType: 'json',
      statusCode: { 401: function () {} },
      success: function (response) {
        if (!response.success || !Array.isArray(response.locations) || typeof response.version !== 'string') {
          const text = response.error || 'Could not save your delivery locations.';
          if (location) $error.text(text); else showMessage(text, true);
          return;
        }
        locations = response.locations;
        version = response.version;
        render();
        $(document).trigger('customerLocationsChanged', [{ locations: locations, operation: operation, index: index }]);
        if (location) modal.close();
        showMessage('Delivery locations saved.', false);
      },
      error: function (xhr) {
        const text = xhr.responseJSON && xhr.responseJSON.error || 'Could not save your delivery locations.';
        if (xhr.status === 409) {
          modal.close();
          loadLocations(text);
        } else if (location) {
          $error.text(text);
        } else {
          showMessage(text, true);
        }
      },
      complete: function (xhr) {
        if (xhr.status !== 409) setBusy(false);
      }
    });
  }

  function validCoordinates(lat, lng) {
    return (typeof lat === 'string' || typeof lat === 'number') && String(lat).trim() !== ''
      && (typeof lng === 'string' || typeof lng === 'number') && String(lng).trim() !== ''
      && Number.isFinite(Number(lat)) && Number.isFinite(Number(lng))
      && Number(lat) >= -90 && Number(lat) <= 90 && Number(lng) >= -180 && Number(lng) <= 180;
  }

  function placePin(lat, lng) {
    coordinates = { lat: Number(lat), lng: Number(lng) };
    if (!marker) {
      marker = L.marker([coordinates.lat, coordinates.lng], { draggable: true }).addTo(map);
      marker.on('dragend', function () {
        const position = marker.getLatLng();
        pinAndLookup(position.lat, position.lng);
      });
    } else {
      marker.setLatLng([coordinates.lat, coordinates.lng]);
      if (!map.hasLayer(marker)) marker.addTo(map);
    }
    $('#customer-location-coordinates').text('Pin: ' + coordinates.lat.toFixed(6) + ', ' + coordinates.lng.toFixed(6));
  }

  function pinAndLookup(lat, lng) {
    const sequence = ++lookupSequence;
    placePin(lat, lng);
    $('#customer-location-results').empty();
    $error.text('Looking up the selected pin...');
    mb.ajax({
      type: 'GET',
      url: '/?api=neighborhub&action=reverse_geocode_proxy',
      data: { lat: lat, lng: lng },
      dataType: 'json',
      success: function (response) {
        if (sequence !== lookupSequence) return;
        if (response && response.display_name) {
          $('#customer-location-address').val(response.display_name);
          $error.text('');
        } else {
          $error.text('Address lookup returned no result. Enter the delivery address manually.');
        }
      },
      error: function () {
        if (sequence === lookupSequence) $error.text('Address lookup failed. Enter the delivery address manually.');
      }
    });
  }

  function openEditor(index) {
    if (saving) return;
    editing = index;
    coordinates = null;
    ++lookupSequence;
    const currentEditor = ++editorSequence;
    const location = index === null ? {} : locations[index];
    $('#customer-location-title').text(index === null ? 'Add delivery location' : 'Edit delivery location');
    $('#customer-location-results').empty();
    $('#customer-location-address').val(typeof location.address === 'string' ? location.address : '');
    $('#customer-location-notes').val(typeof location.delivery_notes === 'string' ? location.delivery_notes : '');
    $('#customer-location-coordinates').text('No pin selected.');
    $error.text('');
    modal.open();
    setTimeout(function () {
      if (currentEditor !== editorSequence) return;
      if (typeof L === 'undefined') {
        $error.text('The map could not be loaded. Please reload the page and try again.');
        return;
      }
      if (!map) {
        map = L.map('customer-location-map').setView([39.768507, -86.158047], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
        map.on('click', function (event) { pinAndLookup(event.latlng.lat, event.latlng.lng); });
      }
      map.invalidateSize();
      if (marker && map.hasLayer(marker)) map.removeLayer(marker);
      if (validCoordinates(location.latitude, location.longitude)) {
        placePin(location.latitude, location.longitude);
        map.setView([coordinates.lat, coordinates.lng], 16);
      } else {
        map.setView([39.768507, -86.158047], 5);
      }
    }, 250);
  }

  $('#customer-location-search-button').on('click', function () {
    const query = $('#customer-location-address').val().trim();
    const sequence = ++lookupSequence;
    const $results = $('#customer-location-results').empty();
    if (Array.from(query).length < 3 || Array.from(query).length > 160) {
      $error.text('Enter 3 to 160 characters to search for an address.');
      return;
    }
    if (!map) {
      $error.text('The map is not ready. Please wait or reload the page.');
      return;
    }
    $error.text('Searching for addresses...');
    mb.ajax({
      type: 'GET',
      url: '/?api=neighborhub&action=geocode_proxy',
      data: { q: query },
      dataType: 'json',
      success: function (response) {
        if (sequence !== lookupSequence) return;
        if (!Array.isArray(response) || !response.length) {
          $error.text('No addresses found. Try a different search or place a pin on the map.');
          return;
        }
        $error.text('Select an address from the results.');
        response.forEach(function (result) {
          if (!result || typeof result.display_name !== 'string' || !validCoordinates(result.lat, result.lon)) return;
          $results.append($('<button type="button" class="btn-flat waves-effect">').text(result.display_name).on('click', function () {
            ++lookupSequence;
            placePin(result.lat, result.lon);
            map.setView([Number(result.lat), Number(result.lon)], 16);
            $('#customer-location-address').val(result.display_name);
            $results.empty();
            $error.text('');
          }));
        });
        if (!$results.children().length) $error.text('No usable addresses found. Try a different search or place a pin on the map.');
      },
      error: function () {
        if (sequence === lookupSequence) $error.text('Address search failed. Try again or place a pin on the map.');
      }
    });
  });

  $('#customer-location-address').on('input', function () {
    ++lookupSequence;
    $('#customer-location-results').empty();
    $error.text('');
  }).on('keydown', function (event) {
    if (event.key === 'Enter') {
      event.preventDefault();
      $('#customer-location-search-button').trigger('click');
    }
  });
  $save.on('click', function () {
    const address = $('#customer-location-address').val().trim();
    if (!address || !coordinates) {
      $error.text('Enter a delivery address and place a pin on the map.');
      return;
    }
    change(editing === null ? 'add' : 'edit', editing, {
      address: address,
      latitude: coordinates.lat.toFixed(6),
      longitude: coordinates.lng.toFixed(6),
      delivery_notes: $('#customer-location-notes').val().trim()
    });
  });
  $add.on('click', function () { openEditor(null); });
  $('#customer-locations-refresh').on('click', function () { loadLocations(); });
  window.CustomerLocationManager = {
    getState: function () { return { locations: locations, ready: !!version, busy: saving }; },
    openAdd: function () { if (!saving && version) openEditor(null); },
    openEdit: function (index) {
      const location = locations[index];
      if (!saving && version && Number.isInteger(index) && location && typeof location === 'object' && !Array.isArray(location)) openEditor(index);
    },
    remove: function (index) { change('remove', index); },
    refresh: function () { if (!saving) loadLocations(); }
  };
  loadLocations();
});

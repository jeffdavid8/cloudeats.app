<?
if (!defined('MB_RUNNING')) exit;
if ($this->get('customer_location_modal_rendered', false)) return;
$this->set('customer_location_modal_rendered', true);
?>
<style>
  .customer-location { border-bottom: 1px solid #888; padding: 1rem 0; overflow-wrap: anywhere; }
  .customer-location-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
  #customer-location-map { height: 280px; width: 100%; }
  #customer-location-modal .input-field label { position: static; transform: none; display: block; }
  #customer-location-results button { display: block; width: 100%; text-align: left; height: auto; white-space: normal; }
</style>
<div id="customer-location-modal" class="modal mb-modal-fixed" role="dialog" aria-labelledby="customer-location-title">
  <div class="modal-content">
    <h5 id="customer-location-title">Delivery location</h5>
    <p>Enter an address and find it on the map, or click or drag the pin to fine-tune its position. Address search uses Photon; map tiles and reverse lookup use OpenStreetMap.</p>
    <div class="input-field">
      <label for="customer-location-address">Delivery address</label>
      <input id="customer-location-address" type="text" maxlength="1000">
      <button type="button" id="customer-location-search-button" class="btn waves-effect">Find on map</button>
    </div>
    <div id="customer-location-results"></div>
    <div id="customer-location-map" aria-label="Delivery location map"></div>
    <p id="customer-location-coordinates">No pin selected.</p>
    <div class="input-field">
      <label for="customer-location-notes">Delivery notes</label>
      <textarea id="customer-location-notes" class="materialize-textarea" maxlength="5000"></textarea>
    </div>
    <p id="customer-location-error" class="red-text" role="alert"></p>
  </div>
  <div class="modal-footer">
    <button type="button" class="modal-close btn-flat">Cancel</button>
    <button type="button" id="customer-location-save" class="btn waves-effect waves-light">Save location</button>
  </div>
</div>
<script src="/apps/neighborhub/js/customer-settings-locations.js?v=<?= (int)filemtime(__DIR__ . '/../../../js/customer-settings-locations.js') ?>"></script>

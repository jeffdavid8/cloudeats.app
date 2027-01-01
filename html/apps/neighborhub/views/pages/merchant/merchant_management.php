<?php
if (!defined('MB_RUNNING')) exit;
$merchantStaffRole = strtolower((string)($_SESSION['user']['merchant_staff_role'] ?? ''));
$canManageSandboxMode = !empty($_SESSION['user']['is_admin']) || $merchantStaffRole === 'owner' || $merchantStaffRole === 'admin';
$merchantWithGallery = Merchant::getMerchantWithGallery((int)$merchant_id, 'object');
$merchantGallery = $merchantWithGallery && is_array($merchantWithGallery->gallery ?? null) ? $merchantWithGallery->gallery : [];
$storeHours = $merchant['store_hours'] ?? [];
if (is_string($storeHours)) {
  $storeHours = json_decode($storeHours, true) ?: [];
}
if (!isset($storeHours['weekly']) || !is_array($storeHours['weekly'])) {
  $storeHours = ['weekly' => []];
}
/**
 * Generic Merchant Products Catalog & Spotlight Storefront
 * @var Object $customer
 * @var Object $merchant
 * @var array $products
 * @var int $merchant_id
 */

?>

<link rel="stylesheet" href="/apps/neighborhub/css/merchant-image-picker.css">
<style>
  :root {
    --primary: #4f46e5;
    --primary-hover: #4338ca;
    --border: #e5e7eb;
    --danger: #ef4444;
    --success: #10b981;
  }

  h1 {
    margin-bottom: 1.5rem;
    font-size: 1.75rem;
  }

  textarea {
    min-height: 100px;
  }

  .tab-content {
    height: auto !important;
    min-height: auto !important;
    overflow: visible !important;
    display: none;
    padding: 2rem 0;
  }

  .tab-content.active {
    display: block !important;
  }

  .tabs .tab a {
    color: #6b7280;
    transition: color 0.2s ease-in-out;
  }

  .tabs .tab a:hover,
  .tabs .tab a.active {
    color: var(--primary) !important;
  }

  .tabs .indicator {
    background-color: var(--primary) !important;
  }

  .form-group {
    margin-bottom: 1.25rem;
  }

  .flex-end-row {
    display: flex;
    gap: 1rem;
    align-items: flex-end;
    margin-bottom: 2rem;
  }

  #merchant-data-transfer .modal-content {
    width: min(100%, 800px);
  }

  #merchant-data-transfer .merchant-data-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }
</style>
<nav class="clean-nav breadcrumb-nav">
  <div class="">
    <div class="col s12">
      <a href="?&view=merchant&merchant_id=<?= $merchant_id ?>&p=dashboard" class="breadcrumb">Store Dashboard</a>
      <a href="#!" class="breadcrumb">Store Management</a>
    </div>
  </div>
</nav>

<div class="" style="margin-top: 2rem; margin-bottom: 5rem;">
  <input type="hidden" id="merchant_id" value="<?php echo $merchant_id; ?>">

  <h1>Store Management
    <span class="right" style="margin-bottom: 1rem;">
      <a href="/?app=neighborhub&view=admin&p=dashboard&merchant_id=<?= $merchant_id ?>"
        class="btn-small btn-flat waves-effect blue-text"
        title="Admin Dashboard"
        style="padding: 0 8px; margin-right: 5px;">
        <i class="fas fa-user-shield"></i></a>

      <? render('components/admin/merchant_action_buttons.php', array('merchant' => $merchant)); ?>
    </span>
  </h1>
  <div class="row">
    <div class="col s12">
      <ul class="tabs">
        <li class="tab col s3"><a class="active" href="#settings-tab">Store Settings</a></li>
        <li class="tab col s3"><a href="#storefront-tab">Storefront Designer</a></li>
        <li class="tab col s3"><a href="#staff-tab">Staff Roster</a></li>
        <li class="tab col s3"><a href="#assets-tab">Assets</a></li>
      </ul>
    </div>
  </div>

  <div class="container">
    <!-- 1. SETTINGS TAB (Populated from DB) -->
    <div id="settings-tab" class="tab-content active">
      <section aria-labelledby="merchant-data-section-heading">
        <h1 id="merchant-data-section-heading">Data</h1>
        <button type="button" class="btn waves-effect waves-light" id="merchant-data-open">Import / Export Data</button>
        <a href="/?app=neighborhub&p=reports&view=merchant&merchant_id=<?= (int)$merchant_id ?>" class="btn waves-effect waves-light teal">
          <i class="material-icons left">assessment</i> Reports &amp; Exports
        </a>
      </section>

      <form id="settings-form">
        <h1>Store Settings</h1>
        <?php
        $imagePicker = ['id' => 'merchant-profile-image', 'label' => 'Store profile image', 'fallback_label' => 'Keep current profile image', 'fallback_url' => $merchant['image_url'] ?? '', 'gallery' => $merchantGallery];
        include __DIR__ . '/../../components/merchant_image_picker.php';
        ?>
        <div id="merchant-profile-image-status" role="status"></div>
        <div class="form-group">
          <label for="business_name">Business Name</label>
          <input type="text" id="business_name" required value="<?php echo htmlspecialchars($merchant['business_name'] ?? ''); ?>">
        </div>
        <div class="form-group">
          <label for="description">Business Description</label>
          <textarea id="description" placeholder="Describe your business..."><?php echo htmlspecialchars($merchant['description'] ?? ''); ?></textarea>
        </div>
        <div class="form-group">
          <label for="store_hours">Store Hours</label>
          <div class="store-hours-editor" data-store-hours-editor data-textarea="store_hours">
            <textarea id="store_hours" required><?php echo htmlspecialchars(json_encode($storeHours, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></textarea>
          </div>
        </div>
        <div class="form-group">
          <label for="address">Address</label>
          <input type="text" id="address" value="<?php echo htmlspecialchars($merchant['address'] ?? ''); ?>">
        </div>
        <div class="form-group">
          <label for="city">City</label>
          <input type="text" id="city" value="<?php echo htmlspecialchars($merchant['city'] ?? ''); ?>">
        </div>
        <div class="form-group">
          <label for="state">State</label>
          <select id="state" name="state">
            <option value="">Select State</option>
            <?php
            $states = [
              'AL' => 'Alabama',
              'AK' => 'Alaska',
              'AZ' => 'Arizona',
              'AR' => 'Arkansas',
              'CA' => 'California',
              'CO' => 'Colorado',
              'CT' => 'Connecticut',
              'DE' => 'Delaware',
              'FL' => 'Florida',
              'GA' => 'Georgia',
              'HI' => 'Hawaii',
              'ID' => 'Idaho',
              'IL' => 'Illinois',
              'IN' => 'Indiana',
              'IA' => 'Iowa',
              'KS' => 'Kansas',
              'KY' => 'Kentucky',
              'LA' => 'Louisiana',
              'ME' => 'Maine',
              'MD' => 'Maryland',
              'MA' => 'Massachusetts',
              'MI' => 'Michigan',
              'MN' => 'Minnesota',
              'MS' => 'Mississippi',
              'MO' => 'Missouri',
              'MT' => 'Montana',
              'NE' => 'Nebraska',
              'NV' => 'Nevada',
              'NH' => 'New Hampshire',
              'NJ' => 'New Jersey',
              'NM' => 'New Mexico',
            ];
            foreach ($states as $code => $name) {
              echo "<option value=\"$code\"" . ($merchant['state'] === $code ? " selected" : "") . ">$name</option>";
            }
            ?>
          </select>
        </div>

        <div class="form-group col s12">
          <label for="zip-code">Zip Code *</label>
          <input
            type="text"
            id="zip-code"
            name="zip_code"
            placeholder="12345"
            value="<?php echo htmlspecialchars($merchant['zip_code']); ?>"
            required />
        </div>

        <div class="form-group">
          <label for="delivery_assignment_mode">Delivery Assignment Mode</label>
          <select id="delivery_assignment_mode">
            <option value="auto" <?php echo ($merchant['delivery_assignment_mode'] ?? '') === 'auto' ? 'selected' : ''; ?>>Auto</option>
            <option value="manual" <?php echo ($merchant['delivery_assignment_mode'] ?? '') === 'manual' ? 'selected' : ''; ?>>Manual</option>
            <option value="disabled" <?php echo ($merchant['delivery_assignment_mode'] ?? '') === 'disabled' ? 'selected' : ''; ?>>Disabled</option>
          </select>
        </div>

        <div class="form-group col s12">
          <label for="delivery_max_distance">Delivery Distance Threshold</label>
          <input
            type="text"
            id="delivery-max-distance"
            name="delivery_max_distance"
            placeholder="7"
            value="<?php echo htmlspecialchars($merchant['delivery_max_distance']); ?>"
            required />
        </div>

        <div class="form-group">
          <label for="status">Profile Operational Status</label>
          <select id="status">
            <option value="active" <?php echo ($merchant['status'] ?? '') === 'active' ? 'selected' : ''; ?>>Active</option>
            <option value="online" <?php echo ($merchant['status'] ?? '') === 'online' ? 'selected' : ''; ?>>Online</option>
            <option value="offline" <?php echo ($merchant['status'] ?? '') === 'offline' ? 'selected' : ''; ?>>Offline</option>
            <option value="paused" <?php echo ($merchant['status'] ?? '') === 'paused' ? 'selected' : ''; ?>>Paused</option>
          </select>
        </div>
        <div class="form-group">
          <label for="order_accept_timeout_minutes">Auto-cancel unaccepted orders after (minutes)</label>
          <input
            type="number"
            id="order_accept_timeout_minutes"
            min="0"
            max="<?= Merchant::MAX_ORDER_ACCEPT_TIMEOUT_MINUTES ?>"
            step="1"
            value="<?= Merchant::getOrderAcceptTimeoutMinutes($merchant) ?>" />
          <p class="grey-text text-darken-1">
            Orders still waiting on this dashboard after this long are cancelled automatically while the dashboard is open. Scheduled orders are never auto-cancelled. Use 0 to turn this off.
          </p>
        </div>
        <?php if ($canManageSandboxMode): ?>
          <div class="form-group">
            <label>
              <input
                type="checkbox"
                id="sandbox_mode"
                class="filled-in"
                <?php echo !empty($merchant['sandbox_mode']) ? 'checked' : ''; ?>>
              <span>Sandbox mode</span>
            </label>
            <p class="grey-text text-darken-1">
              Orders will skip Stripe and follow normal fulfillment. The checkout total still includes a simulated processing fee, but no payment is collected.
            </p>
          </div>
        <?php endif; ?>
        <button onclick="saveSettings(event)" class="btn waves-effect waves-light">Save Configuration</button>
      </form>
    </div>

    <div id="storefront-tab" class="tab-content">
      <p>
        <a class="btn blue waves-effect waves-light" href="?view=merchant&merchant_id=<?= (int)$merchant_id ?>&p=storefront_editor">
          Open visual storefront editor
        </a>
      </p>
      <form id="storefront-designer-form">
        <div class="form-group">
          <label for="storefront-theme">Theme</label>
          <select id="storefront-theme">
            <option value="default">Default</option>
            <option value="pizza-king">Nova One</option>
            <option value="bakery">Bakery</option>
            <option value="diner">Diner</option>
            <option value="star-trek">Nebula UI</option>
            <option value="titan-ds">Titan DS</option>
          </select>
        </div>
        <div class="form-group">
          <label for="storefront-layout">Hero Layout</label>
          <select id="storefront-layout">
            <option value="hero-centered">Centered hero</option>
            <option value="hero-full">Full hero</option>
            <option value="hero-split">Split hero</option>
            <option value="hero-minimal">Minimal hero</option>
          </select>
        </div>
        <div class="form-group">
          <label for="storefront-logo-style">Logo style</label>
          <select id="storefront-logo-style">
            <option value="default">Default (existing style)</option>
            <option value="original">Original / transparent</option>
            <option value="circle">Circle</option>
            <option value="rectangle">Rectangle</option>
          </select>
        </div>
        <div class="form-group">
          <label for="storefront-primary-color">Primary color</label>
          <input type="color" id="storefront-primary-color" value="#4f46e5">
        </div>
        <div class="form-group">
          <label>Visible sections</label>
          <p><label><input type="checkbox" class="filled-in storefront-visibility" data-key="search" checked><span>Product search</span></label></p>
          <p><label><input type="checkbox" class="filled-in storefront-visibility" data-key="contact" checked><span>Contact information</span></label></p>
          <p><label><input type="checkbox" class="filled-in storefront-visibility" data-key="categories" checked><span>Menu categories</span></label></p>
          <p><label><input type="checkbox" class="filled-in storefront-visibility" data-key="operational_status" checked><span>Open/closed status</span></label></p>
        </div>
        <div class="form-group">
          <label>Promotional blocks</label>
          <div id="storefront-blocks"></div>
          <div style="display:flex; gap:8px; align-items:flex-end; flex-wrap:wrap;">
            <div style="min-width:220px; flex:1;">
              <label for="storefront-block-type">Block type</label>
              <select id="storefront-block-type">
                <option value="announcement">Announcement</option>
                <option value="featured_product">Featured product</option>
                <option value="image_text">Image and text</option>
                <option value="call_to_action">Call to action</option>
                <option value="store_information">Store information</option>
              </select>
            </div>
            <button type="button" class="btn-small btn-flat" id="storefront-add-block">Add block</button>
          </div>
        </div>
        <button type="button" class="btn waves-effect waves-light" id="storefront-save-draft">Save Draft</button>
        <button type="button" class="btn blue waves-effect waves-light" id="storefront-preview">Preview Draft</button>
        <button type="button" class="btn green waves-effect waves-light" id="storefront-publish">Publish</button>
        <button type="button" class="btn-flat waves-effect" id="storefront-revert">Revert Draft</button>
        <p class="grey-text text-darken-1">Changes remain private until published. Promotional blocks use predefined, accessible layouts.</p>
      </form>
    </div>

    <!-- 2. STAFF TAB (Populated from DB) -->
    <div id="staff-tab" class="tab-content">
      <h3>Add Team Member</h3>
      <form id="add-staff-form" onsubmit="addStaff(event)" class="flex-end-row">
        <div class="form-group" style="flex: 2; margin: 0;">
          <label for="target_email">Employee Email Address</label>
          <input type="email" id="target_email" required placeholder="e.g. employee@example.com">
        </div>
        <div class="form-group" style="flex: 1; margin: 0;">
          <label for="staff_role">System Role</label>
          <select id="staff_role">
            <option value="staff">Staff Member</option>
            <option value="delivery">Delivery Driver</option>
            <option value="screen">Screen Admin</option>
            <option value="owner">Co-Owner</option>
          </select>
        </div>
        <button class="btn waves-effect waves-light">Link Member</button>
      </form>
      <p class="grey-text text-darken-1">The Delivery Driver staff role does not create a courier profile. A platform administrator must provision that separately.</p>

      <h3>Active Team Roster</h3>
      <table class="striped responded">
        <thead>
          <tr>
            <th>Name / Email</th>
            <th>Role</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="staff-table-body">
          <?php if (empty($staff_roster)): ?>
            <tr id="no-staff-row">
              <td colspan="3" class="center-align grey-text">No linked team members found.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($staff_roster as $row): ?>
              <tr id="staff-row-<?php echo (int)$row['id']; ?>">
                <td>
                  <strong><?php echo htmlspecialchars($row['username'] ?: 'Unnamed User'); ?></strong><br>
                  <span class="grey-text text-darken-1" style="font-size: 0.85rem;"><?php echo htmlspecialchars($row['email']); ?></span>
                </td>
                <td>
                  <span style="background: #e0e7ff; color: var(--primary); padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.8rem; font-weight: 600;">
                    <?php echo htmlspecialchars($row['staff_role']); ?>
                  </span>
                </td>
                <td>
                  <button class="btn btn-danger waves-effect waves-light" style="padding: 0 0.8rem; font-size: 0.85rem;" onclick="removeStaff(<?php echo (int)$row['id']; ?>)">
                    Remove
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div id="assets-tab" class="tab-content">
      <?php
      $asset_merchant_id = (int)$merchant_id;
      include __DIR__ . '/../../components/merchant_asset_manager.php';
      ?>
    </div>
  </div>
</div>

<section id="merchant-data-transfer" class="modal mb-modal-fixed" role="dialog" aria-modal="true" aria-labelledby="merchant-data-heading">
  <div class="modal-content">
    <h1 id="merchant-data-heading">Import / Export Data</h1>
    <p>Select the sections to export or import. Only merchant owners and platform administrators can transfer data.</p>
    <p><label><input type="checkbox" class="filled-in merchant-data-section" value="general" checked><span>General store information</span></label></p>
    <p><label><input type="checkbox" class="filled-in merchant-data-section" value="storefront" checked><span>Storefront designer draft and images</span></label></p>
    <p><label><input type="checkbox" class="filled-in merchant-data-section" value="menu" checked><span>Products, menus and categories</span></label></p>
    <p>General information includes hours, location and delivery settings. Payment settings, credentials, sandbox mode, staff, customers and orders are not transferred. Custom product metadata is included; review it for sensitive information before sharing. Image URLs remain shared with the source environment.</p>
    <button type="button" class="btn teal" id="merchant-data-export">Download selected data</button>
    <div class="form-group" style="margin-top: 1.5rem;">
      <label for="merchant-data-file">Import a merchant JSON file</label>
      <input type="file" id="merchant-data-file" accept=".json,application/json">
    </div>
    <p>Download a backup first. Importing menus replaces menu assignments and marks existing products unavailable, while preserving them for order history. Storefront changes are saved as a draft and must be published separately.</p>
    <p>A storefront featuring a product requires menu data in the same import. Existing published featured products must be removed before replacing menus.</p>
    <div class="merchant-data-actions">
      <button type="button" class="btn blue" id="merchant-data-preview">Preview import</button>
      <button type="button" class="btn red" id="merchant-data-import" disabled>Confirm import</button>
    </div>
    <div id="merchant-data-status" role="status" aria-live="polite"></div>
    <div id="merchant-data-summary"></div>
  </div>
  <div class="modal-footer">
    <button type="button" class="modal-close btn-flat">Close</button>
  </div>
</section>

<!-- Keep your existing JavaScript block from earlier down here unchanged -->
<script src="/apps/neighborhub/js/store-hours-editor.js"></script>
<script src="/apps/neighborhub/js/merchant-image-picker.js"></script>
<script src="/apps/neighborhub/js/merchant-data-transfer.js" defer></script>
<script>
  const merchantId = document.getElementById('merchant_id').value;
  const canManageSandboxMode = <?php echo $canManageSandboxMode ? 'true' : 'false'; ?>;
  let merchantImagePicker;

  document.addEventListener('DOMContentLoaded', function() {
    M.FormSelect.init(document.querySelectorAll('select'));
    merchantImagePicker = new MerchantImagePicker(document.querySelector('#settings-form [data-image-picker]'), {
      merchantId: merchantId,
      onStatus: function(message, error) {
        const status = document.getElementById('merchant-profile-image-status');
        status.textContent = message;
        status.className = error ? 'red-text' : 'green-text';
      },
      onUpload: function(image, picker) {
        picker.addImage(image);
      }
    });
    var instances = M.Tabs.init(document.querySelectorAll('.tabs'), {
      swipeable: false
    });

    document.getElementById('storefront-preview').addEventListener('click', function() {
      const previewUrl = window.location.origin + '/?app=neighborhub&view=customer&p=merchant_products&merchant_id=' +
        encodeURIComponent(merchantId) + '&preview=1';
      window.open(previewUrl, '_blank', 'noopener');
    });

    // Make sure populated Materialize labels don't visually overlap prefilled text inputs
    M.updateTextFields();
    loadStorefrontConfiguration();
  });

  let storefrontConfiguration = null;

  function loadStorefrontConfiguration() {
    loading(4);
    mb.ajax({
      url: '?api=neighborhub&action=get_merchant_storefront&merchant_id=' + encodeURIComponent(merchantId),
      method: 'GET',
      success: function(res) {
        storefrontConfiguration = res.configuration || {};
        renderStorefrontConfiguration();
      },
      error: function(err) {
        M.toast({
          html: err.message || 'Unable to load storefront configuration.',
          classes: 'red'
        });
      },
      complete: function() {
        loading(0);
      }
    });
  }

  function renderStorefrontConfiguration() {
    const config = storefrontConfiguration || {};
    document.getElementById('storefront-theme').value = config.theme || 'default';
    document.getElementById('storefront-layout').value = config.layout || 'hero-centered';
    document.getElementById('storefront-logo-style').value = config.logo_style || 'default';
    document.getElementById('storefront-primary-color').value = (config.colors && config.colors.primary) || '#4f46e5';
    document.querySelectorAll('.storefront-visibility').forEach(function(input) {
      input.checked = !config.visibility || config.visibility[input.dataset.key] !== false;
    });
    renderStorefrontBlocks();
    M.FormSelect.init(document.querySelectorAll('#storefront-tab select'));
  }

  function renderStorefrontBlocks() {
    const wrapper = document.getElementById('storefront-blocks');
    wrapper.innerHTML = '';
    (storefrontConfiguration.blocks || []).forEach(function(block, index) {
      const row = document.createElement('div');
      row.className = 'form-group';
      row.style = 'display:flex; align-items:center; gap:8px;';
      const label = document.createElement('span');
      label.textContent = block.type.replace(/_/g, ' ');
      label.style.fontWeight = '600';
      const fields = document.createElement('div');
      fields.style = 'display:grid; gap:6px; flex:2;';
      const content = block.content || {};
      if (block.type === 'announcement' || block.type === 'image_text') {
        fields.appendChild(storefrontTextInput('Title', content.title || '', function(value) {
          block.content = Object.assign({}, block.content, {
            title: value
          });
        }));
        fields.appendChild(storefrontTextInput('Text', content.text || '', function(value) {
          block.content = Object.assign({}, block.content, {
            text: value
          });
        }));
        if (block.type === 'image_text') {
          fields.appendChild(storefrontTextInput('Gallery image ID', content.image_id || '', function(value) {
            block.content = Object.assign({}, block.content, {
              image_id: value ? Number(value) : null
            });
          }));
        }
      } else if (block.type === 'call_to_action') {
        fields.appendChild(storefrontTextInput('Label', content.label || '', function(value) {
          block.content = Object.assign({}, block.content, {
            label: value
          });
        }));
        fields.appendChild(storefrontTextInput('Link', content.url || '', function(value) {
          block.content = Object.assign({}, block.content, {
            url: value
          });
        }));
      } else if (block.type === 'featured_product') {
        fields.appendChild(storefrontTextInput('Product ID', content.product_id || '', function(value) {
          block.content = Object.assign({}, block.content, {
            product_id: value ? Number(value) : null
          });
        }));
      }
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'btn-small red waves-effect';
      remove.textContent = 'Remove';
      remove.addEventListener('click', function() {
        storefrontConfiguration.blocks.splice(index, 1);
        renderStorefrontBlocks();
      });
      row.append(label, fields, remove);
      wrapper.appendChild(row);
    });
  }

  function storefrontTextInput(labelText, value, onChange) {
    const wrapper = document.createElement('label');
    wrapper.style = 'font-size:.85rem; color:#4b5563;';
    const label = document.createElement('span');
    label.textContent = labelText;
    const input = document.createElement('input');
    input.type = labelText === 'Text' ? 'text' : 'text';
    input.value = value;
    input.addEventListener('input', function() {
      onChange(input.value);
    });
    wrapper.append(label, input);
    return wrapper;
  }

  function collectStorefrontConfiguration() {
    const config = storefrontConfiguration || {};
    config.theme = document.getElementById('storefront-theme').value;
    config.layout = document.getElementById('storefront-layout').value;
    config.logo_style = document.getElementById('storefront-logo-style').value;
    config.colors = Object.assign({}, config.colors, {
      primary: document.getElementById('storefront-primary-color').value
    });
    config.visibility = Object.assign({}, config.visibility);
    document.querySelectorAll('.storefront-visibility').forEach(function(input) {
      config.visibility[input.dataset.key] = input.checked;
    });
    config.blocks = Array.isArray(config.blocks) ? config.blocks : [];
    return config;
  }

  document.getElementById('storefront-add-block').addEventListener('click', function() {
    const type = document.getElementById('storefront-block-type').value;
    storefrontConfiguration = storefrontConfiguration || {};
    storefrontConfiguration.blocks = storefrontConfiguration.blocks || [];
    storefrontConfiguration.blocks.push({
      type: type,
      content: {}
    });
    renderStorefrontBlocks();
  });

  document.getElementById('storefront-save-draft').addEventListener('click', function() {
    saveStorefrontDraft(false);
  });

  document.getElementById('storefront-publish').addEventListener('click', function() {
    saveStorefrontDraft(true);
  });

  document.getElementById('storefront-revert').addEventListener('click', function() {
    loading(4);
    mb.ajax({
      url: '?api=neighborhub&action=revert_merchant_storefront',
      method: 'POST',
      data: JSON.stringify({
        merchant_id: merchantId
      }),
      success: function(res) {
        M.toast({
          html: res.message || 'Draft reverted.',
          classes: 'green'
        });
        loadStorefrontConfiguration();
      },
      error: function(err) {
        M.toast({
          html: err.message || 'Unable to revert draft.',
          classes: 'red'
        });
      },
      complete: function() {
        loading(0);
      }
    });
  });

  function saveStorefrontDraft(publish) {
    const config = collectStorefrontConfiguration();
    loading(4);
    mb.ajax({
      url: '?api=neighborhub&action=save_merchant_storefront_draft',
      method: 'POST',
      data: JSON.stringify({
        merchant_id: merchantId,
        configuration: config
      }),
      success: function(res) {
        storefrontConfiguration = res.configuration || config;
        if (!publish) {
          M.toast({
            html: res.message || 'Storefront draft saved.',
            classes: 'green'
          });
          return;
        }
        mb.ajax({
          url: '?api=neighborhub&action=publish_merchant_storefront',
          method: 'POST',
          data: JSON.stringify({
            merchant_id: merchantId
          }),
          success: function(publishResponse) {
            M.toast({
              html: publishResponse.message || 'Storefront published.',
              classes: 'green'
            });
          },
          error: function(err) {
            M.toast({
              html: err.message || 'Unable to publish storefront.',
              classes: 'red'
            });
          }
        });
      },
      error: function(err) {
        M.toast({
          html: err.message || 'Unable to save storefront draft.',
          classes: 'red'
        });
      },
      complete: function() {
        loading(0);
      }
    });
  }

  function saveSettings(e) {
    e.preventDefault();
    e.stopPropagation();
    if (merchantImagePicker.uploading) {
      document.getElementById('merchant-profile-image-status').textContent = 'Wait for the image upload to finish before saving.';
      document.getElementById('merchant-profile-image-status').className = 'red-text';
      return;
    }
    let storeHours;
    try {
      storeHours = JSON.parse(document.getElementById('store_hours').value);
    } catch (error) {
      M.toast({
        html: 'Store hours must be valid JSON.',
        classes: 'red'
      });
      return;
    }
    const profileSelect = document.getElementById('merchant-profile-image');
    const selectedProfileId = profileSelect.value;
    const selectedProfileUrl = profileSelect.selectedOptions[0].dataset.imageUrl;
    loading(4);
    mb.ajax({
      url: '?api=neighborhub&action=update_merchant_settings',
      method: 'POST',
      data: JSON.stringify({
        merchant_id: merchantId,
        profile_image_id: selectedProfileId || undefined,
        business_name: document.getElementById('business_name').value,
        description: document.getElementById('description').value,
        store_hours: storeHours,
        address: document.getElementById('address').value,
        city: document.getElementById('city').value,
        state: document.getElementById('state').value,
        zip_code: document.getElementById('zip-code').value,
        delivery_max_distance: document.getElementById('delivery-max-distance').value,
        delivery_assignment_mode: document.getElementById('delivery_assignment_mode').value,
        status: document.getElementById('status').value,
        order_accept_timeout_minutes: document.getElementById('order_accept_timeout_minutes').value,
        sandbox_mode: canManageSandboxMode ? document.getElementById('sandbox_mode').checked : undefined
      }),
      success: function(res) {
        if (selectedProfileId) {
          profileSelect.options[0].dataset.imageUrl = selectedProfileUrl;
          if (profileSelect.value === selectedProfileId) profileSelect.value = '';
          merchantImagePicker.refresh();
        }
        M.toast({
          html: res.message || 'Configuration saved!',
          classes: 'green'
        });
      },
      error: function(err) {
        M.toast({
          html: err.message || 'Failed to save settings.',
          classes: 'red'
        });
      },
      complete: function() {
        loading(0);
      }
    });
  }

  function addStaff(e) {
    e.preventDefault();
    mb.ajax({
      url: '?api=neighborhub&action=manage_staff_members',
      method: 'POST',
      data: JSON.stringify({
        action: 'manage_staff_members',
        user_id: mb.user.id,
        merchant_id: merchantId,
        staff_action: 'add',
        target_email: document.getElementById('target_email').value.trim(),
        staff_role: document.getElementById('staff_role').value
      }),
      success: function(res) {
        M.toast({
          html: 'Staff member added! Refreshing roster...',
          classes: 'green'
        });
        setTimeout(() => window.location.reload(), 1000); // Fast structural update view fallback
      },
      error: function(err) {
        M.toast({
          html: err.message || 'Error.',
          classes: 'red'
        });
      }
    });
  }

  function removeStaff(relationId) {
    if (!confirm('Are you sure you want to remove this staff role?')) return;
    mb.ajax({
      url: '?api=neighborhub&action=manage_staff_members',
      method: 'POST',
      data: JSON.stringify({
        action: 'manage_staff_members',
        merchant_id: merchantId,
        staff_action: 'remove',
        staff_relation_id: relationId
      }),
      success: function(res) {
        M.toast({
          html: 'Staff role removed.',
          classes: 'green'
        });
        const row = document.getElementById('staff-row-' + relationId);
        if (row) row.remove();
      },
      error: function(err) {
        M.toast({
          html: err.message || 'Error.',
          classes: 'red'
        });
      }
    });
  }
</script>
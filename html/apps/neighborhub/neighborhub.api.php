<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Neighborhub API Router
 * 
 * Transactional API layer for routing incoming requests to model operations.
 * Handles order management, delivery assignments, geolocation tracking,
 * merchant provisioning, user lookup, file uploads, and merchant staff authorization validation.
 * 
 * All responses return HTTP status codes and JSON payloads.
 */
// Set JSON response header
header('Content-Type: application/json; charset=utf-8');

$db = App::getInstance('neighborhub')->db;

$decodedJson = [];

// Transfer requests are limited before their body is decoded.
$transferActions = ['merchant_data_export', 'merchant_data_preview', 'merchant_data_import'];
$transferLimit = 5 * 1024 * 1024;
if (in_array($_GET['action'] ?? null, $transferActions, true)) {
  $input = file_get_contents('php://input', false, null, 0, $transferLimit + 1);
  if ($input === false || strlen($input) > $transferLimit) {
    http_response_code(413);
    exit(json_encode(['success' => false, 'error' => 'The transfer request exceeds the 5 MB limit.']));
  }
} else {
  $input = file_get_contents('php://input');
}

// 3. Only attempt json_decode if data starts with a valid JSON curly bracket
if (!empty($input) && strpos(trim($input), '{') === 0) {
  $parsed = json_decode($input, true);
  if (is_array($parsed)) {
    $decodedJson = $parsed;
  }
}

// 4. Consolidate ALL inputs into a single trusted tracking workspace array.
// This handles standard GET parameters, multipart form data ($request), and raw JSON strings.
$request = array_merge($_GET, $_POST, $decodedJson);

// Log the consolidated tracking array to verify the variables are present
//error_log("Consolidated API Context: " . print_r($request, true));


$action = getenv('HOLODECK_INSTANCE') === '1'
  ? ($_GET['action'] ?? null)
  : ($_REQUEST['action'] ?? $request['action'] ?? null);

if (!$action) {
  http_response_code(400);
  exit(json_encode(array(
    'success' => false,
    'error' => 'Action parameter is required'
  )));
}
// Verify authentication for secure requests
if (!in_array($action, array(
  'search_merchants',
  'merchant_suggestions',
  'track_usage_event',
  'geocode_proxy',
  'reverse_geocode_proxy',
  'create_checkout_session',
  'list_customer_orders',
  'get_order',
  'cancel_order',
  'reorder_items',
  'get_guest_orders',
  'get_courier_location',
  'get_product_builder_view',
  'get_merchant_storefront',
  'get_merchant_operational_status',
  'get_merchant_storefront_draft',
  'save_merchant_storefront_draft',
  'publish_merchant_storefront',
  'revert_merchant_storefront',
  'register_customer',
  'verify_registration',
  'get_unread_notification_count',
  'get_system_state',
))) {
  if (!isset($_SESSION['user']) || empty($_SESSION['user']['id'])) {
    http_response_code(401);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Authentication required'
    )));
  }
}

App::getInstance('neighborhub')->includeClass('assetmanager');
App::getInstance('neighborhub')->includeClass('HubSignalingEngine');
App::getInstance('neighborhub')->includeClass('NotificationService'); // Phase 2: Notifications


// Route to appropriate handler
try {
  switch ($action) {
    case 'register_customer':
      handle_register_customer($request);
      break;
    case 'update_customer_settings':
      handle_update_customer_settings(array_merge($_POST, $decodedJson));
      break;
    case 'get_customer_delivery_locations':
      handle_customer_delivery_locations([], false);
      break;
    case 'update_customer_delivery_locations':
      handle_customer_delivery_locations(array_merge($_POST, $decodedJson), true);
      break;
    case 'verify_registration':
      handle_verify_registration($request);
      break;
    case 'search_merchants':
      handle_search_merchants($request);
      break;
    case 'merchant_suggestions':
      handle_merchant_suggestions($request);
      break;
    case 'track_usage_event':
      handle_track_usage_event($request);
      break;
    case 'geocode_proxy':
      handle_geocode_proxy($request);
      break;
    // Inside neighborhub.api.php or your main endpoint switch
    case 'get_product_builder_view':
      $app = App::getInstance('neighborhub');
      $app->includeModel('product');
      $app->includeModel('menu');
      $productId = $request['product_id'] ?? null;
      $productObj = Product::getProductById($productId, 'object'); // Assuming a single lookup helper exists
      if (
        !$productObj
        || !Menu::productHasActiveMenuAssignment((int)$productObj->id, (int)$productObj->merchant_id)
      ) {
        http_response_code(404);
        exit(json_encode(['success' => false, 'error' => 'Product not found']));
      }
      neighborhub_record_usage_event('product_view', [], null, (int)$productObj->merchant_id);

      // Isolate configuration steps matrix from the product's meta column
      $meta = is_string($productObj->meta) ? json_decode($productObj->meta, true) : $productObj->meta;
      $hasBuilder = false;
      $builder_file = "components/builders/order/default.builder.php";
      if (
        !empty($meta['form_builder'])
        && is_array($meta['form_builder'])
        && (!empty($meta['form_builder']))
        && (!empty($meta['form_builder']['builder_template']))
      ) {
        $builder_file = "components/builders/order/{$meta['form_builder']['builder_template']}.builder.php";
        $hasBuilder = (file_exists($app->app_dir . '/views/' . $builder_file));
      }

      if (!$hasBuilder) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => 'This product does not have a custom builder configuration for ' . $builder_file . '.']));
      }

      $form_builder = ($hasBuilder) ? $meta['form_builder'] : [];
      $steps = $form_builder['steps'] ?? [];

      // Call MediaBrain's render function to build the template string natively
      // Note: We use relative path routing starting inside the app's views folder
      $htmlOutput = $app->render($builder_file, [
        'steps' => $steps,
        'productType' => $productObj->type,
        'productId' => $productId
      ], true);

      exit(json_encode([
        'success' => true,
        'html' => $htmlOutput
      ]));

    case 'get_order':
      handle_get_order($request);
      break;
    case 'get_merchant_storefront':
      handle_get_merchant_storefront($request);
      break;
    case 'merchant_data_export':
    case 'merchant_data_preview':
    case 'merchant_data_import':
      handle_merchant_data_transfer($action, $decodedJson, strlen($input));
      break;
    case 'get_merchant_operational_status':
      handle_get_merchant_operational_status($request);
      break;
    case 'get_merchant_storefront_draft':
      handle_get_merchant_storefront_draft($request);
      break;
    case 'save_merchant_storefront_draft':
      handle_save_merchant_storefront_draft($request);
      break;
    case 'publish_merchant_storefront':
      handle_publish_merchant_storefront($request);
      break;
    case 'revert_merchant_storefront':
      handle_revert_merchant_storefront($request);
      break;

    case 'get_order_ticket':
      // Return print-friendly HTML for a single order ticket
      $app = App::getInstance('neighborhub');
      $app->includeModel('order');

      $orderId = isset($request['order_id']) ? intval($request['order_id']) : 0;
      if (!$orderId) {
        send_json_response(['success' => false, 'error' => 'order_id parameter is required'], 400);
      }

      $order = Order::getOrderById($orderId);
      neighborhub_require_order_role($order, ['admin', 'merchant']);

      // Optionally include merchant context if available
      $merchant = null;
      if (!empty($order['merchant_id']) || !empty($order->merchant_id)) {
        try {
          $app->includeModel('merchant');
          $mid = intval($order['merchant_id'] ?? $order->merchant_id ?? 0);
          if ($mid) {
            $merchant = Merchant::getMerchantById($mid);
          }
        } catch (Exception $e) {
          // ignore merchant fetch failures; not critical for printing
        }
      }

      // Render the print template via the app render helper (views/components/print-receipt.php)
      $htmlOutput = $app->render('components/print-receipt.php', [
        'order' => $order,
        'merchant' => $merchant
      ], true);

      send_json_response(['success' => true, 'html' => $htmlOutput]);
      break;

    case 'accept_terms':
      $app = App::getInstance('neighborhub');
      if (!$app->user || !isset($app->user->id)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'User not authenticated']);
        exit;
      }
      if (!isset($request['accepted']) || $request['accepted'] !== true) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid terms payload']);
        exit;
      }
      $db = $app->db;

      // 3. Update DB Record
      try {
        $now = date('Y-m-d H:i:s');

        // Assuming $db is your PDO instance
        $stmt = $db->prepare("
        UPDATE neighborhub_customers
        SET terms_accepted_at = ?
        WHERE user_id = ?
      ");

        $stmt->execute([
          $now,
          $app->user->id,
        ]);

        echo json_encode([
          'success'     => true,
          'accepted_at' => $now
        ]);
        exit;
      } catch (PDOException $e) {
        // Log error internally
        error_log("Failed to accept terms for customer {$app->user->id}: " . $e->getMessage());

        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database update failed']);
        exit;
      }
      break;

    case 'list_customer_orders':
      handle_list_customer_orders($request);
      break;

    // ============================================================================
    // IN-STORE MERCHANT POINT OF SALE (POS) TICKET SUBMISSION
    // ============================================================================
    case 'quote_pos_order':
      handle_quote_pos_order($request);
      break;

    case 'create_pos_order':
      handle_create_pos_order($request);
      break;

    case 'complete_walk_in':
      handle_complete_walk_in($request);
      break;

    case 'confirm_order':
      handle_confirm_order($request);
      break;

    case 'deny_order':
      handle_deny_order($request);
      break;

    case 'admin_save_courier':
      handle_admin_save_courier($request);
      break;

    case 'get_pending_orders':
      handle_get_pending_orders($request);
      break;

    case 'get_guest_orders':
      handle_get_guest_orders($request);
      break;

    // 🌟 NEW: Get scheduled orders (waiting for merchant to come online)
    case 'get_scheduled_orders':
      handle_get_scheduled_orders($request);
      break;

    // 🌟 NEW: Get customer's scheduled orders (for customer dashboard page)
    case 'get_customer_scheduled_orders':
      handle_get_customer_scheduled_orders($request);
      break;

    // 🌟 NEW: Get scheduled orders status (for polling updates)
    case 'get_scheduled_orders_status':
      handle_get_scheduled_orders_status($request);
      break;

    case 'update_product_availability':
      handle_update_product_availability($request);
      break;

    case 'get_available_jobs':
      handle_get_available_jobs($request);
      break;

    case 'accept_delivery':
      handle_accept_delivery($request);
      break;

    case 'mark_arrived':
      handle_mark_arrived($request);
      break;

    case 'update_location':
      handle_update_location($request);
      break;

    case 'get_courier_location':
      handle_get_courier_location($request);
      break;

    case 'get_admin_live_tracking_metrics':
      get_admin_live_tracking_metrics();
      break;

    case 'complete_delivery':
      handle_complete_delivery($request);
      break;
    case 'upload_delivery_proof':
      handle_upload_delivery_proof($request);
      break;

    case 'get_merchants':
      handle_get_merchants($request);
      break;

    case 'get_merchant_products':
      handle_get_merchant_products($request);
      break;

    case 'get_courier_profile':
      handle_get_courier_profile($request);
      break;
    case 'get_report_data':
      handle_get_report_data($request);
      break;

    case 'lookup_user_by_email':
      handle_lookup_user_by_email($request);
      break;

    case 'submit_merchant_application':
      handle_submit_merchant_application($request);
      break;

    case 'provision_merchant':
      handle_provision_merchant($request);
      break;

    case 'upload_merchant_image':
      handle_merchant_upload_image($request);
      break;
    case 'upload_storefront_asset':
      authenticate_user($request);
      $merchantId = (int)($request['merchant_id'] ?? 0);
      $app = App::getInstance('neighborhub');
      if (!$merchantId || (!$app->user->is_admin && !validateMerchantStaff($_SESSION['user']['id'], $merchantId))) {
        send_json_response(['success' => false, 'error' => 'Unauthorized merchant access.'], 403);
      }
      if (empty($_FILES['asset']['name'])) {
        send_json_response(['success' => false, 'error' => 'An image file is required.'], 400);
      }
      $app->includeModel('merchant');
      $urls = Merchant::uploadGalleryImages($merchantId, $_FILES['asset']);
      if (!$urls) {
        send_json_response(['success' => false, 'error' => 'The storefront image could not be uploaded.'], 400);
      }
      $stmt = $app->db->prepare("SELECT id, image_url FROM neighborhub_images WHERE parent_type = 'merchant' AND parent_id = ? AND image_url = ? ORDER BY id DESC LIMIT 1");
      $stmt->execute([$merchantId, $urls[0]]);
      $image = $stmt->fetch(PDO::FETCH_ASSOC);
      if (!$image) {
        error_log("Uploaded merchant image record not found for merchant " . $merchantId);
        send_json_response(['success' => false, 'error' => 'The uploaded image could not be located.'], 500);
      }
      send_json_response(['success' => true, 'image' => $image]);
      break;
    case 'delete_storefront_asset':
      authenticate_user($request);
      $merchantId = (int)($request['merchant_id'] ?? 0);
      $imageId = (int)($request['image_id'] ?? 0);
      $app = App::getInstance('neighborhub');
      if (!$merchantId || !$imageId || (!$app->user->is_admin && !validateMerchantStaff($_SESSION['user']['id'], $merchantId))) {
        send_json_response(['success' => false, 'error' => 'Unauthorized merchant access.'], 403);
      }
      $app->includeModel('merchantstorefront');
      if (MerchantStorefront::assetIsReferenced($merchantId, $imageId)) {
        send_json_response([
          'success' => true,
          'deleted' => false,
          'message' => 'The previous image was retained because a storefront configuration still references it.'
        ]);
      }
      $app->includeModel('merchant');
      if (!Merchant::deleteGalleryImage($merchantId, $imageId)) {
        send_json_response(['success' => false, 'error' => 'The storefront image could not be deleted.'], 500);
      }
      send_json_response(['success' => true]);
      break;
    case 'delete_merchant_gallery_image':
      authenticate_user($request);
      if (empty(App::getInstance()->user->is_admin)) {
        send_json_response(['success' => false, 'error' => 'Administrator access is required.'], 403);
      }
      $merchantId = (int)($request['merchant_id'] ?? 0);
      $imageId = (int)($request['image_id'] ?? 0);
      if (!$merchantId || !$imageId) {
        send_json_response(['success' => false, 'error' => 'Merchant and image identifiers are required.'], 400);
      }
      App::getInstance('neighborhub')->includeModel('merchant');
      if (!Merchant::deleteGalleryImage($merchantId, $imageId)) {
        send_json_response(['success' => false, 'error' => 'Unable to delete the merchant gallery image.'], 500);
      }
      send_json_response(['success' => true]);
      break;
    case 'update_merchant_settings':
      authenticate_user($request);

      $app = App::getInstance('neighborhub');
      $app->includeModel('merchant');
      $merchant_id = isset($request['merchant_id']) ? intval($request['merchant_id']) : 0;
      $isPlatformAdmin = !empty($app->user->is_admin);

      // Authorization: Validate the user is an owner or staff member with access
      if (!$isPlatformAdmin) {
        ensure_merchant_access($app->user->id, $merchant_id, ['owner', 'staff']);
      }

      // Map fields directly to your table schema
      $update_data = [];

      if (isset($request['business_name']))            $update_data['business_name'] = $request['business_name'];
      if (isset($request['store_hours']))              $update_data['store_hours'] = $request['store_hours'];
      if (isset($request['address']))                  $update_data['address'] = $request['address'];
      if (isset($request['phone']))                    $update_data['phone'] = $request['phone'];
      if (isset($request['website']))                  $update_data['website'] = $request['website'];
      if (isset($request['facebook']))                 $update_data['facebook'] = $request['facebook'];
      if (isset($request['delivery_max_distance']))     $update_data['delivery_max_distance'] = (float)$request['delivery_max_distance'];
      if (array_key_exists('profile_image_id', $request)) {
        $imageId = filter_var($request['profile_image_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($imageId === false) {
          send_json_response(['success' => false, 'message' => 'A valid profile image is required.'], 400);
        }
        $imageStmt = $app->db->prepare("SELECT image_url FROM neighborhub_images WHERE id = ? AND parent_type = 'merchant' AND parent_id = ? LIMIT 1");
        $imageStmt->execute([$imageId, $merchant_id]);
        $imageUrl = $imageStmt->fetchColumn();
        if ($imageUrl === false) {
          send_json_response(['success' => false, 'message' => 'The selected image does not belong to this merchant.'], 400);
        }
        $update_data['image_url'] = $imageUrl;
      }

      // Status validation matching your CHECK constraint ('online', 'offline', 'active', etc.)
      if (isset($request['status'])) {
        $allowed_statuses = ['online', 'offline', 'active', 'paused', 'suspended', 'disabled'];
        if (in_array($request['status'], $allowed_statuses)) {
          $update_data['status'] = $request['status'];
        }
      }

      // Delivery assignment mode matching your CHECK constraint ('auto', 'manual', 'disabled')
      if (isset($request['delivery_assignment_mode'])) {
        $allowed_modes = ['auto', 'manual', 'disabled'];
        if (in_array($request['delivery_assignment_mode'], $allowed_modes)) {
          $update_data['delivery_assignment_mode'] = $request['delivery_assignment_mode'];
        }
      }

      if (array_key_exists('sandbox_mode', $request)) {
        $rawSandboxMode = $request['sandbox_mode'];
        if (!is_bool($rawSandboxMode) && !in_array((string)$rawSandboxMode, ['0', '1'], true)) {
          send_json_response(['success' => false, 'message' => 'Sandbox mode must be enabled or disabled.'], 400);
        }

        if (!$isPlatformAdmin) {
          $roleStmt = $db->prepare(
            "SELECT 1 FROM neighborhub_merchant_users
             WHERE merchant_id = ? AND user_id = ? AND status = 'active' AND staff_role = 'owner' LIMIT 1"
          );
          $roleStmt->execute([$merchant_id, (int)$app->user->id]);
          if (!$roleStmt->fetchColumn()) {
            send_json_response(['success' => false, 'message' => 'Only merchant owners or platform admins can change sandbox mode.'], 403);
          }
        }

        $update_data['sandbox_mode'] = filter_var($rawSandboxMode, FILTER_VALIDATE_BOOLEAN);
      }

      if (array_key_exists('order_accept_timeout_minutes', $request)) {
        $timeout = filter_var($request['order_accept_timeout_minutes'], FILTER_VALIDATE_INT);
        if ($timeout === false || $timeout < 0 || $timeout > Merchant::MAX_ORDER_ACCEPT_TIMEOUT_MINUTES) {
          send_json_response(['success' => false, 'message' => 'Auto-cancel time must be between 0 and ' . Merchant::MAX_ORDER_ACCEPT_TIMEOUT_MINUTES . ' minutes.'], 400);
        }
        $existingMerchant = Merchant::getMerchantById($merchant_id);
        $existingMeta = $existingMerchant->meta ?? null;
        $existingMeta = is_string($existingMeta) ? json_decode($existingMeta, true) : $existingMeta;
        $existingMeta = is_array($existingMeta) ? $existingMeta : [];
        $existingMeta['order_accept_timeout_minutes'] = $timeout;
        $update_data['meta'] = json_encode($existingMeta);
      }

      if (empty($update_data)) {
        send_json_response(['success' => false, 'message' => 'No settings payload provided.'], 400);
      }

      // Call your model's update function
      $result = Merchant::update($merchant_id, $update_data);

      if ($result && $result['success']) {
        send_json_response(['success' => true, 'message' => 'Merchant configurations updated successfully.']);
      } else {
        send_json_response(['success' => false, 'message' => $result['message'] ?? 'Failed to update configurations.'], 400);
      }
      break;

    case 'manage_staff_members':
      authenticate_user($request);

      $merchant_id = intval($request['merchant_id'] ?? 0);
      ensure_merchant_access((int)$_SESSION['user']['id'], $merchant_id, ['owner']);

      $staff_action = $request['staff_action'] ?? '';
      $db = App::getInstance('neighborhub')->db;

      if ($staff_action === 'add') {
        $target_email = trim($request['target_email'] ?? '');
        $staff_role = $request['staff_role'] ?? 'staff';

        if (empty($target_email)) {
          send_json_response(['success' => false, 'message' => 'Please provide a valid email address.'], 400);
        }
        if (!in_array($staff_role, ['owner', 'staff', 'delivery', 'screen'], true)) {
          send_json_response(['success' => false, 'message' => 'Invalid staff role.'], 400);
        }

        // 🔍 Lookup user ID from the main users table by their email address
        // 💡 Adaptation: Adjust the table name ('users') and column name ('email') if your platform names them differently!
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$target_email]);
        $target_user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target_user) {
          send_json_response([
            'success' => false,
            'message' => 'No user account found matching that email address.'
          ], 404); // Throw an explicit feedback code or 404
        }

        $target_user_id = intval($target_user['id']);

        // Check if relationship already exists
        $stmt = $db->prepare("SELECT id FROM neighborhub_merchant_users WHERE merchant_id = ? AND user_id = ? AND staff_role = ? LIMIT 1");
        $stmt->execute([$merchant_id, $target_user_id, $staff_role]);
        if ($stmt->fetch()) {
          send_json_response(['success' => false, 'message' => 'This user is already linked to this merchant with that role.'], 400);
        }

        // Insert new relation record
        $stmt = $db->prepare(
          "INSERT INTO neighborhub_merchant_users (merchant_id, user_id, staff_role, status, created_at, meta) 
             VALUES (?, ?, ?, 'active', NOW(), '{}')"
        );
        try {
          $stmt->execute([$merchant_id, $target_user_id, $staff_role]);
        } catch (PDOException $e) {
          if (($e->errorInfo[1] ?? null) === 1062) {
            $existing = $db->prepare("SELECT id FROM neighborhub_merchant_users WHERE merchant_id = ? AND user_id = ? AND staff_role = ? LIMIT 1");
            $existing->execute([$merchant_id, $target_user_id, $staff_role]);
            if ($existing->fetch()) {
              send_json_response(['success' => false, 'message' => 'This user is already linked to this merchant with that role.'], 409);
            }
          }
          throw $e;
        }

        send_json_response(['success' => true, 'message' => 'Staff member linked successfully.']);
      } elseif ($staff_action === 'remove') {
        $staff_relation_id = intval($request['staff_relation_id'] ?? 0);

        if (!$staff_relation_id) {
          send_json_response(['success' => false, 'message' => 'Missing staff role identification.'], 400);
        }

        $stmt = $db->prepare("DELETE FROM neighborhub_merchant_users WHERE merchant_id = ? AND id = ?");
        $stmt->execute([$merchant_id, $staff_relation_id]);
        if (!$stmt->rowCount()) {
          send_json_response(['success' => false, 'message' => 'Staff role not found for this merchant.'], 404);
        }

        send_json_response(['success' => true, 'message' => 'Staff member unlinked successfully.']);
      } else {
        send_json_response(['success' => false, 'message' => 'Invalid staff action.'], 400);
      }
      break;

    case 'update_merchant_status':
      // Ensure request is a POST
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        exit;
      }

      $merchant_id = isset($request['merchant_id']) ? intval($request['merchant_id']) : 0;
      $status = isset($request['status']) ? trim($request['status']) : '';

      if (!$merchant_id || empty($status)) {
        echo json_encode(['success' => false, 'error' => 'Missing merchant ID or status']);
        exit;
      }

      // Map frontend states to whatever your DB column expects (e.g., 'active'/'inactive' or 1/0)
      // Adjust this query to match your exact column names
      $db = App::getInstance('neighborhub')->db;
      $stmt = $db->prepare("UPDATE neighborhub_merchants SET status = ? WHERE id = ?");

      $updated = $stmt->execute([
        $status,
        $merchant_id
      ]);

      if ($updated) {
        echo json_encode(['success' => true]);
      } else {
        echo json_encode(['success' => false, 'error' => 'Database update failed']);
      }
      exit;

    case 'upload_product_image':
      handle_product_upload_image($request);
      break;

    case 'delete_merchant_image':
      handle_merchant_delete_image($request);
      break;

    case 'create_product':
      handle_create_product($request);
      break;

    case 'get_product':
      handle_get_product($request);
      break;

    case 'update_product':
      handle_update_product($request);
      break;

    case 'delete_product':
      handle_delete_product($request);
      break;

    case 'delete_product_image':
      handle_product_delete_image($request);
      break;

    case 'delete_product_gallery_image':
      handle_delete_product_gallery_image($request);
      break;

    case 'mark_ready_for_pickup':
      handle_mark_ready_for_pickup($request);
      break;

    case 'cancel_order':
      handle_cancel_order($request);
      break;

    case 'calculate_delivery_fee':
      calculate_delivery_fee($request);
      break;

    // ============================================================================
    // SECURE MULTI-TENANT STRIPE CHECKOUT ROUTINE
    // ============================================================================
    case 'create_checkout_session':
      //error_log(print_r($request, true)); 
      // 1. Isolate the transmitted basket object state wrapper
      $app = App::getInstance('neighborhub');
      $recaptchaToken = trim((string)($request['recaptcha_token'] ?? ''));
      if (!empty($app->config['recaptcha_secret_key'])) {
        if ($recaptchaToken === '') {
          send_json_response(['success' => false, 'error' => 'Please complete the checkout anti-abuse check and try again.'], 400);
        }
        try {
          if (!verify_neighborhub_recaptcha($recaptchaToken, $app, 'neighborhub_checkout')) {
            send_json_response(['success' => false, 'error' => 'The checkout anti-abuse check did not pass. Please try again.'], 400);
          }
        } catch (RuntimeException $e) {
          error_log('NeighborHub checkout reCAPTCHA verification error: ' . $e->getMessage());
          send_json_response(['success' => false, 'error' => 'The checkout security check is temporarily unavailable. Please try again.'], 503);
        }
      }
      $app->includeModel('merchant');
      $app->includeModel('customer');
      $app->includeModel('order');
      $app->includeModel('menu');
      $results = array();

      $checkout_return_url = (!empty($request['return_url']))
        ? $request['return_url']
        : config('base_url') . '/?app=neighborhub&view=customer&p=dashboard';
      $checkout_cancel_url = (!empty($request['cancel_url']))
        ? $request['cancel_url']
        : config('base_url') . '/?app=neighborhub&view=customer&p=dashboard';

      $basket = $request['basket'] ?? null;
      if (!$basket || empty($basket['items'])) {
        http_response_code(400);
        exit(json_encode([
          'success' => false,
          'error' => 'Your shopping basket is completely empty.'
        ]));
      }

      $stripe_key = getenv('STRIPE_SECRET_KEY');
      $stripePercent = getenv('STRIPE_FEE_PERCENT');
      $stripePercent = $stripePercent === false ? 0.029 : (float)$stripePercent;
      $stripeFlat = getenv('STRIPE_FEE_FLAT');
      $stripeFlat = $stripeFlat === false ? 0.30 : (float)$stripeFlat;

      $customerId = (isset($_SESSION['customer_id'])) ? $_SESSION['customer_id'] : 0;
      $merchantId = $request['merchant_id'];
      $merchant = Merchant::getMerchantById($merchantId);
      if (!$merchant) {
        send_json_response(['success' => false, 'error' => 'Merchant not found.'], 404);
      }
      
      // 🌟 NEW: Check if merchant is online and if scheduling is available
      $operationalStatus = Merchant::getOperationalStatus($merchant);
      $merchantIsOffline = ($operationalStatus['status'] !== 'open');
      $schedulingPreference = $request['scheduling_preference'] ?? 'asap'; // 'asap' or datetime string
      $scheduledFor = null;
      $scheduledReason = 'merchant_offline';
      
      // If merchant is offline, check if scheduling is allowed
      if ($merchantIsOffline) {
        $canSchedule = Merchant::canScheduleOrders($merchant);
        if (!$canSchedule['allowed']) {
          send_json_response([
            'success' => false,
            'error' => 'This merchant is not currently accepting orders and scheduling is not available. ' . $canSchedule['message']
          ], 409);
        }
        
        // Parse scheduling preference if provided
        // A closed merchant can receive 'asap' orders (scheduled) or future times when it is open
        if (empty($schedulingPreference)) {
          send_json_response([
            'success' => false,
            'error' => 'This merchant is currently closed. Please choose a scheduled time when they are open. ' . $canSchedule['message']
          ], 409);
        }
        
        // 'asap' orders when merchant is offline become scheduled orders
        if ($schedulingPreference === 'asap') {
          $scheduledReason = 'merchant_offline';
          $scheduledFor = null; // Will be set to immediate processing when merchant comes online
        } else {
          // Future time specified - validate it's during merchant's open hours
          try {
            $scheduledFor = new DateTime($schedulingPreference);
          } catch (Exception $e) {
            send_json_response(['success' => false, 'error' => 'Invalid scheduling time provided.'], 400);
          }
          
          // Validate scheduled time
          $nowImmutable = new DateTimeImmutable('now');
          $scheduledImmutable = DateTimeImmutable::createFromMutable($scheduledFor);
          $hoursData = is_array($merchant) ? ($merchant['store_hours'] ?? []) : ($merchant->store_hours ?? []);
          if (!class_exists('VendorHoursChecker')) {
            $app->includeClass('VendorHoursChecker');
          }
          if (
            $scheduledImmutable <= $nowImmutable
            || $scheduledImmutable > $nowImmutable->modify('+7 days')
            || !VendorHoursChecker::isOpen($hoursData, $scheduledImmutable)
          ) {
            send_json_response([
              'success' => false,
              'error' => 'The selected time is not available. Please choose a time when the merchant is open. ' . $canSchedule['message']
            ], 409);
          }
        }
      } else if (!empty($request['scheduling_preference']) && $request['scheduling_preference'] !== 'asap') {
        // Customer chose to schedule even though merchant is online (customer preference)
        $scheduledReason = 'customer_preference';
        try {
          $scheduledFor = new DateTime($schedulingPreference);
        } catch (Exception $e) {
          send_json_response(['success' => false, 'error' => 'Invalid scheduling time provided.'], 400);
        }
      }
      
      $sandboxMode = !empty($merchant->sandbox_mode);
      $merchantItems = [];
      $stripeLineItems = [];
      $platformTotal = 0;
      $deliveryFee = 0;
      $deliveryMi = 0;
      $merchant_coordinates = array();

      try {
        // 2. Loop through selections and reconstruct values directly from DB models
        foreach ($basket['items'] as $itemKey => $itemData) {
          $productId = intval($itemData['product_id'] ?? 0);
          $clientQty = intval($itemData['quantity'] ?? 1);
          $finalUnitPrice = isset($itemData['unit_price']) ? floatval($itemData['unit_price']) : floatval($itemData['base_price']);
          $merchant_coordinates[$merchantId] = array(
            'lat' => $itemData['merchant_lat'],
            'lon' => $itemData['merchant_lon'],
          );

          if ($productId <= 0 || $merchantId <= 0) continue;

          // Pull pristine database snapshot to safeguard pricing calculations
          $stmt = $db->prepare("SELECT name, price, description, type, meta FROM neighborhub_products WHERE id = ?");
          $stmt->execute([$productId]);
          $dbProduct = $stmt->fetch(PDO::FETCH_ASSOC);

          if (!$dbProduct) {
            throw new Exception("Product code ID {$productId} could not be verified in our catalog.");
          }
          if (!Menu::productHasActiveMenuAssignment($productId, (int)$merchantId)) {
            send_json_response([
              'success' => false,
              'error' => "{$dbProduct['name']} is no longer available on this menu. Remove it from your basket or try again after the merchant reactivates it."
            ], 409);
          }

          // Evaluate base price securely from server rows
          $verifiedUnitPrice = floatval($dbProduct['price']);
          $customizerReceiptText = "";

          // If customized, trace selection nodes to append/subtract modifier price adjustments safely
          if (!empty($itemData['customizations']) && is_array($itemData['customizations'])) {
            $dbMeta = is_string($dbProduct['meta']) ? json_decode($dbProduct['meta'], true) : $dbProduct['meta'];
            $dbSteps = $dbMeta['form_builder']['steps'] ?? [];
            $selectionsSummary = [];

            foreach ($dbSteps as $targetStep) {
              $stepId = $targetStep['id'] ?? '';
              $userChoices = $itemData['customizations'][$stepId] ?? [];
              $choicesArray = is_array($userChoices) ? $userChoices : [$userChoices];

              foreach ($targetStep['options'] as $opt) {
                $optName = $opt['name'] ?? '';
                $optPrice = floatval($opt['price'] ?? 0);
                $isIncluded = !empty($opt['included']);
                $isSelected = in_array($optName, $choicesArray, true);

                if ($isSelected) {
                  $selectionsSummary[] = $optName;

                  // If it's a standard extra option, add its price
                  if (!$isIncluded) {
                    $verifiedUnitPrice += $optPrice;
                  }
                } else {
                  // If an INCLUDED option was unchecked by the user, deduct its price!
                  if ($isIncluded) {
                    $verifiedUnitPrice -= $optPrice;
                  }
                }
              }
            }

            if (!empty($selectionsSummary)) {
              $customizerReceiptText = " (" . implode(', ', $selectionsSummary) . ")";
            }
          }

          // Compute total pricing metrics lines
          $lineTotalCost = $verifiedUnitPrice * $clientQty;
          $platformTotal += $lineTotalCost;

          // Group into order items for fulfillment records later
          $merchantItems[] = [
            'product_id' => $productId,
            'name' => $dbProduct['name'],
            'quantity' => $clientQty,
            'price_at_order' => $verifiedUnitPrice,
            'customizations' => $itemData['customizations'] ?? null
          ];

          // 3. Formulate standard parameters expected by the Stripe API
          $stripeLineItems[] = [
            'price_data' => [
              'currency' => 'usd',
              'product_data' => [
                'name' => $dbProduct['name'] . $customizerReceiptText,
              ],
              'unit_amount' => round($verifiedUnitPrice * 100),
            ],
            'quantity' => $clientQty,
          ];
        }

        if ($request['delivery'] && $merchant->delivery_assignment_mode !== 'disabled') {
          foreach ($merchant_coordinates as $coordinate) {
            $deliveryFeeCalc = Order::calculateDeliveryFee($request['delivery_lat'], $request['delivery_lon'], $coordinate['lat'], $coordinate['lon']);
            $deliveryFee += $deliveryFeeCalc['fee'];
            $deliveryMi += $deliveryFeeCalc['distance_mi'];
          }

          // Delivery Fee
          if ($request['delivery']) {
            $stripeLineItems[] = [
              'price_data' => [
                'currency' => 'usd',
                'product_data' => [
                  'name' => 'Delivery (' . round($deliveryMi, 2) . ' mi)',
                ],
                'unit_amount' => round($deliveryFee * 100),
              ],
              'quantity' => 1,
            ];
          }
        }


        // ============================================================================
        // 🌟 REVENUE & FEE ENGINE (Customer Pays: Items + Tax + Delivery + Tips + Processing)
        // ============================================================================

        // 1. Sales Tax (8.25% of subtotal)
        $sales_tax = round($platformTotal * 0.0825, 2);
        $stripeLineItems[] = [
          'price_data' => [
            'currency' => 'usd',
            'product_data' => [
              'name' => 'Sales Tax',
            ],
            'unit_amount' => (int)round($sales_tax * 100),
          ],
          'quantity' => 1,
        ];

        // 2. Extract Tips
        $tips = 0;
        if (!empty($request['totals']['tips'])) {
          $tips = floatval($request['totals']['tips']);
          $stripeLineItems[] = [
            'price_data' => [
              'currency' => 'usd',
              'product_data' => [
                'name' => 'Tips',
              ],
              'unit_amount' => (int)round($tips * 100),
            ],
            'quantity' => 1,
          ];
        }

        // 3. Pre-Processing Customer Total (Subtotal + Delivery + Tips + Tax)
        $totalBeforeProcessing = $platformTotal + $deliveryFee + $tips + $sales_tax;

        // 4. Compute Stripe Processing Fee charged to customer
        $processing_fee = round(($stripeFlat + ($totalBeforeProcessing * $stripePercent)) / (1 - $stripePercent), 2);
        $totalCheckoutAmountWithFees = $totalBeforeProcessing + $processing_fee;

        $stripeLineItems[] = [
          'price_data' => [
            'currency' => 'usd',
            'product_data' => [
              'name' => 'Processing Fee',
            ],
            'unit_amount' => (int)round($processing_fee * 100),
          ],
          'quantity' => 1,
        ];

        // 5. Calculate Platform Fee to deduct from Merchant Payout later
        // Formula: platform_flat_fee + (subtotal * platform_fee_rate)
        $platform_flat = floatval($merchant->platform_flat_fee ?? 0.00);
        $platform_rate = floatval($merchant->platform_fee_rate ?? 0.04);
        $platform_fee = round($platform_flat + ($platformTotal * $platform_rate), 2);

        // Resolve the customer from who is checking out now, never from a stale session id
        $customer = false;
        $checkoutUserId = (int)($app->user->id ?? 0);
        if ($checkoutUserId) {
          $customer = Customer::getCustomerByUserId($checkoutUserId);
        } else {
          // Anonymous checkout may only reuse anonymous (unowned) customer records
          $sessionCustomerId = (int)($_SESSION['customer_id'] ?? 0);
          if ($sessionCustomerId) {
            $candidate = Customer::getCustomerById($sessionCustomerId);
            if ($candidate && empty($candidate->user_id)) {
              $customer = $candidate;
            }
          }
          if (!$customer && !empty($request['customer_phone'])) {
            $candidate = Customer::getCustomerByPhone($request['customer_phone']);
            if ($candidate && empty($candidate->user_id)) {
              $customer = $candidate;
            }
          }
        }
        $customerId = $customer ? $customer->id : 0;

        if (!$customer) {
          $new_customer = array(
            'user_id' => $app->user->id,
            'display_name' => '',
            'phone' => $request['customer_phone'],
            'status' => 'active',
            'delivery_locations' => array(
              array(
                'address' => $request['delivery_address'],
                'latitude' => $request['delivery_lat'],
                'longitude' => $request['delivery_lon'],
                'delivery_notes' => $request['delivery_notes'],
              ),
            ),
          );
          $newCustomerId = Customer::create($new_customer);
          $customer = Customer::getCustomerById($newCustomerId);
          $customerId = $customer->id;
        } else {

          $update = array();
          if (!empty($request['customer_phone'])) {
            $update['phone'] = $request['customer_phone'];
          };

          $delivery_locations = is_array($customer->delivery_locations) ? $customer->delivery_locations : array();
          $found = false;
          foreach ($delivery_locations as &$location) {
            if (strtolower($location['address']) === strtolower($request['delivery_address'])) {
              $found = true;
              $location['latitude'] = $request['delivery_lat'];
              $location['longitude'] = $request['delivery_lon'];
              $location['delivery_notes'] = $request['delivery_notes'];
            }
          }
          if (!$found) {
            array_unshift($delivery_locations, array(
              'address' => $request['delivery_address'],
              'latitude' => $request['delivery_lat'],
              'longitude' => $request['delivery_lon'],
              'delivery_notes' => $request['delivery_notes'],
            ));
          }

          $update['delivery_locations'] = $delivery_locations;
          $results['update_result'] = Customer::update($customer->id, $update);
        }

        $tracking_token = bin2hex(random_bytes(16));

        neighborhub_record_usage_event('checkout_started', [
          'delivery_requested' => !empty($request['delivery']),
        ], null, (int)$merchantId);
        $pendingOrder = [
          'merchant_id'           => $merchantId,
          'customer_id'           => $customerId,
          'merchant_package'      => $merchantItems,
          'merchants_coordinates' => $merchant_coordinates,
          'delivery_requested'        => (int) !empty($request['delivery']),
          'delivery_location'     => array(
            'address' => $request['delivery_address'],
            'lat'     => $request['delivery_lat'],
            'lon'     => $request['delivery_lon'],
            'notes'   => $request['delivery_notes'] ?? $request['notes'] ?? '',
          ),
          'subtotal_amount'       => $platformTotal,
          'delivery_fee'          => $deliveryFee,
          'processing_fee'        => $processing_fee,
          'platform_fee'          => $platform_fee, // Keep this line in the final array!
          'tips'                  => $tips,
          'sales_tax'             => $sales_tax,
          'total_amount'          => round($totalCheckoutAmountWithFees, 2),
          'sandbox_mode'          => $sandboxMode,
          // 🌟 NEW: Scheduling support
          'scheduled_for'         => $scheduledFor ? $scheduledFor->format('Y-m-d H:i:s') : null,
          'scheduled_reason'      => $scheduledReason,
          'merchant_is_offline'   => $merchantIsOffline,
        ];

        if ($sandboxMode) {

          $checkoutUrl = ($app->user) ? '/?app=neighborhub&view=customer&p=dashboard&action=checkout_success&session_key=' . rawurlencode($tracking_token) 
            : '/?app=neighborhub&view=public&p=dashboard&action=checkout_success&session_key=' . rawurlencode($tracking_token);
        } else {
          \Stripe\Stripe::setApiKey($stripe_key);

          $session = \Stripe\Checkout\Session::create([
            'payment_method_types' => ['card'],
            'line_items' => $stripeLineItems,
            'mode' => 'payment',
            'payment_intent_data' => [
              'capture_method' => 'manual',  // 🌟 KEY: Don't capture yet - wait for merchant acceptance
              'setup_future_usage' => 'off_session',  // Allow future off-session charges if needed
            ],
            'success_url' => $checkout_return_url . '&action=checkout_success&session_key=' . $tracking_token,
            'cancel_url' => $checkout_cancel_url . '&action=checkout_cancelled',
            'metadata' => [
              'customer_id' => $customer->id,
              'session_key' => $tracking_token,
              'is_scheduled' => $merchantIsOffline ? 'true' : 'false',  // 🌟 NEW: Track if order is scheduled
            ],
          ]);

          $results['stripe_session'] = $session;
          $checkoutUrl = $session->url;
        }

        $_SESSION[$tracking_token] = $pendingOrder;
        $_SESSION['customer_id'] = $customerId;

        echo json_encode([
          'success' => true,
          'results' => $results,
          'checkout_url' => $checkoutUrl
        ]);
      } catch (Exception $e) {
        neighborhub_record_usage_event(
          'checkout_failed',
          ['failure_category' => 'checkout_processing'],
          null,
          isset($merchantId) ? (int)$merchantId : null
        );
        http_response_code(500);
        echo json_encode([
          'success' => false,
          'error' => $e->getMessage()
        ]);
      }
      break;

    case 'setup_stripe_connect':
      $app = App::getInstance('neighborhub');
      $db = $app->db;
      $userId = $_SESSION['user']['id'];
      $userEmail = $_SESSION['user']['email'] ?? '';

      try {
        $app->includeModel('stripe');

        $stmt = $db->prepare("SELECT stripe_connect_id FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $stripeConnectId = $stmt->fetchColumn();

        if (!$stripeConnectId) {
          $stmtMerchant = $db->prepare("SELECT id FROM neighborhub_merchants WHERE user_id = ?");
          $stmtMerchant->execute([$userId]);
          $roleType = ($stmtMerchant->fetch()) ? 'merchant' : 'driver';

          $stripeConnectId = StripeModel::createExpressAccount($userId, $userEmail, $roleType);

          $updateStmt = $db->prepare("UPDATE users SET stripe_connect_id = ? WHERE id = ?");
          $updateStmt->execute([$stripeConnectId, $userId]);
        }

        $onboardingUrl = StripeModel::getOnboardingLink($stripeConnectId);

        echo json_encode([
          'success' => true,
          'onboarding_url' => $onboardingUrl
        ]);
      } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
          'success' => false,
          'error' => 'Processor Link Failure: ' . $e->getMessage()
        ]);
      }
      break;

    case 'mock_stripe_success_webhook':
      $app = App::getInstance('neighborhub');
      $db = $app->db;
      $app->includeModel('order');
      
      $pendingOrder = $_SESSION['nh_pending_checkout'] ?? null;
      if (!$pendingOrder) {
        die("No active checkout context session was found to process.");
      }

      $db->beginTransaction();
      try {
        $customerId = intval($pendingOrder['customer_id']);

        foreach ($pendingOrder['merchants_package'] as $merchantId => $lineItems) {

          $merchantSubtotal = 0;
          foreach ($lineItems as $item) {
            $merchantSubtotal += ($item['unit_price'] * $item['quantity']);
          }

          // 🌟 NEW: Check if this is a scheduled order
          $isScheduled = !empty($pendingOrder['merchant_is_offline']) && $pendingOrder['merchant_is_offline'];
          
          if ($isScheduled) {
            // 🌟 Use createScheduled() for offline merchant orders
            $newOrderId = Order::createScheduled(
              $customerId,                                                       // $customerId
              intval($merchantId),                                               // $merchantId
              $lineItems,                                                        // $itemsArray
              $merchantSubtotal,                                                 // $subtotal
              floatval($pendingOrder['processing_fee'] ?? 0),                   // $processingFee
              floatval($pendingOrder['platform_fee'] ?? 0),                     // $platformFee
              intval($pendingOrder['delivery_requested'] ?? 0),                 // $deliveryRequested
              floatval($pendingOrder['delivery_fee'] ?? 0),                     // $deliveryFee
              floatval($pendingOrder['tips'] ?? 0),                             // $tips
              floatval($pendingOrder['sales_tax'] ?? 0),                        // $salesTax
              floatval($pendingOrder['total_amount'] ?? 0),                     // $totalAmount
              null,                                                              // $pickupAddress (merchant pickup for now)
              $pendingOrder['delivery_requested'] ? $pendingOrder['delivery_location']['address'] : null,  // $deliveryAddress
              $pendingOrder['delivery_location']['notes'] ?? '',                // $notes
              $pendingOrder['scheduled_for'],                                   // $scheduledFor
              $pendingOrder['scheduled_reason'] ?? 'merchant_offline',          // $scheduledReason
              $_REQUEST['payment_intent_id'] ?? null,                           // $stripePaymentIntentId
              json_encode([                                                      // $meta
                'delivery_location' => $pendingOrder['delivery_location'] ?? null,
                'merchants_coordinates' => $pendingOrder['merchants_coordinates'] ?? null,
              ]),
              intval($pendingOrder['sandbox_mode'] ?? 0)                        // $sandboxMode
            );
          } else {
            // Regular immediate order
            $orderStmt = $db->prepare(
              "INSERT INTO neighborhub_orders (customer_id, merchant_id, total_amount, state) 
                   VALUES (?, ?, ?, 'PENDING_CONFIRMATION')"
            );
            $orderStmt->execute([$customerId, intval($merchantId), $merchantSubtotal]);
            $newOrderId = $db->lastInsertId();

            foreach ($lineItems as $item) {
              $itemStmt = $db->prepare(
                "INSERT INTO neighborhub_order_items (order_id, product_id, quantity, unit_price, customizations) 
                       VALUES (?, ?, ?, ?, ?)"
              );
              $itemStmt->execute([
                intval($newOrderId),
                intval($item['product_id']),
                intval($item['quantity']),
                floatval($item['unit_price']),
                json_encode($item['customizations'])
              ]);
            }
          }
        }

        $db->commit();
        
        // 🔔 Send notification for scheduled orders
        if (!empty($pendingOrder['merchant_is_offline'])) {
          try {
            $app->includeClass('NotificationService');
            NotificationService::notifyMerchantScheduledOrderPlaced($merchantId, $newOrderId, $customerId);
          } catch (Throwable $e) {
            error_log('Failed to send scheduled order notification: ' . $e->getMessage());
            // Don't fail the checkout if notification fails
          }
        }
        
        unset($_SESSION['nh_pending_checkout']);

        echo json_encode([
          'success' => true,
          'redirect' => '?view=customer_orders&checkout_complete=1',
        ]);
      } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['success' => false, 'error' => "Fatal database integrity failure processing split merchant orders: " . $e->getMessage()]);
      }
      break;

    // 🌟 NEW: Promote a scheduled order to pending merchant acceptance (and capture Stripe payment)
    case 'promote_scheduled_order':
      $app = App::getInstance('neighborhub');
      $db = $app->db;
      $app->includeModel('customer');
      $app->includeModel('order');
      
      try {
        $orderId = intval($request['order_id'] ?? 0);
        if (!$orderId) {
          send_json_response(['success' => false, 'error' => 'Order ID is required.'], 400);
        }

        $order = Order::getOrderById($orderId);
        neighborhub_require_order_role($order, ['admin', 'merchant']);

        if ($order['state'] !== 'SCHEDULED_PENDING') {
          send_json_response([
            'success' => false,
            'error' => 'Order is not in SCHEDULED_PENDING state. Current state: ' . $order['state']
          ], 409);
        }

        // Check if we can promote this order
        $canPromote = Order::canPromoteScheduledOrder($orderId);
        if (!$canPromote['can_promote']) {
          send_json_response([
            'success' => false,
            'error' => 'Cannot promote this scheduled order: ' . $canPromote['reason'],
            'details' => $canPromote
          ], 409);
        }

        // 🌟 KEY: Promote from scheduled state to pending merchant acceptance
        // This includes capturing the Stripe payment
        $result = Order::promoteFromScheduled($orderId);
        
        if (!$result['success']) {
          send_json_response([
            'success' => false,
            'error' => 'Failed to promote order: ' . $result['error']
          ], 500);
        }

        send_json_response([
          'success' => true,
          'message' => 'Order promoted successfully and payment captured.',
          'order_id' => $orderId,
          'payment_intent_id' => $result['payment_intent_id'] ?? null,
        ]);

      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'error' => 'Error promoting scheduled order: ' . $e->getMessage()
        ], 500);
      }
      break;

    // 🌟 NEW: Cancel a scheduled order and refund Stripe payment
    case 'cancel_scheduled_order':
      $app = App::getInstance('neighborhub');
      $db = $app->db;
      $app->includeModel('customer');
      $app->includeModel('order');
      $app->includeModel('notification');
      
      try {
        $orderId = intval($request['order_id'] ?? 0);
        if (!$orderId) {
          send_json_response(['success' => false, 'error' => 'Order ID is required.'], 400);
        }

        $reason = $request['reason'] ?? 'No reason provided';

        $order = Order::getOrderById($orderId);
        neighborhub_require_order_role($order, ['admin', 'merchant', 'customer']);

        if ($order['state'] !== 'SCHEDULED_PENDING') {
          send_json_response([
            'success' => false,
            'error' => 'Order is not in SCHEDULED_PENDING state. Current state: ' . $order['state']
          ], 409);
        }

        // 🌟 Cancel the scheduled order and refund payment
        $result = Order::cancelScheduled($orderId, $reason);
        
        if (!$result['success']) {
          send_json_response([
            'success' => false,
            'error' => 'Failed to cancel order: ' . $result['error']
          ], 500);
        }

        send_json_response([
          'success' => true,
          'message' => 'Scheduled order cancelled and payment refunded.',
          'order_id' => $orderId,
          'payment_intent_id' => $result['payment_intent_id'] ?? null,
        ]);

      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'error' => 'Error cancelling scheduled order: ' . $e->getMessage()
        ], 500);
      }
      break;

    case 'rtc_create_channel':
      $sid = HubSignalingEngine::createSession($request['my_role'], $request['my_id'], $request['target_role'], $request['target_id'] ?? null);
      echo json_encode(['success' => (bool)$sid, 'session_id' => $sid]);
      exit;

    case 'rtc_post_offer':
      $ok = HubSignalingEngine::postOffer($request['session_id'], $request['offer']);
      echo json_encode(['success' => $ok]);
      exit;

    case 'rtc_check_offers':
      $offers = HubSignalingEngine::findPendingOffers($request['my_role'], $request['my_id']);
      echo json_encode(['success' => true, 'offers' => $offers]);
      exit;

    case 'rtc_post_answer':
      $ok = HubSignalingEngine::postAnswer($request['session_id'], $request['answer'], $request['my_id']);
      echo json_encode(['success' => $ok]);
      exit;

    case 'revert_order_status':
      $ok = handle_revert_order_status($request);
      echo json_encode(['success' => $ok]);
      exit;

    case 'rtc_get_answer':
      $answer = HubSignalingEngine::getAnswer($request['session_id']);
      echo json_encode(['success' => true, 'answer' => $answer]);
      exit;

    case 'reverse_geocode_proxy':
      $lat = filter_var($request['lat'] ?? null, FILTER_VALIDATE_FLOAT);
      $lng = filter_var($request['lng'] ?? null, FILTER_VALIDATE_FLOAT);

      if ($lat === false || $lng === false) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'error' => 'Invalid map coordinates format.']));
      }

      $targetUrl = "https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat={$lat}&lon={$lng}";

      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $targetUrl);
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
      curl_setopt($ch, CURLOPT_USERAGENT, 'MediaBrain App (contact: admin@mediabrain.app)');
      curl_setopt($ch, CURLOPT_TIMEOUT, 10);

      $response = curl_exec($ch);
      $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
      curl_close($ch);

      if ($httpCode !== 200) {
        http_response_code(502);
        exit(json_encode(['success' => false, 'error' => 'External geocoding authority error response.']));
      }

      echo $response;
      exit;
      break;

    case 'assign_product_category':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('product');

      $productId    = intval($request['product_id'] ?? 0);
      $menuId     = intval($request['menu_id'] ?? -1);
      $menuName     = trim($request['menu_name'] ?? '');
      $categoryId = intval($request['category_id'] ?? null);
      $categoryName = trim($request['category_name'] ?? '');
      $merchantId   = intval($request['merchant_id'] ?? $_SESSION['user']['merchant_id'] ?? 0);

      if ($productId <= 0 || !isset($request['menu_id']) || !isset($request['category_id']) || $merchantId <= 0) {
        send_json_response([
          'success' => false,
          'message' => 'Product ID, menu name, category name, and merchant ID are required.'
        ], 400);
      }

      try {
        // Calling the static method matching your model signature
        $updated = Product::assignToCategory($productId, $menuId, $menuName, $categoryId, $categoryName, $merchantId);

        if (!$updated['success']) {
          send_json_response([
            'success' => false,
            'message' => 'Failed to assign category. Product, menu, or category not found.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Product assigned to category successfully.',
          'data'    => [
            'product_id'    => $productId,
            'menu_id'       => $updated['menu_id'],
            'menu_name'     => $menuName,
            'category_id'   => $updated['category_id'],
            'category_name' => $categoryName,
            'menu_item_id'  => $updated['menu_item_id'],
          ]
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while assigning the category.'
        ], 500);
      }
      break;

    case 'rename_category':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('menucategory');

      $categoryId = intval($request['category_id'] ?? 0);
      $newName    = trim($request['new_name'] ?? '');

      if ($categoryId <= 0 || empty($newName)) {
        send_json_response([
          'success' => false,
          'message' => 'Category ID and new name are required.'
        ], 400);
      }

      try {
        $renamed = MenuCategory::rename($categoryId, $newName);

        if (!$renamed) {
          send_json_response([
            'success' => false,
            'message' => 'Failed to rename category. Category not found.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Category renamed successfully.',
          'data'    => [
            'category_id' => $categoryId,
            'new_name'    => $newName
          ]
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while renaming the category.'
        ], 500);
      }
      break;
    case 'update_menu_status':
      authenticate_user($request);
      if (!validate_csrf_request()) {
        send_json_response(['success' => false, 'message' => 'Invalid security token.'], 401);
      }
      $app = App::getInstance('neighborhub');
      $app->includeModel('menu');

      $menuId    = intval($request['menu_id'] ?? 0);
      $newStatus = $request['new_status'] ?? null;

      if ($menuId <= 0 || !in_array($newStatus, [0, 1, '0', '1'], true)) {
        send_json_response([
          'success' => false,
          'message' => 'A valid menu ID and active status are required.'
        ], 400);
      }

      try {
        $menu = Menu::getById($menuId);
        if (!$menu) {
          send_json_response(['success' => false, 'message' => 'Menu not found.'], 404);
        }
        ensure_merchant_access((int)$_SESSION['user']['id'], (int)$menu['merchant_id'], ['owner', 'staff']);
        $updated = Menu::updateStatus($menuId, $newStatus);

        if (!$updated) {
          send_json_response([
            'success' => false,
            'message' => 'Failed to update menu status. Menu not found.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Menu status updated successfully.',
          'data'    => [
            'menu_id'    => $menuId,
            'new_status' => (int)$newStatus
          ]
        ]);
      } catch (Exception $e) {
        error_log('NeighborHub menu status update failed: ' . $e->getMessage());
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while updating the menu status.'
        ], 500);
      }
      break;

    case 'update_menu_category_status':
      authenticate_user($request);
      if (!validate_csrf_request()) {
        send_json_response(['success' => false, 'message' => 'Invalid security token.'], 401);
      }
      $app = App::getInstance('neighborhub');
      $app->includeModel('menucategory');
      $app->includeModel('menu');

      $categoryId = intval($request['category_id'] ?? 0);
      $newStatus = $request['new_status'] ?? null;

      if (
        $categoryId <= 0
        || !is_string($newStatus)
        || !in_array($newStatus, ['active', 'inactive'], true)
      ) {
        send_json_response([
          'success' => false,
          'message' => 'A valid category ID and active/inactive status are required.'
        ], 500);
      }

      try {
        $category = MenuCategory::getById($categoryId);
        if (!$category) {
          send_json_response(['success' => false, 'message' => 'Category not found.'], 404);
        }
        $menu = Menu::getById((int)$category['menu_id']);
        if (!$menu) {
          send_json_response(['success' => false, 'message' => 'Parent menu not found.'], 404);
        }
        ensure_merchant_access((int)$_SESSION['user']['id'], (int)$menu['merchant_id'], ['owner', 'staff']);
        if (empty($menu['is_active'])) {
          send_json_response([
            'success' => false,
            'message' => 'Activate the parent menu before changing category availability.'
          ], 409);
        }
        $updated = MenuCategory::updateStatus($categoryId, $newStatus);

        if (!$updated) {
          send_json_response([
            'success' => false,
            'message' => 'Failed to update category status. Category not found.'
          ], 404);
        }
        send_json_response([
          'success' => true,
          'message' => 'Category status updated successfully.',
          'data' => ['category_id' => $categoryId, 'new_status' => $newStatus]
        ]);
      } catch (Exception $e) {
        error_log('NeighborHub category status update failed: ' . $e->getMessage());
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while updating the category status.'
        ], 500);
      }
      break;


    case 'rename_menu':
      try {
        $merchant_id = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
        $menu_id = isset($request['menu_id']) ? intval($request['menu_id']) : null;
        $new_name = isset($request['menu_name']) ? trim($request['menu_name']) : '';

        $app = App::getInstance();
        $app->includeModel('merchant');
        $app->includeModel('menu');
        $app->includeModel('menucategory');
        $merchant = Merchant::getMerchantById($merchant_id);

        if (!$merchant_id || empty($new_name)) {
          http_response_code(400);
          echo json_encode([
            'success' => false,
            'error' => 'merchant_id and name are required.'
          ]);
          exit;
        }

        if (!$menu_id) {
          //$menu_id = Menu::create($merchant_id, $new_name);
          if ($menu_id) {
            echo json_encode([
              'success' => true,
              'message' => 'Category created successfully.',
              'data' => ['merchant_id' => $merchant_id, 'menu_id' => $menu_id, 'name' => html_entity_decode($new_name)]
            ]);
          } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Database update failed.']);
          }
        } else {
          if (Menu::rename($menu_id, $new_name)) {
            echo json_encode([
              'success' => true,
              'message' => 'Category renamed successfully.',
              'data' => ['merchant_id' => $merchant_id, 'menu_id' => $menu_id, 'name' => html_entity_decode($new_name)]
            ]);
          } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Database update failed.']);
          }
        }
      } catch (Exception $e) {
        error_log("rename_menu Error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Internal server error.']);
      }
      break;

    case 'delete_menu':
      try {
        $menu_id = isset($request['menu_id']) ? intval($request['menu_id']) : null;

        if (!$menu_id) {
          http_response_code(400);
          echo json_encode(['success' => false, 'error' => 'menu_id is required.']);
          exit;
        }

        $app = App::getInstance();
        $app->includeModel('menu');

        if (Menu::delete($menu_id)) {
          echo json_encode(['success' => true, 'message' => 'Category deleted successfully.']);
        } else {
          http_response_code(500);
          echo json_encode(['success' => false, 'error' => 'Database update failed.']);
        }
      } catch (Exception $e) {
        error_log("delete_menu Error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Internal server error.']);
      }
      break;

    case 'reorder_categories':
      $order = $request['order'] ?? [];

      if (empty($order) || !is_array($order)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid order payload']);
        exit;
      }

      $app = App::getInstance();
      $app->includeModel('menucategory');
      if (MenuCategory::updateSortOrders($order)) {
        echo json_encode(['success' => true]);
      } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database update failed']);
      }
      break;

    case 'remove_category_from_menu':
      $categoryId = intval($request['category_id'] ?? 0);

      if ($categoryId <= 0) {
        send_json_response([
          'success' => false,
          'message' => 'Valid category ID and menu ID are required.'
        ], 400);
      }

      try {
        $app = App::getInstance();
        $app->includeModel('menucategory');

        $removed = MenuCategory::delete($categoryId);

        if (!$removed) {
          send_json_response([
            'success' => false,
            'message' => 'Category or menu association could not be found.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Category removed from menu successfully.'
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while removing category from menu.'
        ], 500);
      }
      break;

    case 'reorder_products':
      $categoryId = $request['category_id'] ?? [];
      $order = $request['order'] ?? [];

      if (empty($order) || !is_array($order)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid order payload']);
        exit;
      }

      $app = App::getInstance();
      $app->includeModel('menucategory');
      if (MenuCategory::updateMenuItemOrder($categoryId, $order)) {
        echo json_encode(['success' => true]);
      } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Database update failed']);
      }
      break;

    case 'remove_product_from_menu':
      authenticate_user($request);

      $productId = intval($request['product_id'] ?? 0);
      $menuId    = intval($request['menu_id'] ?? 0);

      if ($productId <= 0 || $menuId <= 0) {
        send_json_response([
          'success' => false,
          'message' => 'Valid product ID and menu ID are required.'
        ], 400);
      }

      try {
        $app = App::getInstance();
        $app->includeModel('product');

        $removed = Product::removeFromMenu($productId, $menuId);

        if (!$removed) {
          send_json_response([
            'success' => false,
            'message' => 'Product or menu association could not be found.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Product removed from menu successfully.'
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while removing product from menu.'
        ], 500);
      }
      break;

    case 'update_product_price':
      authenticate_user($request);

      $productId = intval($request['product_id'] ?? 0);
      $rawPrice  = $request['price'] ?? null;

      if ($productId <= 0 || !is_numeric($rawPrice) || floatval($rawPrice) < 0) {
        send_json_response([
          'success' => false,
          'message' => 'Valid product ID and non-negative numeric price are required.'
        ], 400);
      }

      $price = round(floatval($rawPrice), 2);

      try {
        $updated = Product::updatePrice($productId, $price);

        if (!$updated) {
          send_json_response([
            'success' => false,
            'message' => 'Product not found or price unchanged.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Product price updated successfully.',
          'data'    => ['product_id' => $productId, 'price' => $price]
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while updating the product price.'
        ], 500);
      }
      break;

    case 'toggle_product_availability':
      authenticate_user($request);

      $productId = intval($request['product_id'] ?? 0);

      if ($productId <= 0) {
        send_json_response([
          'success' => false,
          'message' => 'Valid product ID is required.'
        ], 400);
      }

      $isAvailable = isset($request['is_available'])
        ? filter_var($request['is_available'], FILTER_VALIDATE_BOOLEAN)
        : null;

      try {
        $newStatus = Product::updateAvailability($productId, $isAvailable);

        if ($newStatus === false) {
          send_json_response([
            'success' => false,
            'message' => 'Product not found or availability status could not be changed.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'Product availability updated.',
          'data'    => ['product_id' => $productId, 'is_available' => $newStatus]
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while toggling product availability.'
        ], 500);
      }
      break;

    case 'delete_user_data':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $userId = $app->user->id ?? 0;

      if ($app->user->is_admin) {
        send_json_response([
          'success' => false,
          'error' => 'Admin users cannot delete their own data.'
        ]);
      }

      if ($userId <= 0) {
        send_json_response([
          'success' => false,
          'message' => 'Valid user ID is required.'
        ], 400);
      }

      try {
        $app = App::getInstance();
        $app->includeModel('user');

        $deleted = User::deleteUserData($userId);

        if (!$deleted) {
          send_json_response([
            'success' => false,
            'message' => 'User not found or data could not be deleted.'
          ], 404);
        }

        send_json_response([
          'success' => true,
          'message' => 'User data deleted successfully.'
        ]);
      } catch (Exception $e) {
        send_json_response([
          'success' => false,
          'message' => 'An error occurred while deleting user data.'
        ], 500);
      }
      break;

    case 'reorder_items':
      //authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('order');
      $app->includeModel('product');

      $orderId = intval($request['order_id'] ?? 0);
      $order = Order::getOrderById($orderId);

      neighborhub_require_order_role($order, ['admin', 'customer', 'token'], $request['tracking_token'] ?? null);
      // Lets the storefront prefill from ?reorder_from= without putting the token in the URL
      $_SESSION['nh_reorder_grants'][$orderId] = true;

      // Return order items & merchant ID so the frontend cart JS can load them
      send_json_response([
        'success' => true,
        'merchant_id' => $order['merchant_id'],
        'items' => $order['items']
      ]);
      break;

    // 🔔 PHASE 2: Notification System Endpoints

    case 'get_notifications':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $userType = $request['user_type'] ?? 'customer'; // 'merchant' or 'customer'
        $recipientId = neighborhub_notification_recipient($request, $userType);
        
        $status = $request['status'] ?? 'unread'; // 'unread', 'read', 'dismissed', 'all'
        $limit = intval($request['limit'] ?? 50);
        $offset = intval($request['offset'] ?? 0);
                
        $notifications = Notification::getForUser($recipientId, $userType, $status, $limit, $offset);
        
        // Get total counts
        $unreadCount = Notification::getUnreadCount($recipientId, $userType);
        $totalCount = Notification::getCountByStatus($recipientId, $userType, $status);
        
        send_json_response([
          'success' => true,
          'data' => $notifications,
          'count' => count($notifications),
          'total_count' => $totalCount,
          'unread_count' => $unreadCount
        ]);
      } catch (Exception $e) {
        error_log("get_notifications error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'get_unread_notification_count':
      // Anonymous visitors (e.g. guest checkout) simply have no notifications
      if (empty($_SESSION['user']['id'])) {
        send_json_response(['success' => true, 'unread_count' => 0]);
      }
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $userType = $request['user_type'] ?? 'customer';
        $recipientId = neighborhub_notification_recipient($request, $userType);
        
        $count = Notification::getUnreadCount($recipientId, $userType);
        
        send_json_response([
          'success' => true,
          'unread_count' => $count
        ]);
      } catch (Exception $e) {
        error_log("get_unread_notification_count error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'mark_notification_read':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $notificationId = intval($request['notification_id'] ?? 0);
        if (!$notificationId) {
          send_json_response(['success' => false, 'error' => 'notification_id is required'], 400);
        }
        neighborhub_require_notification($notificationId);
        
        $result = Notification::markAsRead($notificationId);
        
        send_json_response([
          'success' => $result,
          'message' => $result ? 'Notification marked as read' : 'Failed to mark notification as read'
        ]);
      } catch (Exception $e) {
        error_log("mark_notification_read error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'mark_all_notifications_read':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $userType = $request['user_type'] ?? 'customer';
        $recipientId = neighborhub_notification_recipient($request, $userType);
        
        $result = Notification::markAllAsRead($recipientId, $userType);
        
        send_json_response([
          'success' => $result,
          'message' => $result ? 'All notifications marked as read' : 'Failed to mark notifications as read'
        ]);
      } catch (Exception $e) {
        error_log("mark_all_notifications_read error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'dismiss_notification':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $notificationId = intval($request['notification_id'] ?? 0);
        if (!$notificationId) {
          send_json_response(['success' => false, 'error' => 'notification_id is required'], 400);
        }
        neighborhub_require_notification($notificationId);
        
        $result = Notification::dismiss($notificationId);
        
        send_json_response([
          'success' => $result,
          'message' => $result ? 'Notification dismissed' : 'Failed to dismiss notification'
        ]);
      } catch (Exception $e) {
        error_log("dismiss_notification error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'delete_notification':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $notificationId = intval($request['notification_id'] ?? 0);
        if (!$notificationId) {
          send_json_response(['success' => false, 'error' => 'notification_id is required'], 400);
        }
        neighborhub_require_notification($notificationId);
        
        $result = Notification::delete($notificationId);
        
        send_json_response([
          'success' => $result,
          'message' => $result ? 'Notification deleted' : 'Failed to delete notification'
        ]);
      } catch (Exception $e) {
        error_log("delete_notification error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'delete_all_dismissed_notifications':
      authenticate_user($request);
      $app = App::getInstance('neighborhub');
      $app->includeModel('notification');
      
      try {
        $userType = $request['user_type'] ?? (get_var('view', 'customer') === 'merchant' ? 'merchant' : 'customer');
        $recipientId = neighborhub_notification_recipient($request, $userType);
        
        // Get all dismissed notifications for this user
        $db = $app->db;
        $stmt = $db->prepare(
          "DELETE FROM neighborhub_notifications 
           WHERE recipient_id = ? AND recipient_type = ? AND status = 'dismissed'"
        );
        $result = $stmt->execute([$recipientId, $userType]);
        
        send_json_response([
          'success' => $result,
          'message' => $result ? 'Dismissed notifications deleted' : 'Failed to delete dismissed notifications'
        ]);
      } catch (Exception $e) {
        error_log("delete_all_dismissed_notifications error: " . $e->getMessage());
        send_json_response(['success' => false, 'error' => $e->getMessage()], 500);
      }
      break;

    case 'export_data':
      handle_export_data($request);
      break;

    // 🌟 NEW: WebSocket broadcast (called when WebSocket server is running)
    case 'websocket_broadcast':
      handle_websocket_broadcast($request);
      break;

    case 'get_system_state':
      handle_get_system_state($request);
      break;

    default:
      http_response_code(404);
      exit(json_encode(array(
        'success' => false,
        'error' => 'Action not found: ' . $action
      )));
  }
} catch (Exception $e) {
  error_log("API Error in action '$action': " . $e->getMessage());
  http_response_code(500);
  exit(json_encode(array(
    'success' => false,
    'error' => 'An unexpected error occurred'
  )));
}


function handle_update_customer_settings(array $data): void
{
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json_response(['success' => false, 'error' => 'POST is required.'], 405);
  }
  if (!isset($data['display_name'], $data['phone']) || !is_string($data['display_name']) || !is_string($data['phone'])) {
    send_json_response(['success' => false, 'error' => 'Please provide a valid display name and phone number.'], 400);
  }

  $displayName = trim($data['display_name']);
  $phone = trim($data['phone']);
  if (preg_match('/\A.{0,255}\z/us', $displayName) !== 1 || preg_match('/\A.{0,50}\z/us', $phone) !== 1) {
    send_json_response(['success' => false, 'error' => 'The display name or phone number is invalid or too long.'], 400);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('customer');
  $customer = Customer::getCustomerByUserId((int)$_SESSION['user']['id']);
  if (!$customer) {
    send_json_response(['success' => false, 'error' => 'Your customer record could not be found.'], 404);
  }

  $result = Customer::update($customer->id, ['display_name' => $displayName, 'phone' => $phone]);
  if (empty($result['success'])) {
    send_json_response(['success' => false, 'error' => 'Could not save your customer record. Please try again.'], 500);
  }
  send_json_response(['success' => true, 'message' => 'Customer record saved.']);
}

function handle_customer_delivery_locations(array $data, bool $write): void
{
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== ($write ? 'POST' : 'GET')) {
    send_json_response(['success' => false, 'error' => $write ? 'POST is required.' : 'GET is required.'], 405);
  }
  if ($write && !validate_csrf_request()) {
    send_json_response(['success' => false, 'error' => 'Invalid security token.'], 403);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('customer');
  $userId = (int)$_SESSION['user']['id'];
  $customer = Customer::getCustomerByUserId($userId, 'array');
  if (!$customer) {
    send_json_response(['success' => false, 'error' => 'Your customer record could not be found.'], 404);
  }

  $stored = $customer['delivery_locations'];
  $locations = $stored === null ? null : json_decode($stored);
  if ($stored !== null && json_last_error() !== JSON_ERROR_NONE) {
    error_log('Invalid customer delivery locations for customer ' . $customer['id']);
    send_json_response(['success' => false, 'error' => 'Your saved locations could not be read.'], 500);
  }
  if ($locations === null || (is_object($locations) && count(get_object_vars($locations)) === 0)) {
    $locations = [];
  }
  if (!is_array($locations)) {
    error_log('Unexpected customer delivery locations format for customer ' . $customer['id']);
    send_json_response(['success' => false, 'error' => 'Your saved locations have an unsupported format.'], 500);
  }

  $version = hash('sha256', (string)$stored);
  header('Cache-Control: no-store');
  if (!$write) {
    send_json_response(['success' => true, 'locations' => $locations, 'version' => $version]);
  }
  if (!is_string($data['version'] ?? null) || !hash_equals($version, $data['version'])) {
    send_json_response(['success' => false, 'error' => 'Your saved locations changed. Refresh the list and try again.'], 409);
  }
  $operation = $data['operation'] ?? null;
  if (!in_array($operation, ['add', 'edit', 'remove', 'default'], true)) {
    send_json_response(['success' => false, 'error' => 'Invalid location operation.'], 400);
  }
  if ($operation !== 'add') {
    $index = $data['index'] ?? null;
    if (!is_int($index) || !array_key_exists($index, $locations)) {
      send_json_response(['success' => false, 'error' => 'The selected location was not found.'], 400);
    }
  }
  if ($operation === 'default') {
    $entry = $locations[$index];
    if (!is_object($entry) || !is_string($entry->address ?? null) || trim($entry->address) === ''
      || !is_numeric($entry->latitude ?? null) || !is_numeric($entry->longitude ?? null)
      || !is_finite((float)$entry->latitude) || !is_finite((float)$entry->longitude)
      || (float)$entry->latitude < -90 || (float)$entry->latitude > 90
      || (float)$entry->longitude < -180 || (float)$entry->longitude > 180) {
      send_json_response(['success' => false, 'error' => 'Add an address and map pin before making this location the default.'], 400);
    }
  }
  if ($operation === 'add' || $operation === 'edit') {
    $location = $data['location'] ?? null;
    if (!is_array($location) || !is_string($location['address'] ?? null) || !is_string($location['delivery_notes'] ?? null)) {
      send_json_response(['success' => false, 'error' => 'Enter a valid address and delivery notes.'], 400);
    }
    $address = trim($location['address']);
    $notes = trim($location['delivery_notes']);
    $lat = $location['latitude'] ?? null;
    $lng = $location['longitude'] ?? null;
    if (preg_match('/\A.{1,1000}\z/us', $address) !== 1 || preg_match('/\A.{0,5000}\z/us', $notes) !== 1
      || !is_numeric($lat) || !is_numeric($lng) || !is_finite((float)$lat) || !is_finite((float)$lng)
      || (float)$lat < -90 || (float)$lat > 90 || (float)$lng < -180 || (float)$lng > 180) {
      send_json_response(['success' => false, 'error' => 'Enter a valid address, notes, and map location.'], 400);
    }
    if ($operation === 'edit' && !is_object($locations[$index])) {
      send_json_response(['success' => false, 'error' => 'This location cannot be edited.'], 400);
    }
    $entry = $operation === 'edit' ? $locations[$index] : new stdClass();
    $entry->address = $address;
    $entry->latitude = (string)$lat;
    $entry->longitude = (string)$lng;
    $entry->delivery_notes = $notes;
    if ($operation === 'add') {
      array_unshift($locations, $entry);
    } else {
      $locations[$index] = $entry;
    }
  } elseif ($operation === 'remove') {
    array_splice($locations, $index, 1);
  } elseif ($index !== 0) {
    $entry = $locations[$index];
    array_splice($locations, $index, 1);
    array_unshift($locations, $entry);
  }

  $encoded = json_encode($locations, JSON_THROW_ON_ERROR);
  if ($encoded === $stored) {
    send_json_response(['success' => true, 'locations' => $locations, 'version' => $version]);
  }
  $comparison = $app->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
    ? 'BINARY CAST(delivery_locations AS CHAR) = BINARY ?'
    : 'CAST(delivery_locations AS BLOB) = CAST(? AS BLOB)';
  $where = $stored === null ? 'delivery_locations IS NULL' : $comparison;
  $params = [$encoded, $customer['id'], $userId];
  if ($stored !== null) $params[] = $stored;
  $stmt = $app->db->prepare("UPDATE neighborhub_customers SET delivery_locations = ?, updated_at = NOW() WHERE id = ? AND user_id = ? AND $where");
  if (!$stmt->execute($params)) {
    error_log('Unable to update delivery locations for customer ' . $customer['id']);
    send_json_response(['success' => false, 'error' => 'Could not save your delivery locations.'], 500);
  }
  if ($stmt->rowCount() === 0) {
    send_json_response(['success' => false, 'error' => 'Your saved locations changed. Refresh the list and try again.'], 409);
  }
  // Reload the database's JSON serialization for the next concurrency token.
  $updated = Customer::getCustomerByUserId($userId, 'array');
  if (!$updated) {
    send_json_response(['success' => false, 'error' => 'Saved locations could not be reloaded.'], 500);
  }
  $updatedLocations = json_decode($updated['delivery_locations']);
  if (!is_array($updatedLocations)) {
    error_log('Unable to reload delivery locations for customer ' . $customer['id']);
    send_json_response(['success' => false, 'error' => 'Saved locations could not be reloaded.'], 500);
  }
  send_json_response(['success' => true, 'locations' => $updatedLocations, 'version' => hash('sha256', (string)$updated['delivery_locations'])]);
}


function handle_merchant_data_transfer(string $action, array $request, int $bodySize): void
{
  if (($_GET['action'] ?? null) !== $action) {
    send_json_response(['success' => false, 'error' => 'The action must be specified in the URL.'], 400);
  }
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json_response(['success' => false, 'error' => 'POST is required.'], 405);
  }
  if (!validate_csrf_request()) {
    send_json_response(['success' => false, 'error' => 'Invalid security token.'], 403);
  }
  if ($bodySize > 5 * 1024 * 1024) {
    send_json_response(['success' => false, 'error' => 'The data file exceeds the 5 MB limit.'], 413);
  }
  $merchantId = filter_var($request['merchant_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  if (!$merchantId || !$userId) {
    send_json_response(['success' => false, 'error' => 'A valid merchant is required.'], 400);
  }
  ensure_merchant_access($userId, $merchantId, ['owner', 'admin']);
  $sections = $request['sections'] ?? null;
  if (!is_array($sections) || !array_is_list($sections)) {
    send_json_response(['success' => false, 'error' => 'Select the data sections.'], 400);
  }
  $app = App::getInstance('neighborhub');
  $app->includeModel('merchant');
  $app->includeModel('merchantstorefront');
  $app->includeClass('MerchantDataTransfer');
  $transfer = new MerchantDataTransfer($app->db);
  $isAdmin = !empty($_SESSION['user']['is_admin']) || !empty($app->user->is_admin);
  try {
    if ($action === 'merchant_data_export') {
      header('Cache-Control: no-store');
      send_json_response(['success' => true, 'file' => $transfer->export($merchantId, $sections)]);
    }
    $file = $request['file'] ?? null;
    if (!is_array($file)) {
      throw new InvalidArgumentException('Select a valid merchant data file.');
    }
    $binding = hash('sha256', json_encode([$merchantId, $userId, $sections, $file], JSON_THROW_ON_ERROR));
    if ($action === 'merchant_data_preview') {
      unset($_SESSION['merchant_data_preview']);
      $result = $transfer->process($merchantId, $file, $sections, $userId, $isAdmin, true);
      $token = bin2hex(random_bytes(32));
      $_SESSION['merchant_data_preview'] = [
        'token' => $token,
        'binding' => $binding,
        'fingerprint' => $result['fingerprint'],
        'expires' => time() + 1800,
      ];
      send_json_response(['success' => true, 'summary' => $result['summary'], 'preview_token' => $token]);
    }
    $preview = $_SESSION['merchant_data_preview'] ?? null;
    unset($_SESSION['merchant_data_preview']);
    $token = $request['preview_token'] ?? '';
    if (!is_array($preview) || !is_string($token) || $preview['expires'] < time() ||
      !hash_equals($preview['token'], $token) || !hash_equals($preview['binding'], $binding)) {
      throw new InvalidArgumentException('Preview the same file and selection again before importing.');
    }
    $result = $transfer->process($merchantId, $file, $sections, $userId, $isAdmin, false, $preview['fingerprint']);
    send_json_response(['success' => true, 'summary' => $result['summary'], 'message' => 'Merchant data imported.']);
  } catch (InvalidArgumentException $e) {
    send_json_response(['success' => false, 'error' => $e->getMessage()], 400);
  } catch (JsonException $e) {
    send_json_response(['success' => false, 'error' => 'The data file contains invalid JSON.'], 400);
  }
}

function handle_get_merchant_operational_status(array $request): void
{
  $merchantId = filter_var($request['merchant_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
  if ($merchantId === false || $merchantId === null) {
    send_json_response(['success' => false, 'error' => 'A valid merchant_id is required.'], 400);
  }
  $app = App::getInstance('neighborhub');
  if (session_status() === PHP_SESSION_ACTIVE && !session_write_close()) {
    throw new RuntimeException('Unable to release the session for merchant status refresh.');
  }
  $app->includeModel('merchant');
  $stmt = $app->db->prepare('SELECT status, store_hours FROM neighborhub_merchants WHERE id = ?');
  $stmt->execute([$merchantId]);
  $merchant = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$merchant) {
    send_json_response(['success' => false, 'error' => 'Merchant not found.'], 404);
  }
  
  $operationalStatus = Merchant::getOperationalStatus($merchant);
  $canScheduleResult = Merchant::canScheduleOrders($merchant);
  
  header('Cache-Control: no-store');
  send_json_response([
    'success' => true,
    'merchant_id' => $merchantId,
    'data' => [
      'status' => $operationalStatus['status'],
      'reason' => $operationalStatus['reason'] ?? '',
      'label' => $operationalStatus['label'] ?? '',
      'message' => $operationalStatus['message'] ?? '',
      'can_schedule' => $canScheduleResult['allowed'] ?? false,
      'reopen_time' => $operationalStatus['reopen_time'] ?? '',
      'urgency' => $operationalStatus['urgency'] ?? ''
    ]
  ]);
}

function handle_get_merchant_storefront(array $request): void
{
  $merchantId = (int)($request['merchant_id'] ?? 0);
  if ($merchantId < 1) {
    send_json_response(['success' => false, 'error' => 'merchant_id parameter is required'], 400);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('merchantstorefront');
  send_json_response([
    'success' => true,
    'merchant_id' => $merchantId,
    'configuration' => MerchantStorefront::getByMerchantId($merchantId, 'published'),
  ]);
}

function handle_get_merchant_storefront_draft(array $request): void
{
  $merchantId = (int)($request['merchant_id'] ?? 0);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  $isAdmin = !empty($_SESSION['user']['is_admin']);
  if (!$isAdmin) {
    ensure_merchant_access($userId, $merchantId, ['owner', 'staff']);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('merchantstorefront');
  send_json_response([
    'success' => true,
    'merchant_id' => $merchantId,
    'configuration' => MerchantStorefront::getByMerchantId($merchantId, 'draft'),
  ]);
}

function handle_save_merchant_storefront_draft(array $request): void
{
  $merchantId = (int)($request['merchant_id'] ?? 0);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  $isAdmin = !empty($_SESSION['user']['is_admin']);
  if (!$isAdmin) {
    ensure_merchant_access($userId, $merchantId, ['owner', 'staff']);
  }
  $configuration = $request['configuration'] ?? null;
  if (!is_array($configuration)) {
    send_json_response(['success' => false, 'error' => 'A storefront configuration is required'], 400);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('merchantstorefront');
  send_json_response(MerchantStorefront::saveDraft($merchantId, $configuration, $userId, $isAdmin));
}

function handle_publish_merchant_storefront(array $request): void
{
  $merchantId = (int)($request['merchant_id'] ?? 0);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  $isAdmin = !empty($_SESSION['user']['is_admin']);
  if (!$isAdmin) {
    ensure_merchant_access($userId, $merchantId, ['owner', 'staff']);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('merchantstorefront');
  send_json_response(MerchantStorefront::publish($merchantId, $userId, $isAdmin));
}

function handle_revert_merchant_storefront(array $request): void
{
  $merchantId = (int)($request['merchant_id'] ?? 0);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  $isAdmin = !empty($_SESSION['user']['is_admin']);
  if (!$isAdmin) {
    ensure_merchant_access($userId, $merchantId, ['owner', 'staff']);
  }

  $app = App::getInstance('neighborhub');
  $app->includeModel('merchantstorefront');
  send_json_response(MerchantStorefront::revertDraft($merchantId, $userId));
}

function handle_register_customer(array $request)
{
  $app = App::getInstance('neighborhub');
  $db = $app->db;

  $headers = function_exists('getallheaders') ? getallheaders() : [];
  $csrfToken = $headers['X-CSRF-TOKEN'] ?? $headers['x-csrf-token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
  if (!AuthManager::validateCsrf($csrfToken)) {
    send_json_response(['success' => false, 'error' => 'The request could not be verified. Refresh the page and try again.'], 403);
  }

  $name = trim(strip_tags((string)($request['name'] ?? '')));
  $email = strtolower(trim((string)($request['email'] ?? '')));
  $password = (string)($request['password'] ?? '');
  $passwordConfirmation = (string)($request['password_confirmation'] ?? '');
  $recaptchaToken = trim((string)($request['recaptcha_token'] ?? ''));

  if ($name === '' || strlen($name) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
    send_json_response(['success' => false, 'error' => 'Enter a valid name and email address.'], 400);
  }
  if (strlen($password) < 12 || strlen($password) > 4096 || !hash_equals($password, $passwordConfirmation)) {
    send_json_response(['success' => false, 'error' => 'Use a password of at least 12 characters and make sure both password fields match.'], 400);
  }
  if ($recaptchaToken === '') {
    send_json_response(['success' => false, 'error' => 'Please complete the anti-abuse check and try again.'], 400);
  }
  if (
    empty($app->config['public_base_url'])
    || empty($app->config['recaptcha_site_key'])
    || empty($app->config['recaptcha_secret_key'])
  ) {
    error_log('NeighborHub registration is unavailable because reCAPTCHA is not configured.');
    send_json_response(['success' => false, 'error' => 'Registration is temporarily unavailable. Please try again later.'], 503);
  }
  if (empty($app->config['mail_host']) || empty($app->config['mail_user']) || empty($app->config['mail_pass'])) {
    error_log('NeighborHub registration is unavailable because SMTP is not configured.');
    send_json_response(['success' => false, 'error' => 'Registration is temporarily unavailable. Please try again later.'], 503);
  }

  try {
    ensure_registration_tables($db);

    $clientIp = get_neighborhub_client_ip();
    $ipHash = hash_hmac('sha256', $clientIp, (string)($app->config['app_key'] ?: $app->config['session_secret']));
    $rateLimit = $db->prepare('SELECT COUNT(*) FROM neighborhub_registration_attempts WHERE ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $rateLimit->execute([$ipHash]);
    if ((int)$rateLimit->fetchColumn() >= 10) {
      send_json_response(['success' => false, 'error' => 'Too many signup attempts. Please wait and try again.'], 429);
    }
    $attempt = $db->prepare('INSERT INTO neighborhub_registration_attempts (ip_hash, created_at) VALUES (?, NOW())');
    $attempt->execute([$ipHash]);
    $db->exec('DELETE FROM neighborhub_registration_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');

    if (!verify_neighborhub_recaptcha($recaptchaToken, $app)) {
      send_json_response(['success' => false, 'error' => 'The anti-abuse check did not pass. Please try again.'], 400);
    }

    $db->beginTransaction();
    $pendingQuery = $db->prepare('SELECT user_id, expires_at <= NOW() AS expired, verified_at FROM neighborhub_registration_tokens WHERE email = ? FOR UPDATE');
    $pendingQuery->execute([$email]);
    $pendingRegistration = $pendingQuery->fetch(PDO::FETCH_ASSOC);

    if ($pendingRegistration && empty($pendingRegistration['verified_at'])) {
      if ((int)$pendingRegistration['expired'] === 1) {
        $db->prepare('DELETE FROM neighborhub_registration_tokens WHERE email = ?')->execute([$email]);
        $db->prepare('DELETE FROM neighborhub_customers WHERE user_id = ?')->execute([$pendingRegistration['user_id']]);
        $db->prepare('DELETE FROM users WHERE id = ? AND active = 0')->execute([$pendingRegistration['user_id']]);
      } else {
        $db->commit();
        send_json_response([
          'success' => true,
          'message' => 'If the address can be registered, a verification email has been sent.  Please locate the email, and click on the verification link to activate your account.'
        ]);
      }
    } elseif ($pendingRegistration && !empty($pendingRegistration['verified_at'])) {
      $db->commit();
      send_json_response([
        'success' => true,
        'message' => 'If the address can be registered, a verification email has been sent.  Please locate the email, and click on the verification link to activate your account.'
      ]);
    }
    $existingUser = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $existingUser->execute([$email]);
    /*
    */
    if ($existingUser->fetchColumn()) {
      $db->commit();
      send_json_response([
        'success' => true,
        'message' => 'If the address can be registered, a verification email has been sent.  Please locate the email, and click on the verification link to activate your account.'
      ]);
    }

    $localPart = strstr($email, '@', true);
    $usernameBase = trim(substr((string)preg_replace('/[^a-z0-9_-]/i', '-', $localPart), 0, 150), '-_');
    if ($usernameBase === '') {
      $usernameBase = 'customer';
    }
    $username = $usernameBase . '-' . bin2hex(random_bytes(4));

    $verificationToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $verificationToken);
    $now = date('Y-m-d H:i:s');

    $insertUser = $db->prepare(
      'INSERT INTO users (username, password, email, oauth_provider, oauth_providers, role, is_admin, active, created_at, modified_at)
       VALUES (?, ?, ?, NULL, ?, ?, 0, 0, ?, ?)'
    );
    /*
    */
    $insertUser->execute([
      $username,
      password_hash($password, PASSWORD_DEFAULT),
      $email,
      '{}',
      'user',
      $now,
      $now
    ]);
    $userId = (int)$db->lastInsertId();

    $insertCustomer = $db->prepare(
      "INSERT INTO neighborhub_customers (user_id, display_name, delivery_locations, status, meta, created_at, updated_at)
       VALUES (?, ?, '{}', 'active', '{}', NOW(), NOW())"
    );
    $insertCustomer->execute([$userId, $name]);

    $insertRegistration = $db->prepare(
      'INSERT INTO neighborhub_registration_tokens (email, user_id, token_hash, expires_at, created_at)
       VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())'
    );
    $insertRegistration->execute([$email, $userId, $tokenHash]);

    send_registration_email($email, $name, $verificationToken, $app);
    $db->commit();

    send_json_response([
      'success' => true,
      'message' => 'If the address can be registered, a verification email has been sent.  Please locate the email, and click on the verification link to activate your account.'
    ]);
  } catch (Throwable $e) {
    if ($db->inTransaction()) {
      $db->rollBack();
    }
    error_log('NeighborHub customer registration failed: ' . $e->getMessage());
    send_json_response(['success' => false, 'error' => 'Registration could not be completed. Please try again later.'], 500);
  }
}

function handle_verify_registration(array $request)
{
  $app = App::getInstance('neighborhub');
  $token = (string)($request['token'] ?? '');
  if (!preg_match('/\A[a-f0-9]{64}\z/i', $token)) {
    render_registration_verification_result(false);
  }

  $db = $app->db;
  try {
    ensure_registration_tables($db);
    $db->beginTransaction();
    $lookup = $db->prepare(
      'SELECT user_id, expires_at > NOW() AS valid FROM neighborhub_registration_tokens
       WHERE token_hash = ? AND verified_at IS NULL LIMIT 1 FOR UPDATE'
    );
    $lookup->execute([hash('sha256', $token)]);
    $registration = $lookup->fetch(PDO::FETCH_ASSOC);

    if (!$registration || (int)$registration['valid'] !== 1) {
      $db->rollBack();
      render_registration_verification_result(false);
    }

    $activate = $db->prepare('UPDATE users SET active = 1, modified_at = NOW() WHERE id = ? AND active = 0');
    $activate->execute([$registration['user_id']]);
    if ($activate->rowCount() !== 1) {
      $db->rollBack();
      render_registration_verification_result(false);
    }

    $consume = $db->prepare('UPDATE neighborhub_registration_tokens SET verified_at = NOW(), token_hash = NULL WHERE user_id = ?');
    $consume->execute([$registration['user_id']]);
    $db->commit();
    render_registration_verification_result(true);
  } catch (Throwable $e) {
    if ($db->inTransaction()) {
      $db->rollBack();
    }
    error_log('NeighborHub email verification failed: ' . $e->getMessage());
    render_registration_verification_result(false, true);
  }
}

function ensure_registration_tables(PDO $db)
{
  $db->exec(
    "CREATE TABLE IF NOT EXISTS neighborhub_registration_tokens (
      id INT AUTO_INCREMENT PRIMARY KEY,
      email VARCHAR(255) NOT NULL UNIQUE,
      user_id INT NOT NULL,
      token_hash CHAR(64) NULL UNIQUE,
      expires_at DATETIME NOT NULL,
      verified_at DATETIME NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_neighborhub_registration_user (user_id),
      CONSTRAINT fk_neighborhub_registration_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
  $db->exec(
    "CREATE TABLE IF NOT EXISTS neighborhub_registration_attempts (
      id BIGINT AUTO_INCREMENT PRIMARY KEY,
      ip_hash CHAR(64) NOT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_neighborhub_registration_attempt_ip_created (ip_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
  );
}

function verify_neighborhub_recaptcha(string $token, App $app, string $expectedAction = 'neighborhub_signup'): bool
{
  $curl = curl_init();
  if ($curl === false) {
    throw new RuntimeException('Could not initialize reCAPTCHA verification request.');
  }
  curl_setopt($curl, CURLOPT_URL, "https://www.google.com/recaptcha/api/siteverify");
  curl_setopt($curl, CURLOPT_POST, true);
  curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query([
    'secret'   => $app->config['recaptcha_secret_key'],
    'response' => $token
  ]));
  curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
  curl_setopt($curl, CURLOPT_TIMEOUT, 10);

  $response = curl_exec($curl);
  $curlError = curl_error($curl);
  $statusCode = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
  curl_close($curl);

  if ($response === false || $statusCode !== 200) {
    throw new RuntimeException('reCAPTCHA verification request failed: ' . $curlError);
  }

  $result = json_decode($response, true);
  if (!is_array($result)) {
    throw new RuntimeException('reCAPTCHA returned an invalid response.');
  }

  $expectedHost = parse_url($app->config['public_base_url'], PHP_URL_HOST);
  $failureReasons = [];
  if (empty($result['success'])) {
    $errorCodes = array_map(
      static fn($code) => preg_replace('/[^a-z0-9-]/i', '', (string)$code),
      $result['error-codes'] ?? []
    );
    $failureReasons[] = 'google_rejected:' . implode(',', $errorCodes);
  } else {
    if (($result['action'] ?? '') !== $expectedAction) {
      $failureReasons[] = 'action_mismatch';
    }
    if ((float)($result['score'] ?? 0) < $app->config['recaptcha_min_score']) {
      $failureReasons[] = 'score_below_threshold';
    }
    if (strcasecmp((string)($result['hostname'] ?? ''), (string)$expectedHost) !== 0) {
      $failureReasons[] = 'hostname_mismatch';
    }
  }

  if ($failureReasons) {
    error_log('NeighborHub reCAPTCHA rejected ' . $expectedAction . ': ' . implode(';', $failureReasons));
    return false;
  }

  return true;
}

function get_neighborhub_client_ip(): string
{
  $ip = $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
  return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function send_registration_email(string $email, string $name, string $token, App $app)
{
  $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
  $mailer->isSMTP();
  $mailer->Host = $app->config['mail_host'];
  $mailer->SMTPAuth = true;
  $mailer->Username = $app->config['mail_user'];
  $mailer->Password = $app->config['mail_pass'];
  $mailer->Port = $app->config['mail_port'];
  $mailer->SMTPSecure = $app->config['mail_encryption'] === 'ssl'
    ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
    : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
  $mailer->CharSet = 'UTF-8';
  $mailer->setFrom($app->config['mail_from_email'], $app->config['site_name']);
  $mailer->addAddress($email, $name);
  $mailer->isHTML(true);

  $verificationUrl = $app->config['public_base_url'] . '/?api=neighborhub&action=verify_registration&token=' . rawurlencode($token);
  $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $mailer->Subject = 'Verify your Cloud Eats account';
  $mailer->Body = "<p>Hi {$safeName},</p><p>Verify your email address to activate your Cloud Eats account:</p><p><a href=\"{$safeUrl}\">Verify my email address</a></p><p>This link expires in 24 hours. If you did not create this account, you can ignore this message.</p>";
  $mailer->AltBody = "Hi {$name},\n\nVerify your email address to activate your Cloud Eats account: {$verificationUrl}\n\nThis link expires in 24 hours. If you did not create this account, you can ignore this message.";
  $mailer->send();
}

function render_registration_verification_result(bool $verified, bool $temporarilyUnavailable = false)
{
  http_response_code($verified ? 200 : ($temporarilyUnavailable ? 503 : 400));
  header('Content-Type: text/html; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
  $heading = $verified
    ? 'Email verified'
    : ($temporarilyUnavailable ? 'Verification temporarily unavailable' : 'Verification link unavailable');
  $message = $verified
    ? 'Your account is active. You can now sign in.'
    : ($temporarilyUnavailable
      ? 'We could not verify this link right now. Please try again later.'
      : 'This link is invalid, expired, or has already been used. You can try signing up again to request a new link.');
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>'
    . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8')
    . '</title></head><body><main><h1>'
    . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8')
    . '</h1><p>'
    . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
    . '</p><p><a href="/?p=login">Sign in</a> · <a href="/">Return to Cloud Eats</a></p></main></body></html>';
  exit;
}

function handle_search_merchants($request)
{
  $lat = isset($request['lat']) ? floatval($request['lat']) : null;
  $lng = isset($request['lng']) ? floatval($request['lng']) : null;
  $q   = isset($request['q']) ? trim($request['q']) : '';

  if ($lat === null || $lng === null) {
    http_response_code(400);
    exit(json_encode([
      'success' => false,
      'error'   => 'Latitude (lat) and Longitude (lng) are required'
    ]));
  }

  App::getInstance('neighborhub')->includeModel('merchant');
  $merchants = Merchant::searchNearby($lat, $lng, $q);
  neighborhub_record_usage_event('merchant_search', ['result_count' => count($merchants)]);
  App::getInstance('neighborhub')->includeModel('order');

  foreach ($merchants as &$merchant) {
    $merchant['operational_status'] = Merchant::getOperationalStatus($merchant);
    $fee = Order::calculateDeliveryFee(
      $merchant['latitude'],
      $merchant['longitude'],
      $lat,
      $lng
    );
    $merchant['delivery_fee'] = $fee['fee'];
    $full_address = $merchant['address'];
    if (isset($merchant['city'])) {
      $full_address .= ', ' . $merchant['city'];
    }
    if (isset($merchant['state'])) {
      $full_address .= ', ' . $merchant['state'];
    }

    $merchant['full_address'] = $full_address;
  }
  unset($merchant);

  http_response_code(200);
  exit(json_encode([
    'success'   => true,
    'count'     => count($merchants),
    'merchants' => $merchants
  ]));
}

function handle_merchant_suggestions($request)
{
  $query = $request['q'] ?? '';
  if (!is_string($query) || mb_strlen(trim($query)) < 3 || mb_strlen(trim($query)) > 160
      || !preg_match('/[^\s,]/u', $query)) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'error' => 'Enter a search between 3 and 160 characters.']));
  }
  App::getInstance('neighborhub')->includeModel('merchant');
  echo json_encode(['success' => true, 'merchants' => Merchant::searchPublicSuggestions(trim($query))]);
  exit;
}

function handle_geocode_proxy($request)
{
  $query = trim($request['q'] ?? '');
  if (mb_strlen($query) < 3 || mb_strlen($query) > 160) {
    http_response_code(400);
    exit(json_encode(['success' => false, 'error' => 'Enter an address between 3 and 160 characters.']));
  }

  $targetUrl = 'https://photon.komoot.io/api/?limit=5&lang=en&q=' . urlencode($query);
  $ch = curl_init();
  curl_setopt($ch, CURLOPT_URL, $targetUrl);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_USERAGENT, 'MediaBrain App (contact: admin@mediabrain.app)');
  curl_setopt($ch, CURLOPT_TIMEOUT, 10);

  $response = curl_exec($ch);
  $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  $payload = $response !== false ? json_decode($response, true) : null;
  if ($httpCode !== 200 || !is_array($payload)) {
    http_response_code(502);
    exit(json_encode(['success' => false, 'error' => 'Address search is temporarily unavailable.']));
  }

  $suggestions = [];
  foreach ($payload['features'] ?? [] as $feature) {
    $coordinates = $feature['geometry']['coordinates'] ?? [];
    if (count($coordinates) < 2) {
      continue;
    }

    $properties = $feature['properties'] ?? [];
    $street = trim(($properties['housenumber'] ?? '') . ' ' . ($properties['street'] ?? ''));
    $parts = array_filter([
      $properties['name'] ?? null,
      $street !== '' ? $street : null,
      $properties['postcode'] ?? null,
      $properties['city'] ?? null,
      $properties['state'] ?? null,
      $properties['country'] ?? null,
    ]);
    $suggestions[] = [
      'display_name' => implode(', ', array_unique($parts)),
      'lat' => $coordinates[1],
      'lon' => $coordinates[0],
    ];
  }

  echo json_encode($suggestions);
  exit;
}


function calculate_delivery_fee($request)
{
  $app = App::getInstance();
  $app->includeModel('order');
  $deliveryFee = Order::calculateDeliveryFee($request['merchant_lat'], $request['merchant_lon'], $request['delivery_lat'], $request['delivery_lon']);

  echo json_encode([
    'success' => true,
    'deliveryFee' => $deliveryFee,
  ]);
}

function compressOrderMetadata($cartData)
{
  $compressed = [];

  foreach ($cartData as $item) {
    $compressed[] = [
      'i' => $item['product_id'],
      'q' => $item['quantity'],
      'c' => array_filter([
        'd' => $item['customizations']['doneness'] ?? null,
        'f' => !empty($item['customizations']['free_toppings']) ? $item['customizations']['free_toppings'] : null,
        'p' => !empty($item['customizations']['premium_additions']) ? $item['customizations']['premium_additions'] : null,
        's' => $item['customizations']['size'] ?? null,
        'cr' => $item['customizations']['crust'] ?? null,
        't' => !empty($item['customizations']['toppings']) ? $item['customizations']['toppings'] : null,
      ])
    ];
  }

  $json = json_encode($compressed);

  if (strlen($json) > 500) {
    return json_encode(['warn' => 'Payload too large, check local logs']);
  }

  return $json;
}

function validateMerchantStaff($userId, $merchantId)
{
  $db = App::getInstance()->db;
  try {
    $stmt = $db->prepare(
      "SELECT id, staff_role FROM neighborhub_merchant_users
             WHERE user_id = ? AND merchant_id = ? AND status = 'active'
             ORDER BY CASE staff_role WHEN 'owner' THEN 0 WHEN 'staff' THEN 1 WHEN 'delivery' THEN 2 ELSE 3 END
             LIMIT 1"
    );
    $stmt->execute([$userId, $merchantId]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$result) {
      return false;
    }

    return $result;
  } catch (Exception $e) {
    error_log("Staff validation error: " . $e->getMessage());
    return false;
  }
}


/** Merchant notifications belong to the business; all others to the signed-in user. */
function neighborhub_can_access_notifications($userType, int $recipientId): bool
{
  $userId = (int) ($_SESSION['user']['id'] ?? 0);
  if ($userId <= 0 || $recipientId <= 0) {
    return false;
  }
  if (!empty(App::getInstance('neighborhub')->user->is_admin)) {
    return true;
  }
  return $userType === 'merchant'
    ? (bool) validateMerchantStaff($userId, $recipientId)
    : $recipientId === $userId;
}

function neighborhub_notification_recipient($request, $userType): int
{
  if ($userType !== 'merchant') {
    return (int) ($_SESSION['user']['id'] ?? 0);
  }
  $merchantId = intval($request['merchant_id'] ?? 0);
  if (!neighborhub_can_access_notifications($userType, $merchantId)) {
    send_json_response(['success' => false, 'error' => 'You do not have access to these notifications'], 403);
  }
  return $merchantId;
}

function neighborhub_require_notification(int $notificationId): void
{
  $notification = Notification::getById($notificationId);
  if (!$notification || !neighborhub_can_access_notifications(
    $notification['recipient_type'],
    (int) $notification['recipient_id']
  )) {
    send_json_response(['success' => false, 'error' => 'You do not have access to this notification'], 403);
  }
}

function neighborhub_order_roles($order, $trackingToken = null): array
{
  if (!$order) {
    return [];
  }
  $app = App::getInstance('neighborhub');
  return Order::getViewerRoles(
    $order,
    (int) ($_SESSION['user']['id'] ?? 0),
    !empty($app->user->is_admin),
    $trackingToken
  );
}

/** Stops the request unless the viewer holds one of the allowed roles. */
function neighborhub_require_order_role($order, array $allowed, $trackingToken = null): array
{
  $roles = neighborhub_order_roles($order, $trackingToken);
  // Same response for a missing order, so IDs cannot be probed
  if (!array_intersect($roles, $allowed)) {
    send_json_response(['success' => false, 'error' => 'You do not have access to this order'], 403);
  }
  return $roles;
}

function handle_get_order($request)
{
  $app = App::getInstance();
  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;

  if (!$orderId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id parameter is required'
    )));
  }

  $app->includeModel('order');
  $app->includeModel('merchant');
  $order = Order::getOrderById($orderId);
  neighborhub_require_order_role($order, ['admin', 'customer', 'token', 'merchant', 'courier'], $request['tracking_token'] ?? null);

  $merchant = Merchant::getMerchantById($order['merchant_id']);
  unset($order['tracking_token'], $order['stripe_payment_intent_id']);
  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order' => $order,
    // The full merchant record holds private settings, including payment keys
    'merchant' => $merchant ? [
      'id' => $merchant->id ?? null,
      'business_name' => $merchant->business_name ?? '',
      'phone' => $merchant->phone ?? '',
      'address' => $merchant->address ?? '',
      'city' => $merchant->city ?? '',
      'state' => $merchant->state ?? '',
      'zip_code' => $merchant->zip_code ?? '',
      'store_hours' => $merchant->store_hours ?? [],
      // From the coordinate columns: the POINT column is binary and cannot be JSON encoded
      'location' => isset($merchant->latitude, $merchant->longitude)
        ? ['latitude' => (float) $merchant->latitude, 'longitude' => (float) $merchant->longitude]
        : null,
    ] : null
  )));
}

function handle_list_customer_orders($request)
{
  
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');
  $app->includeModel('customer');

  // FIX: point parameters safely to $request context workspace
  $customerId = isset($request['customer_id']) ? intval($request['customer_id']) : null;
  $state = isset($request['state']) ? sanitize_text_field($request['state']) : null;
  $limit = isset($request['limit']) ? intval($request['limit']) : 50;
  $offset = isset($request['offset']) ? intval($request['offset']) : 0;

  if ((int)$customerId == 0) {
    http_response_code(200);
    exit(json_encode(array(
      'success' => true,
      'orders' => array(),
      'count' => 0
    )));
  }

  $customer = Customer::getCustomerById($customerId);

  if ((int)$customer->user_id !== (int)$app->user->id && $_SESSION['user']['role'] !== 'admin') {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'You can only view your own orders'
    )));
  }

  $orders = ($app->user->id) ? Order::getOrdersByCustomerId($customerId, $state, $limit, $offset) : array();

  if ($orders === false) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to retrieve orders'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'orders' => $orders,
    'count' => count($orders)
  )));
}

function neighborhub_pos_context(array $request): array
{
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json_response(['success' => false, 'error' => 'POST is required.'], 405);
  }
  $merchantId = filter_var($request['merchant_id'] ?? null, FILTER_VALIDATE_INT);
  if (!$merchantId || $merchantId < 1) {
    send_json_response(['success' => false, 'error' => 'A valid merchant is required.'], 400);
  }
  $app = App::getInstance('neighborhub');
  $userId = (int) $_SESSION['user']['id'];
  if (!validateMerchantStaff($userId, $merchantId) && empty($app->user->is_admin)) {
    send_json_response(['success' => false, 'error' => 'Merchant staff access is required.'], 403);
  }
  $app->includeModel('merchant');
  $app->includeModel('menu');
  $app->includeClass('WalkInCheckout');
  return [$app, $merchantId, $userId];
}

function handle_quote_pos_order(array $request): void
{
  [$app, $merchantId, $userId] = neighborhub_pos_context($request);
  try {
    $merchant = Merchant::getMerchantById($merchantId);
    if (!$merchant) {
      send_json_response(['success' => false, 'error' => 'Merchant not found.'], 404);
    }
    $quote = (new WalkInCheckout($app->db))->quote($merchantId, $userId, $request, !empty($merchant->sandbox_mode));
    send_json_response(['success' => true, 'quote' => $quote]);
  } catch (InvalidArgumentException $exception) {
    send_json_response(['success' => false, 'error' => $exception->getMessage()], 400);
  } catch (DomainException $exception) {
    send_json_response(['success' => false, 'error' => $exception->getMessage()], 409);
  } catch (Throwable $exception) {
    error_log('Walk-in POS quote failed: ' . $exception->getMessage());
    send_json_response(['success' => false, 'error' => 'Unable to prepare the POS quote. No payment should be collected.'], 500);
  }
}

function handle_create_pos_order(array $request): void
{
  [$app, $merchantId, $userId] = neighborhub_pos_context($request);
  if (($request['payment_confirmed'] ?? null) !== true || !is_string($request['quote_id'] ?? null)) {
    send_json_response(['success' => false, 'error' => 'A quote and explicit payment confirmation are required.'], 400);
  }
  try {
    $quote = (new WalkInCheckout($app->db))->complete($merchantId, $userId, $request['quote_id']);
    send_json_response(['success' => true, 'order' => $quote]);
  } catch (InvalidArgumentException $exception) {
    send_json_response(['success' => false, 'error' => $exception->getMessage()], 400);
  } catch (DomainException $exception) {
    send_json_response(['success' => false, 'error' => $exception->getMessage()], 409);
  } catch (Throwable $exception) {
    error_log('Walk-in POS order recording failed: ' . $exception->getMessage());
    send_json_response([
      'success' => false,
      'error' => 'The order could not be confirmed. Do not collect payment again; retry this same checkout or contact support.',
    ], 500);
  }
}

function handle_complete_walk_in(array $request): void
{
  [$app, $merchantId] = neighborhub_pos_context($request);
  $orderId = filter_var($request['order_id'] ?? null, FILTER_VALIDATE_INT);
  if (!$orderId || $orderId < 1) {
    send_json_response(['success' => false, 'error' => 'A valid order is required.'], 400);
  }
  try {
    $statement = $app->db->prepare(
      "UPDATE neighborhub_orders SET state = 'DELIVERED', delivered_at = NOW(), updated_at = NOW()
       WHERE id = ? AND merchant_id = ? AND order_type = 'WALK_IN'
         AND delivery_requested = 0 AND state = 'READY_FOR_PICKUP'"
    );
    $statement->execute([$orderId, $merchantId]);
    if ($statement->rowCount() !== 1) {
      send_json_response(['success' => false, 'error' => 'Walk-in order is not ready for handoff.'], 409);
    }
    neighborhub_record_usage_event('order_state_changed', [
      'from_state' => 'READY_FOR_PICKUP',
      'to_state' => 'DELIVERED',
    ], 'order-state-' . $orderId . '-DELIVERED', $merchantId);
    send_json_response(['success' => true, 'message' => 'Walk-in order handed to customer.']);
  } catch (Throwable $exception) {
    error_log('Walk-in handoff failed: ' . $exception->getMessage());
    send_json_response(['success' => false, 'error' => 'Unable to record the walk-in handoff.'], 500);
  }
}

function handle_confirm_order($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('merchant');
  $app->includeModel('order');

  $vaultApp = App::getInstance('vault');
  $vaultApp->includeModel('vault');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  //$merchant = Merchant::getMerchantById($merchantId);

  if (!$orderId || !$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id and merchant_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $order = Order::getOrderById($orderId);
  if (!$order) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order not found'
    )));
  }

  if ($order['merchant_id'] !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order does not belong to this merchant'
    )));
  }

  $holodeckDelivery = getenv('HOLODECK_INSTANCE') === '1'
    && ($order['order_type'] ?? '') === 'ONLINE';
  if (getenv('HOLODECK_INSTANCE') === '1' && !$holodeckDelivery
      && ((!empty($order['stripe_payment_intent_id']) && $order['stripe_payment_intent_id'] !== '{}')
        || ($order['order_type'] ?? '') !== 'WALK_IN')) {
    error_log('Holodeck blocked a payment or Vault deposit during order confirmation.');
    send_json_response(['success' => false, 'error' => 'Holodeck cannot capture payments or deposit funds.'], 409);
  }

  // --- NEW: CAPTURE STRIPE AUTHORIZATION ---
  if (!$holodeckDelivery && empty($order['sandbox_mode']) && !empty($order['stripe_payment_intent_id']) && $order['stripe_payment_intent_id'] !== '{}') {
    if (getenv('HOLODECK_INSTANCE') === '1') {
      error_log('Holodeck blocked a Stripe capture during order confirmation.');
      send_json_response(['success' => false, 'error' => 'Holodeck cannot capture payments.'], 409);
    }
    try {
      // Ensure API key is configured
      $stripe_key = getenv('STRIPE_SECRET_KEY');
      \Stripe\Stripe::setApiKey($stripe_key);

      $intent = \Stripe\PaymentIntent::retrieve($order['stripe_payment_intent_id']);

      // Only capture if it's currently sitting in requires_capture status
      if ($intent->status === 'requires_capture') {

        $intent->capture();
      }
    } catch (\Exception $e) {
      error_log("Stripe Capture Failed for Order {$orderId}: " . $e->getMessage());
      http_response_code(500);
      exit(json_encode(array(
        'success' => false,
        'error' => 'Payment capture failed: ' . $e->getMessage()
      )));
    }
  }

  if ($holodeckDelivery) {
    try {
      $result = Order::confirmHolodeckDelivery($orderId, $merchantId);
    } catch (Throwable $exception) {
      error_log('Holodeck delivery confirmation failed: ' . $exception->getMessage());
      send_json_response(['success' => false, 'error' => 'Unable to confirm the simulated delivery.'], 500);
    }
    if (!$result) {
      send_json_response(['success' => false, 'error' => 'Holodeck requires a pending sandbox manual-delivery order without a payment intent.'], 409);
    }
  } else {
    $result = Order::confirmOrder($orderId);
  }
  $order = Order::getOrderById($orderId);

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to confirm order'
    )));
  }

  if (!$holodeckDelivery && ($order['order_type'] ?? '') !== 'WALK_IN' && empty($order['sandbox_mode'])) {
    if (getenv('HOLODECK_INSTANCE') === '1') {
      error_log('Holodeck blocked a Vault deposit after order confirmation.');
      send_json_response(['success' => false, 'error' => 'Order confirmed, but Holodeck blocked the Vault deposit.'], 500);
    }
    Vault::addFundsToUser(1, $order['total_amount'], "Customer Payment Deposit for Order #{$order['id']}");
  }
  $new_card = render('components/cards/confirmed_order_card.php', array('order' => $order), true);

  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => 'PENDING_CONFIRMATION',
    'to_state' => 'CONFIRMED',
  ], 'order-state-' . $orderId . '-CONFIRMED');

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'message' => 'Order confirmed successfully',
    'card' => $new_card,
  )));
}

function handle_deny_order($request)
{
  $app = App::getInstance();
  $app->includeModel('merchant');
  $app->includeModel('order');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $cancellationReason = isset($request['cancellation_reason']) ? trim($request['cancellation_reason']) : 'Denied by merchant';

  $merchant = Merchant::getMerchantById($merchantId);

  if (!$orderId || !$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id and merchant_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $order = Order::getOrderById($orderId);
  if (!$order) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order not found'
    )));
  }

  if ($order['merchant_id'] !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order does not belong to this merchant'
    )));
  }

  $manualPayment = ($order['order_type'] ?? '') === 'WALK_IN' && empty($order['sandbox_mode']);
  if ($manualPayment && ($request['manual_refund_acknowledged'] ?? null) !== true) {
    send_json_response([
      'success' => false,
      'error' => 'Any cash or external-terminal refund must be handled manually before cancelling this order.',
    ], 409);
  }

  // --- STRIPE PAYMENT CLEANUP (Cancel Authorization or Refund) ---
  if (!empty($order['stripe_payment_intent_id']) && $order['stripe_payment_intent_id'] !== '{}') {
    try {
      $stripe_key = getenv('STRIPE_SECRET_KEY');
      \Stripe\Stripe::setApiKey($stripe_key);

      $intent = \Stripe\PaymentIntent::retrieve($order['stripe_payment_intent_id']);

      if ($intent->status === 'requires_capture') {
        $intent->cancel();
      } elseif ($intent->status === 'succeeded') {
        \Stripe\Refund::create([
          'payment_intent' => $order['stripe_payment_intent_id']
        ]);
      }
    } catch (\Exception $e) {
      error_log("Stripe Cancellation/Refund Failed for Order {$orderId}: " . $e->getMessage());
      http_response_code(500);
      exit(json_encode(array(
        'success' => false,
        'error' => 'Payment release failed: ' . $e->getMessage()
      )));
    }
  }

  // Update order status in database
  $result = Order::denyOrder($orderId, $cancellationReason);

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to deny order'
    )));
  }

  neighborhub_record_usage_event('order_cancelled', [
    'actor_role' => !empty($_SESSION['user']['is_admin']) || !empty($app->user->is_admin) ? 'admin' : 'merchant',
  ], 'order-cancelled-' . $orderId);
  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => 'PENDING_CONFIRMATION',
    'to_state' => 'CANCELLED',
  ], 'order-state-' . $orderId . '-CANCELLED');

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'message' => $manualPayment
      ? 'Order denied. Any refund must be handled manually.'
      : (!empty($order['sandbox_mode']) ? 'Sandbox order denied; no payment was collected.' : 'Order denied successfully and funds released')
  )));
}

function handle_revert_order_status($request)
{
  $app = App::getInstance();
  $app->includeModel('order');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $revertToState = isset($request['revert_to']) ? sanitize_text_field($request['revert_to']) : null;

  if (!$orderId || !$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id and merchant_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $order = Order::getOrderById($orderId);
  if (!$order) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order not found'
    )));
  }

  if ($order['merchant_id'] !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order does not belong to this merchant'
    )));
  }

  $result = Order::revertOrderStatus($orderId, $revertToState);

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to revert order status'
    )));
  }

  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => $order['state'],
    'to_state' => $revertToState,
  ], 'order-state-' . $orderId . '-' . $revertToState);

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'message' => 'Order status reverted successfully'
  )));
}

function handle_admin_save_courier($request)
{
  $app = App::getInstance('neighborhub');
  $db = $app->db;
  $app->includeModel('courier');

  if (empty($_SESSION['user']['is_admin']) && !$app->user->is_admin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Administrative privileges required.']);
    exit;
  }

  $courierId   = intval($request['id'] ?? 0);
  $ownerEmail  = trim($request['user_email'] ?? '');

  if (empty($ownerEmail)) {
    echo json_encode(['success' => false, 'error' => 'User account email is required.']);
    exit;
  }

  $courierData = [
    'business_name' => trim($request['business_name'] ?? ''),
    'phone'         => trim($request['phone'] ?? ''),
    'vehicle_type'  => $request['vehicle_type'] ?? 'WALKING',
    'status'        => $request['status'] ?? 'offline'
  ];

  if (empty($courierData['business_name']) || empty($courierData['phone'])) {
    echo json_encode(['success' => false, 'error' => 'Missing operational profile field information.']);
    exit;
  }

  try {
    $userQuery = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $userQuery->execute([$ownerEmail]);
    $userRow = $userQuery->fetch(PDO::FETCH_ASSOC);

    if (!$userRow) {
      echo json_encode(['success' => false, 'error' => "No registered system account found matching: {$ownerEmail}"]);
      exit;
    }

    $targetUserId = intval($userRow['id']);
    $courierData['user_id'] = $targetUserId;

    if ($courierId > 0) {
      $stmt = $db->prepare("
                    UPDATE neighborhub_couriers 
                    SET business_name = ?, phone = ?, vehicle_type = ?, status = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
      $success = $stmt->execute([
        $courierData['business_name'],
        $courierData['phone'],
        $courierData['vehicle_type'],
        $courierData['status'],
        $courierId
      ]);
    } else {
      if (Courier::getCourierByUserId($targetUserId)) {
        echo json_encode(['success' => false, 'error' => 'This user account email already has a courier profile registered.']);
        exit;
      }
      $success = Courier::create($courierData);
    }

    echo json_encode(['success' => (bool)$success]);
  } catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Server lookup error: ' . $e->getMessage()]);
  }
  exit;
}

function handle_get_pending_orders($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;

  if (!$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id parameter is required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $pendingConfirmOrders = Order::getOrdersByMerchantId($merchantId, 'PENDING_CONFIRMATION', 50, 0, true, 'components/cards/pending_order_card.php');
  $confirmedOrders = Order::getOrdersByMerchantId($merchantId, 'CONFIRMED', 50, 0, true, 'components/cards/confirmed_order_card.php');
  $readyOrders = Order::getOrdersByMerchantId($merchantId, 'READY_FOR_PICKUP', 50, 0, true, 'components/cards/ready_order_card.php');
  
  // 🌟 NEW: Include scheduled orders in the active orders list
  // These orders were created when merchant was offline and are waiting for acceptance
  $scheduledOrders = Order::getOrdersByMerchantId($merchantId, 'SCHEDULED_PENDING', 50, 0, true, 'components/cards/scheduled_order_card.php');

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'orders' => array(
      'pending' => $pendingConfirmOrders,
      'scheduled' => $scheduledOrders,
      'confirmed' => $confirmedOrders,
      'ready' => $readyOrders,
    ),
    'count' => count($pendingConfirmOrders) + count($scheduledOrders) + count($confirmedOrders) + count($readyOrders),
  )));
}

// 🌟 NEW: Get scheduled orders waiting for merchant to come online
function handle_get_scheduled_orders($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;

  if (!$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id parameter is required'
    )));
  }

  // Verify staff authorization
  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  // 🌟 KEY: Get all SCHEDULED_PENDING orders for this merchant
  // These are orders placed when merchant was offline
  $scheduledOrders = Order::getOrdersByMerchantId(
    $merchantId, 
    'SCHEDULED_PENDING',    // Scheduled state
    50,                      // Limit
    0,                       // Offset
    true,                    // Include HTML rendering
    'components/cards/scheduled_order_card.php'  // Card template
  );

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'orders' => $scheduledOrders,
    'count' => count($scheduledOrders),
    'message' => 'Scheduled orders ready for acceptance'
  )));
}

function handle_get_guest_orders($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  $tokens = [];
  
  // Try to get tokens from POST request body first (new localStorage method)
  if (!empty($request['tokens']) && is_array($request['tokens'])) {
    $tokens = $request['tokens'];
  } else {
    // Fallback to query params for backward compatibility
    $tokensParam = isset($_GET['tokens']) ? json_decode($_GET['tokens'], true) : [];
    if (is_array($tokensParam)) {
      $tokens = $tokensParam;
    }
  }

  // Filter and validate tokens (security: prevent empty strings, limit to 5)
  $tokens = array_filter(
    array_slice($tokens, 0, 5),
    function ($t) {
      return is_string($t) && !empty(trim($t));
    }
  );

  $orders = !empty($tokens) ? Order::getOrdersByTrackingTokens($tokens) : [];

  exit(json_encode(array(
    'success' => true,
    'orders' => $orders
  )));
}

/**
 * 🌟 NEW: Get customer's scheduled orders
 * Used by customer-facing scheduled orders page for AJAX polling
 */
function handle_get_customer_scheduled_orders($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');
  $app->includeModel('customer');

  // Get customer from current session
  $userId = $app->user->id ?? null;
  if (!$userId) {
    http_response_code(401);
    exit(json_encode(array(
      'success' => false,
      'error' => 'User must be logged in'
    )));
  }

  $customer = Customer::getCustomerByUserId($userId);
  if (!$customer) {
    http_response_code(401);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Customer not found'
    )));
  }

  $customerId = $customer->id ?? null;
  if (!$customerId) {
    http_response_code(401);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Customer ID invalid'
    )));
  }

  try {
    // Get all scheduled orders for this customer
    $pdo = $app->getDatabase();
    $stmt = $pdo->prepare('
      SELECT 
        o.id,
        o.order_number,
        o.customer_id,
        o.merchant_id,
        o.total_amount,
        o.subtotal_amount,
        o.delivery_fee,
        o.processing_fee,
        o.scheduled_for,
        o.scheduled_status,
        o.scheduled_reason,
        o.created_at,
        o.delivery_address,
        m.name as merchant_name,
        c.name as customer_name
      FROM neighborhub_orders o
      LEFT JOIN neighborhub_merchants m ON o.merchant_id = m.id
      LEFT JOIN neighborhub_customers c ON o.customer_id = c.id
      WHERE o.customer_id = ? 
        AND o.scheduled_status = ?
      ORDER BY o.created_at DESC
      LIMIT 50
    ');
    $stmt->execute([$customerId, 'active']);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch items for each order
    foreach ($orders as &$order) {
      $itemStmt = $pdo->prepare('
        SELECT 
          id, product_id, product_name, quantity, 
          price_at_order, meta, category_name, category_status
        FROM neighborhub_order_items
        WHERE order_id = ?
      ');
      $itemStmt->execute([$order['id']]);
      $order['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    http_response_code(200);
    exit(json_encode(array(
      'success' => true,
      'data' => $orders,
      'count' => count($orders)
    )));
  } catch (Exception $e) {
    error_log('handle_get_customer_scheduled_orders error: ' . $e->getMessage());
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to retrieve scheduled orders'
    )));
  }
}

/**
 * 🌟 NEW: Get status updates for scheduled orders (polling endpoint)
 * Lightweight endpoint that only returns status changes without full order details
 */
function handle_get_scheduled_orders_status($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  $customerId = isset($_SESSION['customer_id']) ? intval($_SESSION['customer_id']) : null;
  $orderIds = isset($request['order_ids']) ? (array)$request['order_ids'] : [];

  if (!$customerId || empty($orderIds)) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Invalid request parameters'
    )));
  }

  try {
    // Convert order IDs to integers for safety
    $orderIds = array_map('intval', $orderIds);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $pdo = $app->getDatabase();
    $stmt = $pdo->prepare("
      SELECT 
        id,
        order_number,
        scheduled_status,
        scheduled_for,
        updated_at
      FROM neighborhub_orders
      WHERE customer_id = ? 
        AND id IN ($placeholders)
        AND order_status = ?
    ");

    $params = array_merge([$customerId], $orderIds, ['SCHEDULED_PENDING']);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    http_response_code(200);
    exit(json_encode(array(
      'success' => true,
      'data' => $orders,
      'count' => count($orders)
    )));
  } catch (Exception $e) {
    error_log('handle_get_scheduled_orders_status error: ' . $e->getMessage());
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to retrieve order status'
    )));
  }
}

function handle_update_product_availability($request)
{
  $app = App::getInstance();
  $app->includeModel('product');

  $productId = isset($request['product_id']) ? intval($request['product_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $isAvailable = isset($request['is_available']) ? intval($request['is_available']) : null;

  if (!$productId || !$merchantId || $isAvailable === null) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'product_id, merchant_id, and is_available parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $product = Product::getProductById($productId);

  if (!$product) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Product not found'
    )));
  }

  if (intval($product['merchant_id']) !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Product does not belong to this merchant'
    )));
  }

  $result = Product::updateAvailability($productId, (bool)$isAvailable);

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to update product availability'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'product_id' => $productId,
    'is_available' => (bool)$isAvailable,
    'message' => 'Product availability updated successfully'
  )));
}

function handle_get_available_jobs($request)
{
  $app = App::getInstance();
  $app->includeModel('order');

  $courierStmt = $app->db->prepare("SELECT id FROM neighborhub_couriers WHERE user_id = ?");
  $courierStmt->execute([(int) $_SESSION['user']['id']]);
  if (!$courierStmt->fetchColumn() && empty($app->user->is_admin)) {
    send_json_response(['success' => false, 'error' => 'You are not registered as a courier'], 403);
  }

  $limit = isset($request['limit']) ? intval($request['limit']) : 50;
  $offset = isset($request['offset']) ? intval($request['offset']) : 0;

  $jobs = Order::getAvailableOrders($limit, $offset, false, 'components/cards/courier_ready_card.php');

  if ($jobs === false) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to retrieve available jobs'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'jobs' => $jobs,
    'count' => count($jobs)
  )));
}

function handle_accept_delivery($request)
{
  $app = App::getInstance();
  $db = $app->db;
  $app->includeModel('order');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;

  if (!$orderId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id parameter is required'
    )));
  }

  $courierStmt = $db->prepare(
    "SELECT id FROM neighborhub_couriers WHERE user_id = ?"
  );
  $courierStmt->execute([$_SESSION['user']['id']]);
  $courier = $courierStmt->fetch(PDO::FETCH_ASSOC);

  if (!$courier) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'You are not registered as a courier'
    )));
  }

  $courierId = $courier['id'];
  $result = Order::acceptDeliveryJob($orderId, $courierId);

  if (!$result) {
    http_response_code(409);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order is not available for delivery or has already been accepted'
    )));
  }

  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => 'READY_FOR_PICKUP',
    'to_state' => 'IN_TRANSIT',
  ], 'order-state-' . $orderId . '-IN_TRANSIT');

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'courier_id' => $courierId,
    'message' => 'Delivery accepted successfully'
  )));
}

/**
 * Courier position for the order's own customer (session) or tracking-link holder,
 * only while the delivery is in transit.
 */
function handle_get_courier_location(array $request): void
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  $tracking = Order::getCourierTracking((int) ($request['order_id'] ?? 0));
  $token = $request['tracking_token'] ?? null;
  $userId = (int) ($_SESSION['user']['id'] ?? 0);

  $hasToken = $tracking && is_string($token) && !empty($tracking['tracking_token'])
    && hash_equals($tracking['tracking_token'], $token);
  $isOwner = $tracking && $userId > 0 && $tracking['customer_user_id'] === $userId;

  // Same response for a missing order, so IDs cannot be probed
  if (!$hasToken && !$isOwner) {
    send_json_response(['success' => false, 'error' => 'You cannot track this order'], 403);
  }

  if ($tracking['state'] !== 'IN_TRANSIT') {
    send_json_response(['success' => true, 'available' => false]);
  }

  send_json_response([
    'success' => true,
    'available' => true,
    'courier' => $tracking['courier'],
    'destination' => $tracking['destination'],
    'arrived' => $tracking['arrived_at'] !== null,
  ]);
}

function handle_update_location($request)
{
  $app = App::getInstance();
  $db = $app->db;
  $app->includeModel('courier');

  $latitude = isset($request['latitude']) ? floatval($request['latitude']) : null;
  $longitude = isset($request['longitude']) ? floatval($request['longitude']) : null;
  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;
  $courierUserId = $app->user->id;
  $statusUpdate = isset($request['status_update']) ? sanitize_text_field($request['status_update']) : null;

  if ($latitude === null || $longitude === null) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'latitude and longitude parameters are required'
    )));
  }

  if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Invalid coordinates: latitude must be -90 to 90, longitude must be -180 to 180'
    )));
  }

  $courierStmt = $db->prepare(
    "SELECT id FROM neighborhub_couriers WHERE user_id = ?"
  );
  $courierStmt->execute([$courierUserId]);
  $courier = $courierStmt->fetch(PDO::FETCH_ASSOC);

  if (!$courier) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'You are not registered as a courier'
    )));
  }

  $courierId = $courier['id'];
  $locationUpdated = Courier::updateLocation($courierId, $latitude, $longitude);

  if (!$locationUpdated) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to update location'
    )));
  }

  if ($orderId) {
    $trackingStmt = $db->prepare(
      "INSERT INTO neighborhub_delivery_tracking 
            (order_id, courier_id, latitude, longitude, status_update, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())"
    );

    try {
      $trackingStmt->execute([
        $orderId,
        $courierId,
        $latitude,
        $longitude,
        $statusUpdate
      ]);
    } catch (Exception $e) {
      error_log("Tracking history insert failed: " . $e->getMessage());
    }
  }

  $arrivedOrderIds = [];
  try {
    $app->includeModel('order');
    $arrivedOrderIds = Order::detectCourierArrival(
      $courierId,
      $latitude,
      $longitude,
      floatval($request['accuracy'] ?? 0)
    );
    foreach ($arrivedOrderIds as $arrivedOrderId) {
      neighborhub_notify_courier_arrived($arrivedOrderId);
    }
  } catch (Exception $e) {
    error_log("Arrival detection failed: " . $e->getMessage());
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'courier_id' => $courierId,
    'latitude' => $latitude,
    'longitude' => $longitude,
    'arrived_order_ids' => $arrivedOrderIds,
    'message' => 'Location updated successfully'
  )));
}

function handle_mark_arrived($request)
{
  $app = App::getInstance();
  $db = $app->db;
  $app->includeModel('order');

  $orderId = intval($request['order_id'] ?? 0);
  if (!$orderId) {
    send_json_response(['success' => false, 'error' => 'order_id parameter is required'], 400);
  }

  $courierStmt = $db->prepare("SELECT id FROM neighborhub_couriers WHERE user_id = ?");
  $courierStmt->execute([$app->user->id]);
  $courierId = $courierStmt->fetchColumn();
  if (!$courierId) {
    send_json_response(['success' => false, 'error' => 'You are not registered as a courier'], 403);
  }

  $order = Order::getOrderById($orderId);
  if (!$order || (int)$order['courier_id'] !== (int)$courierId) {
    send_json_response(['success' => false, 'error' => 'This order is not assigned to you'], 403);
  }
  if ($order['state'] !== 'IN_TRANSIT') {
    send_json_response(['success' => false, 'error' => 'This delivery is not in transit'], 409);
  }

  if (Order::markArrived($orderId, $courierId, 'manual')) {
    neighborhub_notify_courier_arrived($orderId);
  }

  send_json_response(['success' => true, 'order_id' => $orderId]);
}

function neighborhub_notify_courier_arrived($orderId)
{
  $app = App::getInstance();
  $app->includeModel('notification');

  $stmt = $app->db->prepare(
    "SELECT c.user_id, o.order_number
     FROM neighborhub_orders o
     INNER JOIN neighborhub_customers c ON c.id = o.customer_id
     WHERE o.id = ?"
  );
  $stmt->execute([$orderId]);
  $recipient = $stmt->fetch(PDO::FETCH_ASSOC);

  // Guests have no account to notify; they see the order status change instead.
  if (!empty($recipient['user_id'])) {
    Notification::create(
      $recipient['user_id'],
      'customer',
      'courier_arrived',
      'Your courier has arrived',
      "Your courier is at the delivery address for order #{$recipient['order_number']}.",
      $orderId,
      '/?app=neighborhub&view=customer&p=dashboard',
      'place',
      'high'
    );
  }
}

function get_admin_live_tracking_metrics()
{
  try {
    $db = App::getInstance()->db;

    $couriersStmt = $db->query(
      "SELECT id, business_name, phone, status, latitude, longitude, last_location_update 
             FROM neighborhub_couriers 
             WHERE status IN ('available', 'on_delivery')"
    );
    $couriers = $couriersStmt->fetchAll(PDO::FETCH_ASSOC);

    $merchantsStmt = $db->query(
      "SELECT id, business_name, address, latitude, longitude 
             FROM neighborhub_merchants 
             WHERE status = 'active'"
    );
    $merchants = $merchantsStmt->fetchAll(PDO::FETCH_ASSOC);

    $ordersStmt = $db->query(
      "SELECT id, order_number, merchant_id, courier_id, state, pickup_address, delivery_address 
             FROM neighborhub_orders 
             WHERE state IN ('READY_FOR_PICKUP', 'IN_TRANSIT') AND delivery_requested = 1"
    );
    $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
      'success'  => true,
      'couriers' => $couriers,
      'merchants' => $merchants,
      'orders'   => $orders
    ]);
    exit;
  } catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
  }
}

function handle_upload_delivery_proof($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  $orderId = (int)($request['order_id'] ?? 0);
  if (!$orderId) {
    send_json_response(['success' => false, 'error' => 'order_id parameter is required'], 400);
  }

  $courierStmt = $app->db->prepare("SELECT id FROM neighborhub_couriers WHERE user_id = ?");
  $courierStmt->execute([(int)$_SESSION['user']['id']]);
  $courierId = (int)$courierStmt->fetchColumn();
  if (!$courierId) {
    send_json_response(['success' => false, 'error' => 'You are not registered as a courier'], 403);
  }

  $orderStmt = $app->db->prepare(
    "SELECT id, merchant_id, courier_id, state
     FROM neighborhub_orders
     WHERE id = ?"
  );
  $orderStmt->execute([$orderId]);
  $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
  if (!$order) {
    send_json_response(['success' => false, 'error' => 'Order not found'], 404);
  }
  if ((int)$order['courier_id'] !== $courierId) {
    send_json_response(['success' => false, 'error' => 'This order is not assigned to you'], 403);
  }
  if ($order['state'] !== 'IN_TRANSIT') {
    send_json_response(['success' => false, 'error' => 'This order is no longer in transit'], 409);
  }
  if (!isset($_FILES['delivery_photo']) || $_FILES['delivery_photo']['error'] !== UPLOAD_ERR_OK) {
    send_json_response(['success' => false, 'error' => 'Choose a delivery photo to upload'], 400);
  }

  $photo = $_FILES['delivery_photo'];
  if ((int)$photo['size'] <= 0 || (int)$photo['size'] > 5 * 1024 * 1024) {
    send_json_response(['success' => false, 'error' => 'The photo must be no larger than 5 MB'], 400);
  }
  $imageInfo = @getimagesize($photo['tmp_name']);
  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mimeType = $finfo->file($photo['tmp_name']);
  $extensionsByMime = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
  ];
  if (!$imageInfo || !isset($extensionsByMime[$mimeType]) || $imageInfo['mime'] !== $mimeType) {
    send_json_response(['success' => false, 'error' => 'Upload a valid JPEG, PNG, or WebP photo'], 400);
  }
  $photo['name'] = 'delivery-proof.' . $extensionsByMime[$mimeType];
  $photo['type'] = $mimeType;

  $uploadedUrls = Order::uploadOrderImages(
    $orderId,
    (int)$order['merchant_id'],
    $photo,
    'delivery_proof'
  );
  if (!$uploadedUrls) {
    error_log("Failed to upload delivery proof for order " . $orderId);
    send_json_response(['success' => false, 'error' => 'The delivery photo could not be saved'], 500);
  }

  send_json_response(['success' => true, 'image_url' => $uploadedUrls[0]]);
}

function handle_complete_delivery($request)
{
  $app = App::getInstance();
  $db = $app->db;
  $app->includeModel('merchant');
  $app->includeModel('order');
  $app->includeModel('courier');

  $vaultApp = App::getInstance('vault');
  $vaultApp->includeModel('vault');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;

  if (!$orderId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id parameter is required'
    )));
  }

  $courierStmt = $db->prepare(
    "SELECT id FROM neighborhub_couriers WHERE user_id = ?"
  );
  $courierStmt->execute([$_SESSION['user']['id']]);
  $courier = $courierStmt->fetch(PDO::FETCH_ASSOC);

  if (!$courier) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'You are not registered as a courier'
    )));
  }

  $courierId = $courier['id'];

  $order = Order::getOrderById($orderId);
  if (!$order) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order not found'
    )));
  }

  if ((int)$order['courier_id'] !== (int)$courierId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'This order is not assigned to you'
    )));
  }

  $deliveryMethod = $request['delivery_method'] ?? '';
  if (!in_array($deliveryMethod, ['left_at_door', 'handed_to_customer'], true)) {
    send_json_response(['success' => false, 'error' => 'Choose a valid delivery confirmation method'], 400);
  }
  if ($deliveryMethod === 'left_at_door') {
    $proofStmt = $db->prepare(
      "SELECT id
       FROM neighborhub_images
       WHERE parent_type = 'order' AND parent_id = ? AND type = 'delivery_proof'
       LIMIT 1"
    );
    $proofStmt->execute([$orderId]);
    if (!$proofStmt->fetchColumn()) {
      send_json_response([
        'success' => false,
        'error' => 'Upload a delivery photo before marking this order as delivered'
      ], 400);
    }
  }

  $deliveryCompleted = Order::completeDelivery($orderId, $deliveryMethod);

  if (!$deliveryCompleted) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to complete delivery'
    )));
  }

  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => 'IN_TRANSIT',
    'to_state' => 'DELIVERED',
  ], 'order-state-' . $orderId . '-DELIVERED');

  Courier::incrementDeliveryCount($courierId);

  $merchantId = $order['merchant_id'];
  $merchant = Merchant::getMerchantById($merchantId);

  // If the merchant does not have a Stripe API key, we will handle the funds in our platform's central vault.
  if (!$merchant->stripe_api_key) {
    // ============================================================================
    // 📊 TRUSTED FINANCIAL SPLIT MANAGEMENT ENGINE
    // ============================================================================
    // 1. Ensure subtotal is a float
    $merchantSubtotal = floatval($order['subtotal_amount']);

    // 2. Fetch the percentage rate
    $merchantAppFeePercent = floatval($merchant->platform_fee_rate) / 100;

    // 3. Calculate percentage cut
    $appFeeCutFromMerchant = round($merchantSubtotal * $merchantAppFeePercent, 2);

    // 4. Add the flat fee ($0.30) if it exists
    if (!empty($merchant->platform_flat_fee) && floatval($merchant->platform_flat_fee) > 0) {
      $appFeeCutFromMerchant = $appFeeCutFromMerchant + floatval($merchant->platform_flat_fee);
    }

    // 5. Final Payout
    $deliveryFee = floatval($order['delivery_fee']);
    $finalMerchantPayout = $merchantSubtotal - $appFeeCutFromMerchant + $deliveryFee;

    if (!empty($order['tips'])) {
      $finalMerchantPayout = $finalMerchantPayout + floatval($order['tips']);
    }

    /*
    error_log('--------------------------------------------------------------------------');
    error_log(print_r($merchant, true));
    error_log(print_r($order, true));
    error_log('$merchantSubtotal = ' . $merchantSubtotal);
    error_log('$appFeeCutFromMerchant = ' . $appFeeCutFromMerchant);
    error_log('$deliveryFee = ' . $deliveryFee);
    error_log('$finalMerchantPayout = ' . $finalMerchantPayout);
    error_log('--------------------------------------------------------------------------');
    */

    if (!$order['sandbox_mode'] && round($finalMerchantPayout, 2) != 0.0) {
      // Transfer merchant's final home-take share to their linked user wallet account
      try {
        Vault::transfer(1, $merchant->user_id, round($finalMerchantPayout, 2), "Merchant Net Share Distribution for Order #{$order['id']} (App Fee Deducted)");
      } catch (Throwable $e) {
        error_log("Vault settlement failed for completed delivery order {$orderId}: " . $e->getMessage());
        http_response_code(500);
        exit(json_encode(['success' => false, 'error' => 'Delivery was completed, but merchant settlement failed. Contact support.']));
      }
    }
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'message' => 'Delivery completed successfully'
  )));
}

function handle_get_merchants()
{
  $app = App::getInstance();
  $db = $app->db;
  $app->includeModel('merchant');

  $merchants = array();

  $stmt = $db->prepare(
    "SELECT 
            id, business_name, address, latitude, longitude, phone, status
        FROM neighborhub_merchants
        WHERE status = 'active'
        ORDER BY business_name ASC"
  );

  try {
    $stmt->execute();
    $merchants = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } catch (Exception $e) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to retrieve merchants'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'merchants' => $merchants ? $merchants : array(),
    'count' => count($merchants)
  )));
}

function handle_get_merchant_products($request)
{
  $app = App::getInstance();
  $app->includeModel('merchant');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;

  if (!$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id parameter is required'
    )));
  }

  if (empty($_SESSION['user']['is_admin'])) {
    ensure_merchant_access((int)($_SESSION['user']['id'] ?? 0), $merchantId, ['owner', 'staff']);
  }
  $products = Merchant::getProductsCatalog($merchantId, true, 'object');

  if ($products === false) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to retrieve products'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'merchant_id' => $merchantId,
    'products' => $products,
    'count' => count($products)
  )));
}

function handle_get_courier_profile()
{
  $app = App::getInstance();
  $app->includeModel('courier');

  $profile = Courier::getCourierByUserId($_SESSION['user']['id']);

  if (!$profile) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Courier profile not found'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'profile' => $profile
  )));
}

function handle_lookup_user_by_email($request)
{
  $app = App::getInstance();
  $db = $app->db;

  if (!isset($_SESSION['user']['is_admin']) || !$_SESSION['user']['is_admin']) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Administrator privileges required to lookup user emails'
    )));
  }

  $email = isset($request['email']) ? sanitize_text_field($request['email']) : null;

  if (!$email) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'email parameter is required'
    )));
  }

  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Invalid email format'
    )));
  }

  try {
    $stmt = $db->prepare(
      "SELECT id FROM users WHERE email = ? LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
      http_response_code(404);
      exit(json_encode(array(
        'success' => false,
        'error' => 'User with this email address not found'
      )));
    }

    http_response_code(200);
    exit(json_encode(array(
      'success' => true,
      'user_id' => intval($user['id']),
      'message' => 'User lookup successful'
    )));
  } catch (Exception $e) {
    error_log("User email lookup error: " . $e->getMessage());
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'An error occurred during user lookup'
    )));
  }
}

function handle_submit_merchant_application(array $request)
{
  $app = App::getInstance('neighborhub');

  // 1. Verify Authentication & reCAPTCHA security
  if (!isset($_SESSION['user']) || empty($_SESSION['user']['id'])) {
    send_json_response(['success' => false, 'error' => 'Authentication required to submit an application.'], 401);
  }

  $recaptchaToken = trim((string)($request['recaptcha_token'] ?? ''));
  if (!empty($app->config['recaptcha_secret_key']) && $recaptchaToken !== '') {
    if (!verify_neighborhub_recaptcha($recaptchaToken, $app)) {
      send_json_response(['success' => false, 'error' => 'The security anti-abuse check did not pass.'], 400);
    }
  }

  // 2. Extract Data
  $businessName = trim(strip_tags((string)($request['business_name'] ?? '')));
  $phone = trim(strip_tags((string)($request['phone'] ?? '')));
  $type = trim(strip_tags((string)($request['type'] ?? '')));
  $address = trim(strip_tags((string)($request['address'] ?? '')));
  $lat = floatval($request['latitude'] ?? 0);
  $lng = floatval($request['longitude'] ?? 0);
  $maxDistance = floatval($request['delivery_max_distance'] ?? 7.0);
  $storeHours = trim(strip_tags((string)($request['store_hours'] ?? '')));
  $assignmentMode = trim(strip_tags((string)($request['delivery_assignment_mode'] ?? 'auto')));

  $userEmail = $_SESSION['user']['email'] ?? '';
  $userName = $_SESSION['user']['username'] ?? 'Partner';
  $userId = $_SESSION['user']['id'];

  if ($businessName === '' || $address === '') {
    send_json_response(['success' => false, 'error' => 'Business name and address are required.'], 400);
  }

  if (session_status() !== PHP_SESSION_ACTIVE || (isset($_SESSION['notifications']) && !is_array($_SESSION['notifications']))) {
    error_log('Merchant application cannot be submitted because the session notification queue is unavailable.');
    send_json_response(['success' => false, 'error' => 'Your session is unavailable. Please refresh the page and try again.'], 503);
  }

  try {
    // 3. Send Email via PHPMailer (matching your existing mail configuration pattern)[cite: 4]
    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = $app->config['mail_host'];
    $mailer->SMTPAuth = true;
    $mailer->Username = $app->config['mail_user'];
    $mailer->Password = $app->config['mail_pass'];
    $mailer->Port = $app->config['mail_port'];
    $mailer->SMTPSecure = $app->config['mail_encryption'] === 'ssl'
      ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
      : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->CharSet = 'UTF-8';

    // Sender & Recipients
    $mailer->setFrom($app->config['mail_from_email'], $app->config['site_name']);
    $mailer->addAddress('cloudeats.app@gmail.com', 'Cloud Eats Admin');
    if (!empty($userEmail)) {
      $mailer->addBCC($userEmail, $userName); // Send confirmation copy to user
    }

    $mailer->isHTML(true);
    $mailer->Subject = 'New Merchant Partner Application: ' . $businessName;

    $mailer->Body = "
      <h2>New Merchant Onboarding Submission</h2>
      <p>A new partner has submitted an application to join Cloud Eats:</p>
      <ul>
        <li><strong>Business Name:</strong> {$businessName}</li>
        <li><strong>Category:</strong> {$type}</li>
        <li><strong>Phone:</strong> {$phone}</li>
        <li><strong>Address:</strong> {$address}</li>
        <li><strong>Coordinates:</strong> {$lat}, {$lng}</li>
        <li><strong>Delivery Radius:</strong> {$maxDistance} miles</li>
        <li><strong>Hours:</strong> {$storeHours}</li>
        <li><strong>Assignment Mode:</strong> {$assignmentMode}</li>
        <li><strong>Owner User ID:</strong> {$userId} ({$userEmail})</li>
      </ul>
      <p>You can now manually provision and review this merchant in the system.</p>
    ";

    $mailer->AltBody = "New Merchant Application:\nBusiness: {$businessName}\nAddress: {$address}\nPhone: {$phone}\nOwner User ID: {$userId}";

    $mailer->send();

    session_notify('Your merchant application was submitted. Our team will review it and reach out to you.', 'success');
    send_json_response([
      'success' => true,
      'message' => 'Application submitted successfully! Our team will review your details and set up your account.'
    ]);
  } catch (Throwable $e) {
    error_log('Merchant application email failed: ' . $e->getMessage());
    send_json_response(['success' => false, 'error' => 'Failed to transmit application. Please try again later.'], 500);
  }
}

function handle_provision_merchant($request = null)
{
  $app = App::getInstance('neighborhub');
  $db = $app->db;
  $app->includeModel('merchant');

  if (!isset($_SESSION['user']['is_admin']) || !$_SESSION['user']['is_admin']) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Administrator privileges required to provision merchants'
    )));
  }

  $merchantId = isset($request['merchant_id']) ? sanitize_text_field($request['merchant_id']) : null;
  $businessName = isset($request['business_name']) ? $request['business_name'] : null;
  $description = isset($request['description']) ? $request['description'] : null;
  $address = isset($request['address']) ? sanitize_text_field($request['address']) : null;
  $keywords = isset($request['keywords']) ? $request['keywords'] : null;
  $city = isset($request['city']) ? sanitize_text_field($request['city']) : null;
  $state = isset($request['state']) ? sanitize_text_field($request['state']) : null;
  $zipCode = isset($request['zip_code']) ? sanitize_text_field($request['zip_code']) : null;
  $latitude = isset($request['latitude']) ? floatval($request['latitude']) : null;
  $longitude = isset($request['longitude']) ? floatval($request['longitude']) : null;
  $phone = isset($request['phone']) ? sanitize_text_field($request['phone']) : null;
  $ownerUserId = isset($request['owner_user_id']) ? intval($request['owner_user_id']) : null;
  $website = isset($request['website']) ? $request['website'] : null;
  $facebook = isset($request['facebook']) ? $request['facebook'] : null;
  $platform_fee_rate = isset($request['platform_fee_rate']) ? $request['platform_fee_rate'] : null;
  $platform_flat_fee = isset($request['platform_flat_fee']) ? $request['platform_flat_fee'] : null;
  $store_hours = isset($request['store_hours']) ? $request['store_hours'] : null;
  $keywords = isset($request['keywords']) ? $request['keywords'] : null;
  $delivery_assignment_mode = isset($request['delivery_assignment_mode']) ? $request['delivery_assignment_mode'] : null;
  $delivery_max_distance = isset($request['delivery_max_distance']) ? $request['delivery_max_distance'] : null;
  // The form never receives the saved key, so blank means "keep it"; removal is explicit
  $stripeApiKey = trim((string) ($request['stripe_api_key'] ?? ''));
  if ($stripeApiKey === '') {
    $stripeApiKey = empty($request['remove_stripe_api_key']) ? null : '';
  }
  $stripe_percent_fee = isset($request['stripe_percent_fee']) ? $request['stripe_percent_fee'] : null;
  $stripe_flat_fee = isset($request['stripe_flat_fee']) ? $request['stripe_flat_fee'] : null;
  $status = isset($request['status']) ? $request['status'] : null;

  if (!$businessName) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'business_name parameter is required'
    )));
  }

  try {
    $db->beginTransaction();

    $merchantData = array(
      'business_name' => $businessName,
      'description' => $description,
      'address' => $address,
      'keywords' => $keywords,
      'city' => $city,
      'state' => $state,
      'zip_code' => $zipCode,
      'latitude' => $latitude,
      'longitude' => $longitude,
      'phone' => $phone,
      'user_id' => $ownerUserId,
      'website' => $website,
      'facebook' => $facebook,
      'platform_fee_rate' => $platform_fee_rate,
      'platform_flat_fee' => $platform_flat_fee,
      'store_hours' => $store_hours,
      'delivery_assignment_mode' => $delivery_assignment_mode,
      'delivery_max_distance' => $delivery_max_distance,
      'stripe_api_key' => $stripeApiKey,
      'stripe_percent_fee' => $stripe_percent_fee,
      'stripe_flat_fee' => $stripe_flat_fee,
      'status' => $status,
    );

    if (array_key_exists('order_accept_timeout_minutes', $request)) {
      $timeout = filter_var($request['order_accept_timeout_minutes'], FILTER_VALIDATE_INT);
      if ($timeout === false || $timeout < 0 || $timeout > Merchant::MAX_ORDER_ACCEPT_TIMEOUT_MINUTES) {
        $db->rollBack();
        http_response_code(400);
        exit(json_encode(array(
          'success' => false,
          'error' => 'Auto-cancel time must be between 0 and ' . Merchant::MAX_ORDER_ACCEPT_TIMEOUT_MINUTES . ' minutes.'
        )));
      }
      $existingMeta = array();
      if ($merchantId !== '-1') {
        $existingMerchant = Merchant::getMerchantById($merchantId);
        $existingMeta = $existingMerchant->meta ?? null;
        $existingMeta = is_string($existingMeta) ? json_decode($existingMeta, true) : $existingMeta;
        $existingMeta = is_array($existingMeta) ? $existingMeta : array();
      }
      $existingMeta['order_accept_timeout_minutes'] = $timeout;
      $merchantData['meta'] = json_encode($existingMeta);
    }

    if ($merchantId === '-1') {
      $merchantId = Merchant::create($merchantData);
      if (!$merchantId) {
        $db->rollBack();
        http_response_code(500);
        exit(json_encode(array(
          'success' => false,
          'error' => 'Failed to create merchant profile'
        )));
      }

      if ($ownerUserId) {
        $staffAdded = Merchant::addStaffMember($merchantId, $ownerUserId, 'owner');

        if (!$staffAdded) {
          $db->rollBack();
          http_response_code(500);
          exit(json_encode(array(
            'success' => false,
            'error' => 'Failed to bind staff ownership to merchant'
          )));
        }
      }
    } else {
      $updated = Merchant::update($merchantId, $merchantData);
      if (!$updated) {
        $db->rollBack();
        http_response_code(500);
        exit(json_encode(array(
          'success' => false,
          'error' => 'Failed to update merchant profile properties'
        )));
      }
    }
    $image_result = null;
    if (!$merchantId) {
      http_response_code(500);
      exit(json_encode(array(
        'success' => false,
        'error' => 'Failed to update merchant'
      )));
    } else {
      if (!empty($_FILES)) {
        $image_result = handle_merchant_upload_image($request);
      }
    }

    $db->commit();

    http_response_code(200);
    exit(json_encode(array(
      'success' => true,
      'message' => 'Merchant profile and staff ownership badges provisioned successfully via model layers.',
      'merchant_id' => intval($merchantId),
      'image_upload_result' => $image_result,
    )));
  } catch (Exception $e) {
    if ($db->inTransaction()) {
      $db->rollBack();
    }

    error_log("Merchant provisioning error: " . $e->getMessage());

    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'An error occurred during merchant provisioning'
    )));
  }
}

function handle_merchant_upload_image($request = null)
{
  $app = App::getInstance();
  $app->includeModel('merchant');
  $errors = array();

  if (!isset($_FILES['gallery_images']) && (!isset($_FILES['merchant_image']) || empty($_FILES['merchant_image']['name']))) {
    http_response_code(400);
    return array(
      'success' => false,
      'error' => 'No image file provided. Please upload an image file.'
    );
  }

  $imageFile = $_FILES['merchant_image'];

  if (isset($_FILES['merchant_image']) && ($imageFile['error'] !== UPLOAD_ERR_OK)) {
    $errorMessages = array(
      UPLOAD_ERR_INI_SIZE => 'File exceeds php.ini upload_max_filesize',
      UPLOAD_ERR_FORM_SIZE => 'File exceeds form MAX_FILE_SIZE',
      UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
      UPLOAD_ERR_NO_FILE => 'No file was uploaded',
      UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
      UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
      UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
    );
    $errors['merchant_image'] = $errorMessages[$imageFile['error']] ?? 'Unknown upload error';
  }

  $merchantId = intval($request['merchant_id']);

  if (!$merchantId) {
    return array(
      'success' => false,
      'error' => 'merchant_id parameter is required'
    );
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord)  && (!$app->user->is_admin)) {
    $errors['auth'] = 'Unauthorized: No active staff record for this merchant';
  }

  require_once __DIR__ . '/../../includes/storage/FileStorageManager.php';

  try {
    $storageManager = new FileStorageManager('google_cloud');
  } catch (Exception $e) {
    error_log("Failed to initialize FileStorageManager: " . $e->getMessage());
    $errors['storage'] = 'Storage system initialization failed';
  }

  try {
    $publicUrl = null;
    $uniqueFilename = null;

    if (isset($_FILES['merchant_image']) && !empty($_FILES['merchant_image']['name'])) {

      $targetPath = 'apps/neighborhub/merchants/' . intval($merchantId);

      $extension = pathinfo($imageFile['name'], PATHINFO_EXTENSION);
      $extension = strtolower(preg_replace('/[^a-z0-9]/', '', $extension));

      if (!in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp'))) {
        $errors['storage'] = 'Invalid image file type. Allowed: jpg, jpeg, png, gif, webp';
      }

      $uniqueFilename = bin2hex(random_bytes(16)) . '.' . $extension;

      $uploadOptions = array(
        'process_image' => true,
        'max_width' => 800,
        'max_height' => 800,
        'quality' => 85,
        'convert_to_webp' => true
      );

      $uploadResult = $storageManager->uploadFile(
        $imageFile,
        $targetPath,
        $uniqueFilename,
        $uploadOptions
      );

      if (!$uploadResult['success']) {
        $errors['storage'] = 'Image upload failed: ' . ($uploadResult['error'] ?? 'Unknown error');
      }

      $publicUrl = $uploadResult['url'] ?? null;

      if (!$publicUrl) {
        error_log("Failed to generate public URL for uploaded image: " . $uniqueFilename);
        $errors['storage'] = 'Failed to generate public URL for uploaded image';
      }

      Merchant::update($merchantId, array('image_url' => $publicUrl));
    }

    if (isset($_FILES['gallery_images']) && !empty($_FILES['gallery_images']['name'][0])) {
      $galleryUrls = AssetManager::uploadMultipleImages('merchant', $merchantId, $merchantId, $_FILES['gallery_images']);
    }

    if (!empty($errors)) {
      http_response_code(400);
      return array(
        'success' => false,
        'errors' => $errors
      );
    }

    return array(
      'success' => true,
      'image_url' => $publicUrl,
      'gallery_urls' => $galleryUrls ?? array(),
      'filename' => $uniqueFilename,
      'type' => 'merchant', // FIX: Fixed referencing of non-existent variable
      'merchant_id' => intval($merchantId),
      'message' => 'Image uploaded and optimized successfully'
    );
  } catch (Exception $e) {
    error_log("Image upload handler exception: " . $e->getMessage());
    return array(
      'success' => false,
      'error' => 'An error occurred during image upload: ' . $e->getMessage()
    );
  }
}

function handle_product_upload_image($request)
{
  $app = App::getInstance();
  $app->includeModel('product');
  $app->includeClass('assetmanager');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $productId = isset($request['product_id']) ? intval($request['product_id']) : null;

  if (!$merchantId || !$productId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id and product_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: Active merchant staff credentials required'
    )));
  }

  $primaryUrl = null;
  $galleryUrls = array();
  $processedAnything = false;

  if (isset($_FILES['product_image']) && !empty($_FILES['product_image']['name'])) {
    $imageFile = $_FILES['product_image'];
    if ($imageFile['error'] === UPLOAD_ERR_OK) {
      $primaryUrl = Product::uploadImage($productId, $merchantId, $imageFile);
      if (!$primaryUrl) {
        http_response_code(500);
        exit(json_encode(array('success' => false, 'error' => 'Primary image processing lifecycle failed')));
      }
      $processedAnything = true;
    }
  }

  if (isset($_FILES['gallery_images']) && !empty($_FILES['gallery_images']['name'][0])) {
    $galleryUrls = AssetManager::uploadMultipleImages('product', $productId, $merchantId, $_FILES['gallery_images']);
    $processedAnything = true;
  }

  if (!$processedAnything) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'No active image or gallery payloads detected.'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'public_url' => $primaryUrl,
    'gallery_urls' => $galleryUrls,
    'merchant_id' => $merchantId,
    'product_id' => $productId,
    'message' => 'Image assets processed and locked successfully.'
  )));
}

function handle_product_delete_image($request)
{
  $app = App::getInstance();
  $app->includeModel('product');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $productId = isset($request['product_id']) ? intval($request['product_id']) : null;

  if (!$merchantId || !$productId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id and product_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $deletedFilename = Product::deleteImage($productId, $merchantId);

  if (!$deletedFilename) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to delete product image from system tracking'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'filename' => $deletedFilename,
    'merchant_id' => $merchantId,
    'product_id' => $productId,
    'message' => 'Product image deleted and cleared successfully'
  )));
}

function handle_merchant_delete_image($request)
{
  $app = App::getInstance();
  $app->includeModel('merchant');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;

  if (!$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id and product_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $deleteImage = Merchant::deleteImage($merchantId);

  if (!$deleteImage['success']) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to delete merchant image'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'message' => 'Merchant image deleted and cleared successfully'
  )));
}

function handle_delete_product_gallery_image($request)
{
  $app = App::getInstance('neighborhub');
  $productId = intval($request['product_id'] ?? 0);
  $merchantId = intval($request['merchant_id'] ?? 0);
  $imageId = intval($request['image_id'] ?? 0);

  if (!validateMerchantStaff($_SESSION['user']['id'], $merchantId) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'error' => 'Unauthorized Access permissions.']));
  }

  $app->includeModel('product');
  $deleted = Product::deleteGalleryImage($productId, $merchantId, $imageId);

  if ($deleted) {
    exit(json_encode(['success' => true]));
  } else {
    exit(json_encode(['success' => false, 'error' => 'Failed to drop database or target cloud file.']));
  }
}

function handle_create_product($request = null)
{
  $app = App::getInstance();
  $app->includeModel('product');

  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $name = isset($request['name']) ? sanitize_text_field($request['name']) : null;
  $price = isset($request['price']) ? floatval($request['price']) : null;
  $meta = $request['meta'] ?? '';

  if (!$merchantId || !$name || $price === null) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'merchant_id, name, and price parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $productData = array(
    'name' => $name,
    'price' => $price,
  );

  if (isset($request['description'])) {
    $productData['description'] = sanitize_text_field($request['description']);
  }

  if (isset($request['tags'])) {
    $productData['tags'] = sanitize_text_field($request['tags']);
  }

  if (isset($request['image_url'])) {
    $productData['image_url'] = sanitize_text_field($request['image_url']);
  }

  if (!empty(trim($meta))) {
    $decoded = json_decode($meta, true);
    if (json_last_error() === JSON_ERROR_NONE) {
      $productData['meta'] = json_encode($decoded);
    } else {
      $productData['meta'] = '[]';
    }
  } else {
    $productData['meta'] = '[]';
  }

  $productId = Product::create($merchantId, $productData);
  $request['product_id'] = $productId;


  if (!$productId) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to create product'
    )));
  } else {
    if (!empty($_FILES)) {
      handle_product_upload_image($request);
    }
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'product_id' => intval($productId),
    'merchant_id' => intval($merchantId),
    'message' => 'Product created successfully'
  )));
}

function handle_get_product($request = null)
{
  $app = App::getInstance();
  $app->includeModel('product');

  $productId = isset($request['product_id']) ? intval($request['product_id']) : null;

  if (!$productId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'product_id parameter is required'
    )));
  }

  $product = Product::getProductById($productId);

  if (!$product) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to find product'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'product' => $product,
  )));
}

function handle_update_product($request)
{
  $app = App::getInstance();
  $app->includeModel('product');

  $productId = isset($request['product_id']) ? intval($request['product_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $meta = isset($request['meta']) ? $request['meta'] : '';

  if (!$productId || !$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'product_id and merchant_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $product = Product::getProductById($productId);
  if (!$product) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Product not found'
    )));
  }

  if ($product['merchant_id'] !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Product does not belong to this merchant'
    )));
  }

  $updateData = array();

  if (isset($request['name'])) {
    $updateData['name'] = sanitize_text_field($request['name']);
  }

  if (isset($request['description'])) {
    $updateData['description'] = sanitize_text_field($request['description']);
  }

  if (isset($request['price'])) {
    $updateData['price'] = floatval($request['price']);
  }

  if (isset($request['type'])) {
    $updateData['type'] = sanitize_text_field($request['type']);
  }

  if (isset($request['tags'])) {
    $updateData['tags'] = sanitize_text_field($request['tags']);
  }

  if (isset($request['image_url'])) {
    $updateData['image_url'] = sanitize_text_field($request['image_url']);
  }

  if (isset($request['is_available'])) {
    $updateData['is_available'] = intval($request['is_available']);
  }

  if (!empty(trim($meta))) {
    $decoded = json_decode($meta, true);
    if (json_last_error() === JSON_ERROR_NONE) {
      $updateData['meta'] = json_encode($decoded);
    } else {
      $updateData['meta'] = '{}';
    }
  } else {
    $updateData['meta'] = '{}';
  }

  if (empty($updateData)) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'No fields provided for update'
    )));
  }

  $result = Product::update($productId, $updateData);
  $updatedProduct = Product::getProductById($productId);

  if (!$updatedProduct) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to update product'
    )));
  } else {
    if (!empty($_FILES)) {
      handle_product_upload_image($request);
    }
  }

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to update product'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'product_id' => intval($productId),
    'merchant_id' => intval($merchantId),
    'message' => 'Product updated successfully'
  )));
}

function handle_delete_product($request = null)
{
  $app = App::getInstance();
  $app->includeModel('product');

  $productId = isset($request['product_id']) ? intval($request['product_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;

  if (!$productId || !$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'product_id and merchant_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);

  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $product = Product::getProductById($productId);
  if (!$product) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Product not found'
    )));
  }

  if ($product['merchant_id'] !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Product does not belong to this merchant'
    )));
  }

  $result = Product::delete($productId);

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to delete product'
    )));
  }

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'product_id' => intval($productId),
    'merchant_id' => intval($merchantId),
    'message' => 'Product deleted successfully'
  )));
}

function handle_mark_ready_for_pickup($request)
{
  $app = App::getInstance('neighborhub');
  $app->includeModel('merchant');
  $app->includeModel('order');

  $vaultApp = App::getInstance('vault');
  $vaultApp->includeModel('vault');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;
  $merchantId = isset($request['merchant_id']) ? intval($request['merchant_id']) : null;
  $merchant = Merchant::getMerchantById($merchantId);

  if (!$orderId || !$merchantId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id and merchant_id parameters are required'
    )));
  }

  $staffRecord = validateMerchantStaff($_SESSION['user']['id'], $merchantId);
  if ((!$staffRecord) && (!$app->user->is_admin)) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Unauthorized: No active staff record for this merchant'
    )));
  }

  $order = Order::getOrderById($orderId);
  if (!$order) {
    http_response_code(404);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order not found'
    )));
  }

  if ($order['merchant_id'] !== $merchantId) {
    http_response_code(403);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Order does not belong to this merchant'
    )));
  }

  if ($order['state'] !== 'CONFIRMED') {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => "Cannot mark ready. Current state: {$order['state']}"
    )));
  }

  if (getenv('HOLODECK_INSTANCE') === '1' && empty($order['delivery_requested'])
      && empty($order['sandbox_mode']) && $merchant && empty($merchant->stripe_api_key)) {
    error_log('Holodeck blocked merchant settlement before marking an order ready.');
    send_json_response(['success' => false, 'error' => 'Holodeck cannot settle funds.'], 409);
  }

  $result = Order::setReadyForPickup($orderId);
  $order = Order::getOrderById($orderId);
  
  $new_card = render('components/cards/ready_order_card.php', array('order' => $order), true);


  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to mark order ready for pickup'
    )));
  }

  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => 'CONFIRMED',
    'to_state' => 'READY_FOR_PICKUP',
  ], 'order-state-' . $orderId . '-READY_FOR_PICKUP');

  // If the order is not a delivery, we will handle the financial split between the merchant and platform.
  if (!$order['delivery_requested']) {

    // If the merchant does not have a Stripe API key, we will handle the funds in our platform's central vault.
    if (!$merchant->stripe_api_key) {
      // ============================================================================
      // 📊 TRUSTED FINANCIAL SPLIT MANAGEMENT ENGINE
      // ============================================================================
      $merchantSubtotal = floatval($order['subtotal_amount']);

      // 2. Fetch the percentage rate
      $merchantAppFeePercent = floatval($merchant->platform_fee_rate) / 100;

      // 3. Calculate percentage cut
      $appFeeCutFromMerchant = round($merchantSubtotal * $merchantAppFeePercent, 2);

      // 4. Add the flat fee ($0.30) if it exists
      if (!empty($merchant->platform_flat_fee) && floatval($merchant->platform_flat_fee) > 0) {
        $appFeeCutFromMerchant = $appFeeCutFromMerchant + floatval($merchant->platform_flat_fee);
      }

      // 5. Final Payout
      $finalMerchantPayout = $merchantSubtotal - $appFeeCutFromMerchant;

      if (!empty($order['tips'])) {
        $finalMerchantPayout = $finalMerchantPayout + floatval($order['tips']);
      }

      /*
    error_log('--------------------------------------------------------------------------');
    error_log(print_r($merchant, true));
    error_log(print_r($order, true));
    error_log('$merchantSubtotal = ' . $merchantSubtotal);
    error_log('$appFeeCutFromMerchant = ' . $appFeeCutFromMerchant);
    error_log('$finalMerchantPayout = ' . $finalMerchantPayout);
    error_log('--------------------------------------------------------------------------');
    */

      if (!$order['sandbox_mode'] && round($finalMerchantPayout, 2) != 0.0) {
        if (getenv('HOLODECK_INSTANCE') === '1') {
          error_log('Holodeck blocked Vault settlement after marking an order ready.');
          send_json_response(['success' => false, 'error' => 'Order was marked ready, but Holodeck blocked merchant settlement.'], 500);
        }
        // Transfer merchant's final home-take share to their linked user wallet account
        try {
          Vault::transfer(1, $merchant->user_id, round($finalMerchantPayout, 2), "Merchant Net Share Distribution for Order #{$order['id']} (App Fee Deducted)");
        } catch (Throwable $e) {
          error_log("Vault settlement failed for ready pickup order {$orderId}: " . $e->getMessage());
          http_response_code(500);
          exit(json_encode(['success' => false, 'error' => 'Order was marked ready, but merchant settlement failed. Contact support.']));
        }
      }
    }
  }


  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'message' => 'Order marked ready for pickup',
    'card' => $new_card,
  )));
}

function handle_cancel_order($request)
{
  $app = App::getInstance();
  $app->includeModel('order');

  $orderId = isset($request['order_id']) ? intval($request['order_id']) : null;
  $trackingToken = $request['tracking_token'] ?? null;

  if (!$orderId) {
    http_response_code(400);
    exit(json_encode(array(
      'success' => false,
      'error' => 'order_id parameter is required'
    )));
  }

  $order = Order::getOrderById($orderId);
  $roles = neighborhub_require_order_role($order, ['admin', 'customer', 'token', 'merchant'], $trackingToken);
  $isAdmin = in_array('admin', $roles, true);
  $isMerchant = in_array('merchant', $roles, true);

  $manualPayment = ($order['order_type'] ?? '') === 'WALK_IN' && empty($order['sandbox_mode']);
  if ($manualPayment && ($request['manual_refund_acknowledged'] ?? null) !== true) {
    send_json_response([
      'success' => false,
      'error' => 'Any cash or external-terminal refund must be handled manually before cancelling this order.',
    ], 409);
  }

  // Strictly enforce that refunds/cancellations only happen BEFORE merchant acceptance
  if ($order['state'] !== 'PENDING' && $order['state'] !== 'PENDING_CONFIRMATION') {
    http_response_code(400);
    exit(json_encode([
      'success' => false,
      'error' => 'Order has already been confirmed or processed by merchant. Cannot auto-cancel.'
    ]));
  }

  // 1. Release Stripe Hold if applicable
  if (!empty($order['stripe_payment_intent_id'])) {
    try {
      \Stripe\Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));
      $intent = \Stripe\PaymentIntent::retrieve($order['stripe_payment_intent_id']);

      // Cancel authorization if not captured
      if ($intent->status === 'requires_capture') {
        $intent->cancel();
      }
    } catch (\Exception $e) {
      error_log("Failed to cancel Stripe Payment Intent for Order {$orderId}: " . $e->getMessage());
    }
  }

  $result = Order::cancelOrder($orderId);

  if (!$result) {
    http_response_code(500);
    exit(json_encode(array(
      'success' => false,
      'error' => 'Failed to cancel order'
    )));
  }

  neighborhub_record_usage_event('order_cancelled', [
    'actor_role' => $isAdmin ? 'admin' : ($isMerchant ? 'merchant' : 'customer'),
  ], 'order-cancelled-' . $orderId);
  neighborhub_record_usage_event('order_state_changed', [
    'from_state' => $order['state'],
    'to_state' => 'CANCELLED',
  ], 'order-state-' . $orderId . '-CANCELLED');

  http_response_code(200);
  exit(json_encode(array(
    'success' => true,
    'order_id' => $orderId,
    'message' => $manualPayment
      ? 'Order cancelled. Any refund must be handled manually.'
      : (!empty($order['sandbox_mode']) ? 'Sandbox order cancelled; no payment was collected.' : 'Order cancelled successfully')
  )));
}

function handle_get_report_data($request)
{
  header('Cache-Control: private, no-store');
  $app = App::getInstance('neighborhub');
  $app->includeClass('NeighborhubReporting');
  $reporting = new NeighborhubReporting($app->db);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  $isAdmin = !empty($_SESSION['user']['is_admin']) || !empty($app->user->is_admin);
  $view = neighborhub_report_view($request, $isAdmin);
  $reportType = (string)($request['report_type'] ?? 'orders_summary');

  try {
    if (in_array($reportType, ['analytics_summary', 'analytics_events'], true)) {
      $merchantId = (int)($request['merchant_id'] ?? 0);
      if ($view === 'merchant' && $merchantId <= 0) {
        $merchantId = (int)($_SESSION['user']['active_merchant_id'] ?? 0);
      }
      $result = $reporting->getAnalyticsReport($request, $isAdmin, $userId, $merchantId);
      send_json_response(['success' => true, 'data' => $result]);
    }

    if (isset($_SESSION['user']['active_merchant_id']) && $view === 'merchant' && empty($request['merchant_id'])) {
      $request['merchant_id'] = (int)$_SESSION['user']['active_merchant_id'];
    }
    $result = $reporting->getOrderReport(
      $view,
      $userId,
      $isAdmin,
      $request,
      (int)($request['limit'] ?? 25),
      (int)($request['offset'] ?? 0)
    );
    send_json_response(['success' => true, 'data' => $result]);
  } catch (DomainException $e) {
    send_json_response(['success' => false, 'error' => $e->getMessage()], 403);
  } catch (InvalidArgumentException $e) {
    send_json_response(['success' => false, 'error' => $e->getMessage()], 400);
  } catch (Throwable $e) {
    error_log('Neighborhub report query failed: ' . $e->getMessage());
    send_json_response(['success' => false, 'error' => 'Unable to load report data.'], 500);
  }
}

function handle_export_data($request)
{
  header('Cache-Control: private, no-store');
  header('X-Content-Type-Options: nosniff');
  if (!validate_csrf_request()) {
    http_response_code(401);
    exit(json_encode(['success' => false, 'error' => 'Unauthorized']));
  }

  $app = App::getInstance('neighborhub');
  $app->includeClass('NeighborhubReporting');
  $reporting = new NeighborhubReporting($app->db);
  $userId = (int)($_SESSION['user']['id'] ?? 0);
  $isAdmin = !empty($_SESSION['user']['is_admin']) || !empty($app->user->is_admin);
  $view = neighborhub_report_view($request, $isAdmin);
  $reportType = (string)($request['report_type'] ?? 'orders_summary');
  $format = strtolower((string)($request['format'] ?? 'csv'));

  if (!in_array($format, ['csv', 'json'], true)) {
    send_json_response(['success' => false, 'error' => 'Unsupported export format.'], 400);
  }

  try {
    if (str_starts_with($reportType, 'analytics_')) {
      $merchantId = (int)($request['merchant_id'] ?? 0);
      if ($view === 'merchant' && $merchantId <= 0) {
        $merchantId = (int)($_SESSION['user']['active_merchant_id'] ?? 0);
      }
      $result = $reporting->getAnalyticsExport($request, $isAdmin, $reportType, $userId, $merchantId);
    } else {
      if (isset($_SESSION['user']['active_merchant_id']) && $view === 'merchant' && empty($request['merchant_id'])) {
        $request['merchant_id'] = (int)$_SESSION['user']['active_merchant_id'];
      }
      $result = $reporting->getOrderExport($view, $userId, $isAdmin, $request);
    }
  } catch (DomainException $e) {
    send_json_response(['success' => false, 'error' => $e->getMessage()], 403);
  } catch (LengthException $e) {
    send_json_response(['success' => false, 'error' => $e->getMessage()], 413);
  } catch (InvalidArgumentException $e) {
    send_json_response(['success' => false, 'error' => $e->getMessage()], 400);
  } catch (Throwable $e) {
    error_log('Neighborhub export failed: ' . $e->getMessage());
    send_json_response(['success' => false, 'error' => 'Unable to generate export.'], 500);
  }

  $dateRange = $result['filters'];
  $filename = sprintf(
    'neighborhub_%s_%s_to_%s.%s',
    preg_replace('/[^a-z0-9_]/i', '', $reportType),
    $dateRange['start_date'],
    $dateRange['end_date'],
    $format
  );

  if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $metadata = [
      'report_type' => $reportType,
      'filters' => $result['filters'],
      'total' => $result['total'],
    ];
    if (isset($result['summary'])) {
      $metadata['summary'] = $result['summary'];
    }
    echo json_encode([
      'metadata' => $metadata,
      'records' => $result['records'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
  }

  $headers = !empty($result['records'])
    ? array_keys($result['records'][0])
    : neighborhub_export_headers($reportType);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $filename . '"');
  $output = fopen('php://output', 'w');
  if ($output === false) {
    throw new RuntimeException('Unable to open export output stream.');
  }
  fwrite($output, "\xEF\xBB\xBF");
  fputcsv($output, $headers, ',', '"', '');
  foreach ($result['records'] as $record) {
    $csvRow = array_map(static function ($value): string {
      if (is_array($value) || is_object($value)) {
        $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
      }
      return NeighborhubReporting::escapeCsvCell($value);
    }, $record);
    fputcsv($output, $csvRow, ',', '"', '');
  }
  fclose($output);
  exit;
}

function neighborhub_export_headers(string $reportType): array
{
  $headers = [
    'orders_summary' => ['order_number', 'order_date', 'merchant_name', 'order_status', 'total_amount', 'delivered_at', 'sandbox_mode'],
    'line_items' => ['order_number', 'order_date', 'merchant_name', 'product_name', 'quantity', 'price_at_order', 'item_subtotal', 'order_status', 'sandbox_mode'],
    'payouts' => ['order_number', 'order_date', 'merchant_name', 'subtotal_amount', 'processing_fee', 'platform_fee', 'sales_tax', 'delivery_fee', 'tips', 'total_amount', 'estimated_merchant_payout', 'order_status', 'sandbox_mode'],
    'analytics_summary' => ['event_date', 'event_type', 'event_count'],
    'analytics_events' => ['event_type', 'actor_role', 'properties', 'created_at'],
  ];

  return $headers[$reportType] ?? ['record'];
}

function neighborhub_report_view(array $request, bool $isAdmin): string
{
  if (isset($request['view']) && $request['view'] !== '') {
    return (string)$request['view'];
  }
  if ($isAdmin) {
    return 'admin';
  }
  if (!empty($_SESSION['user']['active_merchant_id'])) {
    return 'merchant';
  }
  if (!empty($_SESSION['user']['courier_id'])) {
    return 'courier';
  }
  return 'customer';
}

function neighborhub_record_usage_event(
  string $eventType,
  array $properties = [],
  ?string $dedupeKey = null,
  ?int $merchantId = null
): void {
  try {
    $app = App::getInstance('neighborhub');
    $app->includeClass('NeighborhubReporting');
    $role = 'guest';
    if (!empty($_SESSION['user']['id'])) {
      if (!empty($_SESSION['user']['is_admin']) || !empty($app->user->is_admin)) {
        $role = 'admin';
      } elseif (!empty($_SESSION['user']['courier_id'])) {
        $role = 'courier';
      } elseif (!empty($_SESSION['user']['active_merchant_id'])) {
        $role = 'merchant';
      } else {
        $role = 'customer';
      }
    }
    if (
      $merchantId === null && in_array($eventType, ['order_state_changed', 'order_cancelled'], true)
      && $dedupeKey !== null
      && preg_match('/^order-(?:state|cancelled)-(\d+)/', $dedupeKey, $matches)
    ) {
      $orderStmt = $app->db->prepare('SELECT merchant_id FROM neighborhub_orders WHERE id = :order_id LIMIT 1');
      $orderStmt->execute([':order_id' => (int)$matches[1]]);
      $resolvedMerchantId = $orderStmt->fetchColumn();
      $merchantId = $resolvedMerchantId === false ? null : (int)$resolvedMerchantId;
    }
    (new NeighborhubReporting($app->db))->recordEvent($eventType, $role, $properties, $dedupeKey, $merchantId);
  } catch (Throwable $e) {
    error_log('Neighborhub usage event recording failed for ' . $eventType . ': ' . $e->getMessage());
  }
}

function handle_track_usage_event(array $request): void
{
  if (!validate_csrf_request()) {
    http_response_code(401);
    exit(json_encode(['success' => false, 'error' => 'Unauthorized']));
  }
  $operation = (string)($request['operation'] ?? '');
  if (!in_array($operation, ['add', 'remove', 'quantity'], true)) {
    send_json_response(['success' => false, 'error' => 'Invalid cart event.'], 400);
  }
  $productId = (int)($request['product_id'] ?? 0);
  $requestedMerchantId = (int)($request['merchant_id'] ?? 0);
  if ($productId <= 0 || $requestedMerchantId <= 0) {
    send_json_response(['success' => false, 'error' => 'A valid cart product is required.'], 400);
  }
  $app = App::getInstance('neighborhub');
  $productStmt = $app->db->prepare(
    'SELECT merchant_id FROM neighborhub_products WHERE id = :product_id AND merchant_id = :merchant_id LIMIT 1'
  );
  $productStmt->execute([
    ':product_id' => $productId,
    ':merchant_id' => $requestedMerchantId,
  ]);
  $merchantId = $productStmt->fetchColumn();
  if ($merchantId === false) {
    send_json_response(['success' => false, 'error' => 'Cart product was not found for this merchant.'], 400);
  }
  $itemCount = max(0, (int)($request['item_count'] ?? 0));
  $bucket = $itemCount === 0 ? '0' : ($itemCount <= 3 ? '1-3' : ($itemCount <= 10 ? '4-10' : '11+'));
  neighborhub_record_usage_event('cart_updated', [
    'operation' => $operation,
    'item_count_bucket' => $bucket,
  ], null, (int)$merchantId);
  send_json_response(['success' => true]);
}



function sanitize_action($action)
{
  return preg_replace('/[^a-zA-Z0-9_]/', '', $action);
}


/**
 * Sends a structured JSON response and terminates script execution.
 * 
 * @param array $data The payload to return
 * @param int $status_code HTTP response code (default 200)
 */
function send_json_response(array $data, int $status_code = 200)
{
  // Clear any accidental output or whitespace buffers
  if (ob_get_length()) ob_clean();

  // Set JSON content-type and HTTP response status code
  header('Content-Type: application/json; charset=utf-8');
  http_response_code($status_code);

  echo json_encode($data);
  exit;
}

/**
 * Ensures the incoming request is made by a logged-in user.
 * Injects 'user_id' into the tracking workspace array if validated.
 * 
 * @param array &$request Reference to your global extracted request workspace
 */
function authenticate_user(array &$request)
{
  // 💡 Adaptation: Update this logic to match how your platform tracks sessions (e.g., $_SESSION or JWT Bearer Headers)
  if (!isset($_SESSION['user'])) {
    send_json_response([
      'success' => false,
      'message' => 'Authentication required. Please log in.'
    ], 401);
  }
  /*
  // Ensure the tracking workspace array absolutely has the user_id locked down
  if (!isset($request['user_id'])) {
    $request['user']['id'] = intval($_SESSION['user']['id']);
  }
  */
}

/**
 * Enforces Role-Based Access Control (RBAC) for a specific merchant.
 * Checks against neighborhub_merchant_users bridge data constraints.
 * 
 * @param int $user_id Current user's ID
 * @param int $merchant_id Target merchant profile ID
 * @param array $allowed_roles Array of string roles allowed (e.g. ['owner', 'staff'])
 */
function ensure_merchant_access(int $user_id, int $merchant_id, array $allowed_roles = [])
{
  if (!$user_id || !$merchant_id) {
    send_json_response([
      'success' => false,
      'message' => 'Access denied. Missing identification parameters.'
    ], 400);
  }

  try {
    $app = App::getInstance('neighborhub');
    $isPlatformAdmin = !empty($_SESSION['user']['is_admin']) || !empty($app->user->is_admin);
    if ($isPlatformAdmin) {
      return true;
    }
    $db = $app->db;

    // Check if user is linked to the merchant, active, and matching allowed roles
    $stmt = $db->prepare(
      "SELECT staff_role, status 
             FROM neighborhub_merchant_users 
             WHERE merchant_id = ? AND user_id = ?"
    );
    $stmt->execute([$merchant_id, $user_id]);
    $relations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 🚨 Safety Check 1: Do they exist in the system?
    if (!$relations) {
      send_json_response([
        'success' => false,
        'message' => 'Forbidden. You do not have permission to manage this merchant.'
      ], 403);
    }

    // 🚨 Safety Check 2: Is their staff invitation pending or inactive?
    $activeRelations = array_filter($relations, static function ($relation) {
      return $relation['status'] === 'active';
    });
    if (!$activeRelations) {
      send_json_response([
        'success' => false,
        'message' => 'Forbidden. You do not have an active role for this merchant.'
      ], 403);
    }

    // 🚨 Safety Check 3: Is their role approved for this explicit endpoint case?
    $activeRoles = array_column($activeRelations, 'staff_role');
    if (!empty($allowed_roles) && !array_intersect($activeRoles, $allowed_roles)) {
      send_json_response([
        'success' => false,
        'message' => 'Unauthorized. This feature requires elevated roles: ' . implode(', ', $allowed_roles) . '.'
      ], 403);
    }
    return true;
  } catch (Exception $e) {
    error_log("Security Router Gatekeeper Exception: " . $e->getMessage());
    send_json_response([
      'success' => false,
      'message' => 'Internal server gatekeeper error occurred.'
    ], 500);
  }
}

/**
 * Handle WebSocket broadcast trigger (Phase 4)
 * This endpoint receives notification broadcast requests and can forward to WebSocket server
 */
function handle_websocket_broadcast(array $request): void
{
  // This is called by NotificationService when a notification is created
  // Currently a placeholder - WebSocket server implementation is optional/future phase
  
  $notificationId = filter_var($request['notification_id'] ?? null, FILTER_VALIDATE_INT);
  $recipientId = filter_var($request['recipient_id'] ?? null, FILTER_VALIDATE_INT);
  $type = $request['type'] ?? 'notification';
  
  if ($notificationId === false || $recipientId === false) {
    send_json_response(['success' => false, 'error' => 'Invalid notification or recipient ID'], 400);
  }
  
  // Try to broadcast to WebSocket server if running
  try {
    if (@fsockopen('localhost', 8080, $errno, $errstr, 1)) {
      // Server is running, relay the broadcast
      $ch = curl_init('http://localhost:8080/broadcast');
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
      curl_setopt($ch, CURLOPT_POST, true);
      curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'type' => 'broadcast_notification',
        'notification_id' => $notificationId,
        'recipient_id' => $recipientId,
        'notification_type' => $type,
        'timestamp' => date('Y-m-d H:i:s')
      ]));
      curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
      curl_setopt($ch, CURLOPT_TIMEOUT, 1);
      curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 1);
      @curl_exec($ch);
      @curl_close($ch);
      
      send_json_response(['success' => true, 'message' => 'Broadcast sent']);
    } else {
      // Server not running - polling will work fine
      send_json_response(['success' => true, 'message' => 'WebSocket server not running (polling available)']);
    }
  } catch (Exception $e) {
    // Log but don't fail - polling is fallback
    error_log("WebSocket broadcast error (OK - polling fallback): " . $e->getMessage());
    send_json_response(['success' => true, 'message' => 'Polling mode active']);
  }
}

/**
 * Handle get_system_state API request
 * 
 * Returns unified system state including:
 * - Notifications (unread count + recent items)
 * - Alerts/banners
 * - User/merchant online status
 * - And other extensible system-level datasets
 */
function handle_get_system_state(array $request): void {
  $app = App::getInstance('neighborhub');
  $db = $app->db;
  
  try {
    $systemState = [];

    // Never take the user from the request: this endpoint is reachable without authentication
    $userId = (int) ($_SESSION['user']['id'] ?? 0);
    if (!$userId) {
      throw new Exception('User is not logged in');
    }

    $app->includeModel('notification');

    // 1. Get notifications - Return customer, merchant, and courier in single response
    $systemState['notifications'] = [
      'customer' => [],
      'merchant' => [],
      'courier' => []
    ];

    // Get customer notifications for this user
    $customerUnreadCount = Notification::getUnreadCount($userId, 'customer');
    $stmt = $db->prepare("
      SELECT id, title, message, status, read_at, created_at, notification_type, priority, action_url
      FROM neighborhub_notifications
      WHERE recipient_id = ? AND recipient_type = 'customer'
      ORDER BY created_at DESC, id DESC
      LIMIT 5
    ");
    $stmt->execute([$userId]);
    $customerNotifications = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    
    $systemState['notifications']['customer'] = [
      'unreadCount' => $customerUnreadCount,
      'items' => $customerNotifications
    ];

    // Get merchant notifications if merchant_id is provided
    $merchantId = intval($request['merchant_id'] ?? 0);
    if ($merchantId && empty($app->user->is_admin) && !validateMerchantStaff($userId, $merchantId)) {
      $merchantId = 0;
    }
    if ($merchantId) {
      $merchantUnreadCount = Notification::getUnreadCount($merchantId, 'merchant');
      $stmt = $db->prepare("
        SELECT id, title, message, status, read_at, created_at, notification_type, priority, action_url
        FROM neighborhub_notifications
        WHERE recipient_id = ? AND recipient_type = 'merchant'
        ORDER BY created_at DESC, id DESC
        LIMIT 5
      ");
      $stmt->execute([$merchantId]);
      $merchantNotifications = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
      
      $systemState['notifications']['merchant'] = [
        'unreadCount' => $merchantUnreadCount,
        'items' => $merchantNotifications
      ];
    }

    // Get courier notifications if courier_id is provided
    $courierId = intval($request['courier_id'] ?? 0);
    if ($courierId && empty($app->user->is_admin)) {
      $ownCourier = $db->prepare("SELECT id FROM neighborhub_couriers WHERE id = ? AND user_id = ?");
      $ownCourier->execute([$courierId, $userId]);
      $courierId = (int) $ownCourier->fetchColumn();
    }
    if ($courierId) {
      $courierUnreadCount = Notification::getUnreadCount($courierId, 'courier');
      $stmt = $db->prepare("
        SELECT id, title, message, status, read_at, created_at, notification_type, priority, action_url
        FROM neighborhub_notifications
        WHERE recipient_id = ? AND recipient_type = 'courier'
        ORDER BY created_at DESC, id DESC
        LIMIT 5
      ");
      $stmt->execute([$courierId]);
      $courierNotifications = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
      
      $systemState['notifications']['courier'] = [
        'unreadCount' => $courierUnreadCount,
        'items' => $courierNotifications
      ];
    }

    // 2. Get alerts (can be expanded later with system-wide alerts)
    $systemState['alerts'] = [
      'count' => 0,
      'items' => []
    ];

    // 3. Get status info
    $systemState['userStatus'] = [
      'online' => true // Assume online if polling
    ];

    // Add merchant status if merchant_id provided
    if ($merchantId) {
      $app->includeModel('merchant');
      $merchant = \Merchant::getMerchantById($merchantId);
      
      $systemState['merchantStatus'] = [
        'online' => $merchant && $merchant->status === 'active' ? true : false,
        'mode' => $merchant && isset($merchant->operational_mode) ? $merchant->operational_mode : 'idle'
      ];
    }

    send_json_response([
      'success' => true,
      'timestamp' => date('Y-m-d\TH:i:s\Z'),
      'systemState' => $systemState
    ]);

  } catch (Exception $e) {
    error_log("get_system_state error: " . $e->getMessage());
    send_json_response(['success' => false, 'error' => $e->getMessage()], 400);
  }
}

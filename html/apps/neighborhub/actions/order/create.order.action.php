<?
if (!defined('MB_RUNNING')) exit;


$app = $this;
$app->includeModel('order');

$trackingToken = get_var('session_key');
$pendingOrder = $trackingToken && isset($_SESSION[$trackingToken]) && is_array($_SESSION[$trackingToken])
  ? $_SESSION[$trackingToken]
  : null;
$this->set('checkout_order_saved', false);

if (empty($pendingOrder) || empty($pendingOrder['merchant_id'])) {
  error_log('Neighborhub checkout success did not include a valid pending order.');
  session_notify('We could not verify this checkout. Please contact the merchant before placing the order again.', 'error');
  return;
}

$merchantId = $pendingOrder['merchant_id'];
$merchant = Merchant::getMerchantById($merchantId);
if (!$merchant) {
  error_log('Neighborhub checkout success referenced an unavailable merchant.');
  session_notify('We could not verify the merchant for this checkout. Please contact support before trying again.', 'error');
  return;
}
//echo '<pre class="debugger-info">' . print_r($pendingOrder, true) . '</pre>';
if (!empty($pendingOrder)) {

  App::getInstance('vault')->includeModel('vault');

  $db = $app->db;

  try {
    $customerId = intval($pendingOrder['customer_id']);
    $app->set('customer_id', $customerId);
    $deliveryAddress = $pendingOrder['delivery_location']['address'];
    $deliveryFee = $pendingOrder['delivery_fee'];
    $deliveryNotes = $pendingOrder['delivery_location']['notes'];
    $lineItems = $pendingOrder['merchant_package'];

    // ============================================================================
    // 📊 TRUSTED FINANCIAL SPLIT MANAGEMENT ENGINE
    // ============================================================================

    // 🌟 FIX 1: Do not rely on the loop ($item['price_at_order'] is missing from decompression).
    // Pull the catalog-verified item total straight from your secure session matrix.
    $merchantSubtotal = floatval($pendingOrder['subtotal_amount']);

    // 🌟 FIX 2: Calculate your 4% software app usage platform cut
    $merchantAppFeePercent = $merchant->platform_fee_rate;
    $appFeeCutFromMerchant = round($merchantSubtotal * $merchantAppFeePercent, 2);
    if ($merchant->platform_flat_fee > 0) {
      $appFeeCutFromMerchant += $merchant->platform_flat_fee;
    }

    // Subtract your cut to find exactly what the merchant takes home
    $finalMerchantPayout = $merchantSubtotal - $appFeeCutFromMerchant;

    // Create the Order Record in the DB
    $orderState = 'PENDING_CONFIRMATION';
    
    // 🌟 NEW: If order was scheduled (placed while merchant offline), use SCHEDULED_PENDING state
    if (!empty($pendingOrder['merchant_is_offline'])) {
      $orderState = 'SCHEDULED_PENDING';
    }
    
    // 🌟 FIX: Use createScheduled() for scheduled orders instead of storing in meta
    if ($orderState === 'SCHEDULED_PENDING') {
      $newOrderId = Order::createScheduled(
        $customerId,                                                             // $customerId
        $trackingToken,
        intval($merchantId),                                                     // $merchantId
        $lineItems,                                                              // $itemsArray
        $merchantSubtotal,                                                       // $subtotal
        $pendingOrder['processing_fee'],                                         // $processingFee
        $pendingOrder['platform_fee'],                                           // $platformFee
        $pendingOrder['delivery_requested'],                                     // $deliveryRequested
        $deliveryFee,                                                            // $deliveryFee
        $pendingOrder['tips'],                                                   // $tips
        $pendingOrder['sales_tax'],                                              // $salesTax
        $pendingOrder['total_amount'],                                           // $totalAmount
        $merchant->address,                                                      // $pickupAddress
        $deliveryAddress,                                                        // $deliveryAddress
        $deliveryNotes,                                                          // $notes
        $pendingOrder['scheduled_for'] ?? null,                                  // $scheduledFor
        $pendingOrder['scheduled_reason'] ?? 'merchant_offline',                 // $scheduledReason
        $pendingOrder['stripe_payment_intent_id'] ?? null,                       // $stripePaymentIntentId
        json_encode([                                                            // $meta
          'delivery_location' => $pendingOrder['delivery_location'] ?? null,
          'merchants_coordinates' => $pendingOrder['merchants_coordinates'] ?? null,
        ]),
        !empty($pendingOrder['sandbox_mode'])                                    // $sandboxMode
      );
    } else {
      // Regular immediate order
      $newOrderId = Order::create(
        $customerId,
        $trackingToken,
        intval($merchantId),
        $lineItems,
        $merchantSubtotal,
        $pendingOrder['processing_fee'],
        $pendingOrder['platform_fee'],
        $pendingOrder['delivery_requested'],
        $deliveryFee,
        $pendingOrder['tips'],
        $pendingOrder['sales_tax'],
        $pendingOrder['total_amount'],
        $merchant->address,
        $deliveryAddress,
        $deliveryNotes,
        $orderState,
        $pendingOrder['stripe_payment_intent_id'] ?? null,
        json_encode([
          'delivery_location' => $pendingOrder['delivery_location'] ?? null,
          'merchants_coordinates' => $pendingOrder['merchants_coordinates'] ?? null,
        ]),
        !empty($pendingOrder['sandbox_mode'])
      );
    }

    if ($newOrderId) {
      try {
        $app->includeClass('NeighborhubReporting');
        $actorRole = !empty($_SESSION['user']['is_admin']) ? 'admin' : 'customer';
        $reporting = new NeighborhubReporting($db);
        $reporting->recordEvent(
          'order_created',
          $actorRole,
          [
            'order_state' => $orderState,
            'delivery_requested' => !empty($pendingOrder['delivery_requested']),
            'is_scheduled' => $orderState === 'SCHEDULED_PENDING',
          ],
          'order-created-' . $newOrderId,
          (int)$merchantId
        );
        $reporting->recordEvent(
          'checkout_completed',
          $actorRole,
          ['delivery_requested' => !empty($pendingOrder['delivery_requested'])],
          'checkout-completed-' . $newOrderId,
          (int)$merchantId
        );
      } catch (Throwable $e) {
        error_log('Neighborhub order-created analytics event failed: ' . $e->getMessage());
      }
    }


    if ($newOrderId) {
      $app->set('checkout_order_saved', true);
      session_notify(
        !empty($pendingOrder['sandbox_mode'])
          ? 'Sandbox order placed. No payment was collected; the displayed processing fee is simulated. Your order is pending confirmation.'
          : 'Thank you for your order! Your order is now pending confirmation.',
        'success'
      );
    } else {
      error_log('Neighborhub checkout could not persist its order record.');
      session_notify(
        !empty($pendingOrder['sandbox_mode'])
          ? 'The sandbox checkout could not be saved. No payment was collected; contact support before placing the order again.'
          : 'The checkout could not be saved as an order. Please contact support before placing the order again.',
        'error'
      );
    }
  } catch (Exception $e) {

    session_notify("Fatal database integrity failure processing split merchant orders: " . $e->getMessage(), 'error');
  }
}

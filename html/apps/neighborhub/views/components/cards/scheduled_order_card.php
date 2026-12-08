<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Scheduled Order Card (Waiting for Merchant Acceptance)
 * 
 * Displays orders placed when merchant was offline, waiting for acceptance
 * when merchant comes back online.
 * 
 * @var array $order - Order data with SCHEDULED_PENDING state
 */

$orderId = intval($order['id']);
$orderNumber = htmlspecialchars($order['order_number'] ?? 'N/A');
$scheduledFor = $order['scheduled_for'] ?? null;
$scheduledReason = $order['scheduled_reason'] ?? 'merchant_offline';

// 🌟 Parse scheduled_for datetime
$scheduledForDisplay = 'ASAP when you\'re online';
if (!empty($scheduledFor)) {
    $scheduledTime = new DateTime($scheduledFor);
    $scheduledForDisplay = $scheduledTime->format('M d, Y @ h:i A');
}

// 🌟 Determine if items have inactive categories
$itemsWithInactiveCategories = [];
if (!empty($order['items'])) {
    foreach ($order['items'] as $item) {
        // Check if item has category info and if it's active
        $categoryStatus = $item['category_status'] ?? 'unknown';
        if ($categoryStatus !== 'active') {
            $itemsWithInactiveCategories[] = $item;
        }
    }
}

$hasInactiveItems = !empty($itemsWithInactiveCategories);
?>

<div class="nh-card nh-order-card nh-scheduled-order-card"
  data-order-id="<?= $orderId ?>"
  data-scheduled="true"
  data-created-at="<?php echo $order['created_at']; ?>"
  style="border: 2px solid #ff9800; position: relative;">

  <!-- 🌟 SCHEDULED BADGE -->
  <div style="position: absolute; top: 8px; right: 8px; background: #ff9800; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold;">
    ⏱ SCHEDULED
  </div>

  <div class="nh-card-header">
    <div style="width: 100%; padding-right: 100px;">
      <p class="nh-order-number flow-text"><?= $orderNumber ?></p>
      
      <!-- Scheduled time display -->
      <div style="background: #fff3e0; padding: 8px 12px; border-radius: 4px; margin-bottom: 8px; border-left: 4px solid #ff9800;">
        <strong style="color: #e65100;">Scheduled for:</strong>
        <span style="color: #666;"><?= $scheduledForDisplay ?></span>
      </div>

      <!-- 🌟 WARNING: Items with inactive categories -->
      <?php if ($hasInactiveItems): ?>
        <div style="background: #ffebee; padding: 8px 12px; border-radius: 4px; margin-bottom: 8px; border-left: 4px solid #c62828;">
          <strong style="color: #c62828;">⚠️ Items with Inactive Categories:</strong>
          <ul style="margin: 4px 0 0 0; padding-left: 20px; font-size: 0.875rem;">
            <?php foreach ($itemsWithInactiveCategories as $item): ?>
              <li style="color: #c62828;">
                <?= htmlspecialchars($item['product_name'] ?? 'Unknown') ?>
                <span style="font-size: 0.75rem; color: #d32f2f;">(❌ Category not active)</span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if (!empty($order['sandbox_mode'])): ?>
        <span class="nh-badge" style="background: #ef6c00; color: #fff;">SANDBOX — NO PAYMENT COLLECTED</span>
      <?php endif; ?>
      <span class="nh-badge" style="background: #ff9800; color: white;">PAYMENT AUTHORIZED (Pending Capture)</span>
      <h4 style="margin: 8px 0 0.5rem 0;">Order Details</h4>
    </div>
  </div>

  <div class="nh-card-body">
    <!-- Order Items -->
    <div class="nh-order-items">
      <?php foreach ($order['items'] as $item): ?>
        <?php 
          $categoryStatus = $item['category_status'] ?? 'unknown';
          $isInactive = $categoryStatus !== 'active';
          $categoryName = $item['category_name'] ?? 'Unknown';
          $opacity = $isInactive ? '0.6' : '1';
          $backgroundColor = $isInactive ? '#ffebee' : 'transparent';
        ?>
        <div class="nh-order-item" style="opacity: <?= $opacity ?>; background: <?= $backgroundColor ?>; padding: 8px; border-radius: 4px; margin-bottom: 4px;">
          <span class="nh-order-item-name"><?php echo htmlspecialchars($item['product_name']); ?></span>
          <span class="nh-order-item-quantity" style="padding: 0 4px;">x<?php echo intval($item['quantity']); ?></span>
          <span class="nh-order-item-price">$<?php echo number_format(floatval($item['price_at_order']), 2); ?></span>
          
          <!-- 🌟 Category Status Indicator -->
          <?php if ($isInactive): ?>
            <span style="display: inline-block; margin-left: 8px; padding: 2px 6px; background: #d32f2f; color: white; border-radius: 3px; font-size: 0.75rem; font-weight: bold;">
              ❌ Category Inactive
            </span>
          <?php else: ?>
            <span style="display: inline-block; margin-left: 8px; padding: 2px 6px; background: #388e3c; color: white; border-radius: 3px; font-size: 0.75rem;">
              ✓ <?= htmlspecialchars($categoryName) ?>
            </span>
          <?php endif; ?>
        </div>

        <div class="nh-order-item-meta">
          <?php
          $meta = json_decode($item['meta'], true);
          if (!empty($meta)) {
            foreach ($meta as $key => $value) {
              if (is_array($value)) {
                echo '<div><strong>' . htmlspecialchars(ucfirst(str_replace('_', ' ', $key))) . ':</strong> ' . htmlspecialchars(implode(', ', $value)) . '</div>';
              } else {
                echo '<div><strong>' . htmlspecialchars(ucfirst(str_replace('_', ' ', $key))) . ':</strong> ' . htmlspecialchars($value) . '</div>';
              }
            }
          }
          ?>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Order Details -->
    <div class="nh-order-details">
      <div class="nh-order-detail-item">
        <span class="nh-order-detail-label">Amount</span>
        <span class="nh-order-detail-value">$<?php echo number_format($order['subtotal_amount'], 2); ?></span>
      </div>
      <div class="nh-order-detail-item">
        <span class="nh-order-detail-label">Placed</span>
        <span class="nh-order-detail-value"><?php echo date('M d, h:i A', strtotime($order['created_at'])); ?></span>
      </div>
      <div class="nh-order-detail-item">
        <span class="nh-order-detail-label">Customer</span>
        <span class="nh-order-detail-value"><?php echo htmlspecialchars($order['customer_name'] ?? 'Unknown'); ?></span>
      </div>
      <div class="nh-order-detail-item">
        <span class="nh-order-detail-label">Delivery Address</span>
        <span class="nh-order-detail-value" style="font-size: 0.875rem;"><?php echo htmlspecialchars($order['delivery_address'] ?? $order['pickup_address'] ?? 'Pickup'); ?></span>
      </div>
      <?php if (!empty($order['delivery_location']['notes'])): ?>
        <div class="nh-order-detail-item">
          <span class="nh-order-detail-label">Delivery Notes</span>
          <span class="nh-order-detail-value" style="font-size: 0.875rem;"><?php echo htmlspecialchars($order['delivery_location']['notes']); ?></span>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- 🌟 ACTION FOOTER -->
  <div class="nh-card-footer">
    <div class="card-action" style="display: flex; gap: 8px; justify-content: space-between; flex-wrap: wrap;">
      
      <!-- Accept Button (Green) -->
      <button class="btn waves-effect waves-light" 
        style="background: #388e3c; flex: 1; min-width: 120px;"
        onclick="promoteScheduledOrder('<?= $orderId ?>', this)">
        <i class="fas fa-check-circle left"></i> Accept Order
      </button>

      <!-- Reject Button (Red) -->
      <button class="btn waves-effect waves-light red" 
        style="flex: 1; min-width: 120px;"
        onclick="rejectScheduledOrder('<?= $orderId ?>', this)">
        <i class="fas fa-times-circle left"></i> Reject
      </button>
    </div>

    <!-- Loading spinner (hidden by default) -->
    <div class="nh-order-loading" style="display: none; text-align: center; padding: 1rem; color: #ff9800;">
      <i class="fas fa-spinner fa-spin"></i> Processing...
    </div>
  </div>
</div>

<script>
// 🌟 Accept (Promote) Scheduled Order
function promoteScheduledOrder(orderId, buttonEl) {
  if (!confirm('Accept this scheduled order and charge payment?')) {
    return;
  }

  const card = document.querySelector(`.nh-scheduled-order-card[data-order-id="${orderId}"]`);
  const loader = card.querySelector('.nh-order-loading');
  const buttons = card.querySelectorAll('.card-action button');

  // Disable buttons and show loader
  buttons.forEach(btn => btn.disabled = true);
  loader.style.display = 'block';

  mb.ajax({
    type: 'POST',
    url: '/?api=neighborhub&action=promote_scheduled_order',
    data: JSON.stringify({
      order_id: orderId
    }),
    success: function(response) {
      if (response.success) {
        M.toast({ html: '✓ Order accepted! Payment captured.', classes: 'green' });
        // Animate card removal
        card.style.opacity = '0.5';
        setTimeout(() => card.remove(), 300);
        // Refresh order list
        location.reload();
      } else {
        M.toast({ html: 'Error: ' + (response.error || 'Unknown error'), classes: 'red' });
        buttons.forEach(btn => btn.disabled = false);
        loader.style.display = 'none';
      }
    },
    error: function(xhr) {
      let errorMsg = 'Network error';
      try {
        const response = JSON.parse(xhr.responseText);
        errorMsg = response.error || errorMsg;
      } catch (e) {}
      M.toast({ html: errorMsg, classes: 'red' });
      buttons.forEach(btn => btn.disabled = false);
      loader.style.display = 'none';
    }
  });
}

// 🌟 Reject Scheduled Order
function rejectScheduledOrder(orderId, buttonEl) {
  if (!confirm('Reject this order? Customer will be refunded.')) {
    return;
  }

  const card = document.querySelector(`.nh-scheduled-order-card[data-order-id="${orderId}"]`);
  const loader = card.querySelector('.nh-order-loading');
  const buttons = card.querySelectorAll('.card-action button');

  // Disable buttons and show loader
  buttons.forEach(btn => btn.disabled = true);
  loader.style.display = 'block';

  mb.ajax({
    type: 'POST',
    url: '/?api=neighborhub&action=cancel_scheduled_order',
    data: JSON.stringify({
      order_id: orderId,
      reason: 'merchant_rejected'
    }),
    success: function(response) {
      if (response.success) {
        M.toast({ html: '✓ Order rejected and refunded.', classes: 'green' });
        // Animate card removal
        card.style.opacity = '0.5';
        setTimeout(() => card.remove(), 300);
        // Refresh order list
        location.reload();
      } else {
        M.toast({ html: 'Error: ' + (response.error || 'Unknown error'), classes: 'red' });
        buttons.forEach(btn => btn.disabled = false);
        loader.style.display = 'none';
      }
    },
    error: function(xhr) {
      let errorMsg = 'Network error';
      try {
        const response = JSON.parse(xhr.responseText);
        errorMsg = response.error || errorMsg;
      } catch (e) {}
      M.toast({ html: errorMsg, classes: 'red' });
      buttons.forEach(btn => btn.disabled = false);
      loader.style.display = 'none';
    }
  });
}
</script>

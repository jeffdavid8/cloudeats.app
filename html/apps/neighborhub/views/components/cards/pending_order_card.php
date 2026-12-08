<?
if (!defined('MB_RUNNING')) exit;
/**
 * 
 * @var array $order 
 * */
?>

<div class="nh-card nh-order-card"
  data-order-id="<?php echo intval($order['id']); ?>"
  data-manual-payment="<?= in_array($order['payment_method'] ?? '', ['CASH', 'EXTERNAL_CARD'], true) && empty($order['sandbox_mode']) ? 'true' : 'false' ?>"
  data-scheduled="<?= !empty($order['scheduled_for']) ? 'true' : 'false' ?>"
  data-created-at="<?php echo $order['created_at']; ?>">

  <div class="nh-card-header">
    <div style="width: 100%">
      <p class="nh-order-number flow-text"><?php echo htmlspecialchars($order['order_number']); ?></p>
      <?php if (!empty($order['sandbox_mode'])): ?>
        <span class="nh-badge" style="background: #ef6c00; color: #fff;">SANDBOX — NO PAYMENT COLLECTED</span>
      <?php endif; ?>
      <?php if (in_array($order['payment_method'] ?? '', ['CASH', 'EXTERNAL_CARD'], true)): ?>
        <span class="nh-badge">WALK-IN — <?= htmlspecialchars(str_replace('_', ' ', $order['payment_method'])) ?></span>
      <?php endif; ?>
      <span class="nh-badge badge-<?php echo strtolower($order['state']); ?> right">
        <?php echo htmlspecialchars(str_replace('_', ' ', $order['state'])); ?>
      </span>
      <h4 style="margin: 0; margin-bottom: 0.5rem;">Order Details</h4>
    </div>
  </div>

  <div class="nh-card-body">
    <div class="nh-order-items">
      <?php foreach ($order['items'] as $item): ?>
        <div class="nh-order-item">
          <span class="nh-order-item-name"><?php echo htmlspecialchars($item['product_name']); ?></span>
          <span class="nh-order-item-quantity" style="padding: 0 4px;">x<?php echo intval($item['quantity']); ?></span>
          <span class="nh-order-item-price">$<?php echo number_format(floatval($item['price_at_order']), 2); ?></span>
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
        <span class="nh-order-detail-label">Pickup Address</span>
        <span class="nh-order-detail-value" style="font-size: 0.875rem;"><?php echo htmlspecialchars($order['pickup_address']); ?></span>
      </div>
      <div class="nh-order-detail-item">
        <span class="nh-order-detail-label">Delivery Address</span>
        <span class="nh-order-detail-value" style="font-size: 0.875rem;"><?php echo htmlspecialchars($order['delivery_address']); ?></span>
      </div>
    </div>
  </div>

  <div class="nh-card-footer">
    <div class="card-action" style="display: flex; gap: 8px; justify-content: space-between;">
      <button class="btn waves-effect waves-light green" onclick="confirmOrder('<?= $order['id'] ?>')">
        <i class="fas fa-check left"></i> Confirm
      </button>
      <button class="btn waves-effect waves-light red lighten-1" onclick="denyOrder('<?= $order['id'] ?>')">
        <i class="fas fa-times left"></i> Deny
      </button>
    </div>
  </div>

</div>
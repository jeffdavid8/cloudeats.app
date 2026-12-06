# Quick Reference: Order Scheduling Implementation

**Last Updated:** 2026-11-23  
**Status:** Plan Complete - Ready for Implementation  
**Total Effort:** 25-30 hours

---

## 📋 Executive Summary

Feasible with moderate effort. Key decisions needed on payment timing and auto-promotion.

**Documents:**
- [Main Plan](./PLAN_ORDER_SCHEDULING.md) - Full analysis
- [Schema Guide](./SCHEMA_UPDATE_ORDER_SCHEDULING.md) - Database changes

---

## 🔧 Key File Changes Required

### 1. Database Schema (MUST DO FIRST)
**File:** `/html/apps/neighborhub/neighborhub.app.php`

**Location A - Line ~1437-1486 (CREATE TABLE neighborhub_orders):**
```diff
      meta JSON NOT NULL,
+     scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP',
+     scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')),
      FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
```

**Location B - Line ~1595 (CREATE INDEX section):**
```diff
    CREATE INDEX idx_nh_track_order ON neighborhub_delivery_tracking(order_id, created_at);
+   CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_for, scheduled_status);
    ";
```

---

### 2. Order Model (`order.model.php`)
**Add 4 new static methods:**

```php
// Method 1: Create scheduled order
public static function createScheduled(
    $customerId, $merchantId, $itemsArray, $subtotal, $processingFee, $platformFee,
    $deliveryRequested, $deliveryFee, $tips, $salesTax, $totalAmount,
    $pickupAddress, $deliveryAddress, $notes, 
    $scheduledFor = null,  // NEW PARAM
    $stripePaymentIntentId = null, $meta = '{}', $sandboxMode = false
): int|false
{
    // Like create() but with state='SCHEDULED_PENDING' and scheduled_for/scheduled_status set
}

// Method 2: Get orders ready to promote
public static function getReadyToConfirm($merchantId, ?DateTimeImmutable $now = null): array
{
    // SELECT * WHERE merchant_id = $merchantId 
    //   AND scheduled_status = 'active' 
    //   AND (scheduled_for IS NULL OR scheduled_for <= NOW())
}

// Method 3: Promote from scheduled
public static function promoteFromScheduled($orderId): bool
{
    // UPDATE state='PENDING_CONFIRMATION', scheduled_status='confirmed'
}

// Method 4: Cancel scheduled order
public static function cancelScheduled($orderId, $reason = 'customer_requested'): bool
{
    // UPDATE scheduled_status='cancelled', cancelled_at=NOW()
}
```

---

### 3. Merchant Model (`merchant.model.php`)
**Add 1 new static method:**

```php
public static function canScheduleOrders($merchant, ?DateTimeImmutable $now = null): array
{
    // Returns: ['allowed' => bool, 'reason' => string, 'next_open_time' => DateTime|null]
    // Check if merchant is online or will be online soon
}
```

---

### 4. Checkout API (`neighborhub.api.php`)
**Update `create_checkout_session` handler (~line 637):**

```php
case 'create_checkout_session':
    // ... existing code ...
    
    // NEW: Check merchant operational status
    $operationalStatus = Merchant::getOperationalStatus($merchant);
    $canSchedule = Merchant::canScheduleOrders($merchant);
    
    if (!$operationalStatus['status'] === 'open') {
        if (!$canSchedule['allowed']) {
            send_json_response(['error' => 'Merchant not accepting orders.'], 400);
            return;
        }
        
        // Check if customer wants to schedule
        $scheduleOption = get_var('schedule_option');
        if (!$scheduleOption) {
            send_json_response([
                'error' => 'Merchant offline. Schedule order?',
                'requires_scheduling' => true,
                'scheduling_options' => ['asap_when_open' => ...]
            ], 400);  // Soft error
            return;
        }
        
        // Store in session
        $_SESSION['nh_pending_checkout']['is_scheduled'] = true;
        $_SESSION['nh_pending_checkout']['scheduled_for'] = $scheduleOption;
    }
    // ... rest of checkout ...
```

---

### 5. Order Creation Action (`create.order.action.php`)
**Update order state assignment (~line 60-120):**

```php
// After merchant validation
$isScheduled = $pendingOrder['is_scheduled'] ?? false;
$scheduledFor = $pendingOrder['scheduled_for'] ?? null;

// Determine order state
$orderState = $isScheduled ? 'SCHEDULED_PENDING' : 'PENDING_CONFIRMATION';

// Create order with new state
$newOrderId = Order::create(
    $customerId, $merchantId, $lineItems, $merchantSubtotal,
    $pendingOrder['processing_fee'], $pendingOrder['platform_fee'],
    $pendingOrder['delivery_requested'], $deliveryFee,
    $pendingOrder['tips'], $pendingOrder['sales_tax'], $pendingOrder['total_amount'],
    $merchant->address, $deliveryAddress, $deliveryNotes,
    $orderState,  // Changed: use variable
    $pendingOrder['stripe_payment_intent_id'] ?? null,
    '{}',
    !empty($pendingOrder['sandbox_mode'])
);

// If scheduled, store scheduled_for
if ($newOrderId && $isScheduled) {
    $db = $app->db;
    $stmt = $db->prepare("UPDATE neighborhub_orders SET scheduled_for = ? WHERE id = ?");
    $stmt->execute([$scheduledFor, $newOrderId]);
}
```

---

### 6. Shopping Cart UI (`shopping_cart.php`)
**Add conditional notice before checkout button (~line 167):**

```html
<div id="nh-scheduling-notice" style="display:none; padding:10px; border-radius:4px; 
     background:#fff3cd; border:1px solid #ffc107; margin-bottom:10px;">
    <strong>Merchant is currently closed</strong>
    <p id="nh-scheduling-message"></p>
    <div id="nh-scheduling-options" style="margin-top:8px;">
        <label>
            <input type="radio" name="scheduling" value="asap" checked /> 
            <span id="nh-schedule-asap-label">As soon as they open</span>
        </label>
    </div>
</div>

<button id="nh-checkout-stripe-btn" class="btn btn-large teal accent-4 waves-effect waves-light" 
        style="width: 100%; font-weight: 600; border-radius: 4px;">
    Proceed to Checkout
</button>
```

**Add JavaScript (can be inline or separate file):**

```javascript
function checkMerchantStatus() {
    const merchantId = NHCart.getActiveMerchantId();
    mb.ajax({
        url: '/?api=neighborhub&action=get_merchant_status',
        data: { merchant_id: merchantId },
        success: (res) => {
            if (!res.operational) {
                $('#nh-scheduling-notice').show();
                $('#nh-scheduling-message').text(
                    `They're closed. Next open: ${new Date(res.next_open_time).toLocaleString()}`
                );
                NHCart.setSchedulingPreference({
                    is_scheduled: true,
                    next_open_time: res.next_open_time
                });
            } else {
                $('#nh-scheduling-notice').hide();
                NHCart.setSchedulingPreference(null);
            }
        }
    });
}

// Check on load and every 30 seconds
setInterval(checkMerchantStatus, 30000);
checkMerchantStatus();

// Include in checkout button click
$('#nh-checkout-stripe-btn').on('click', function() {
    const scheduling = NHCart.getSchedulingPreference();
    // Add to Stripe checkout data
});
```

---

### 7. Merchant Dashboard (`merchant_dashboard.php`)
**Add scheduled orders section (~line 150, before pending queue):**

```php
<?php
$readyScheduled = Order::getReadyToConfirm($merchantId);
if (!empty($readyScheduled)):
?>
<section class="nh-scheduled-queue" style="margin-bottom: 3rem; padding:15px; 
         background:#e3f2fd; border-radius:4px; border-left:4px solid #2196F3;">
    <h3 style="color:#1976D2; margin-top:0;">
        <?= count($readyScheduled) ?> Scheduled Orders Ready
    </h3>
    <p>These orders were scheduled while you were offline and are now ready to confirm.</p>
    
    <?php foreach ($readyScheduled as $order): ?>
    <div class="nh-scheduled-order-card" style="background:white; padding:12px; 
         margin:8px 0; border-radius:3px;">
        <div style="display:flex; justify-content:space-between;">
            <div>
                <strong>Order #<?= htmlspecialchars($order['order_number']) ?></strong>
                <p style="margin:4px 0; font-size:12px; color:#666;">
                    Scheduled for: <?= date('M d, g:i A', strtotime($order['scheduled_for'] ?? $order['created_at'])) ?>
                </p>
            </div>
            <button class="btn-small teal accent-4" onclick="confirmScheduledOrder(<?= $order['id'] ?>)">
                Confirm
            </button>
        </div>
    </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>
```

---

### 8. API Endpoint for Promoting Orders
**New action in `neighborhub.api.php`:**

```php
case 'promote_scheduled_orders':
    $merchantId = intval(get_var('merchant_id'));
    
    // Verify merchant owns this store
    if (!AuthManager::isAuthenticated()) {
        send_json_response(['error' => 'Unauthorized'], 401);
        return;
    }
    
    $promoted = [];
    $ready = Order::getReadyToConfirm($merchantId);
    
    foreach ($ready as $order) {
        if (Order::promoteFromScheduled($order['id'])) {
            $promoted[] = $order['id'];
        }
    }
    
    send_json_response([
        'success' => true,
        'promoted_count' => count($promoted),
        'promoted_ids' => $promoted
    ]);
    break;
```

---

## ⚙️ Implementation Order

1. **Day 1:** Database schema changes (1-2 hrs)
   - Edit `neighborhub_install_db()` function
   - Test on staging via `_install_db()`

2. **Day 2:** Backend models (4-5 hrs)
   - Add Order model methods
   - Add Merchant model method
   - Unit test

3. **Day 3:** Checkout flow (5-6 hrs)
   - Update checkout API
   - Update order creation action
   - Integration test

4. **Day 4-5:** Frontend & Dashboard (6-8 hrs)
   - Shopping cart UI + JS
   - Merchant dashboard section
   - E2E testing

5. **Day 5:** Final QA & Deployment (3-4 hrs)
   - Full workflow testing
   - Staging validation
   - Production rollout

---

## 🚀 Decision Points (Approval Needed)

1. **Payment Timing**
   - [ ] Charge immediately via Stripe (simple, risk refunds)
   - [ ] Request payment at fulfillment (complex)

2. **Auto-Promotion**
   - [ ] Manual: Merchant confirms scheduled orders
   - [ ] Automatic: Scheduled orders auto-promote when merchant comes online

3. **Scheduling Window**
   - [ ] ASAP only (simplest)
   - [ ] ASAP + specific time within 7 days (more flexible)

4. **Refund Policy**
   - [ ] Full refund if merchant rejects
   - [ ] Deduct platform fee?
   - [ ] Store reason in meta?

5. **No Active Menus**
   - [ ] Implement in Phase 2
   - [ ] Include in Phase 1 (adds complexity)

---

## 📊 Success Metrics

Track after launch:
- Scheduled orders as % of total (target: 5-10%)
- Merchant confirm rate on scheduled (target: >80%)
- Refund rate on cancelled (target: <2%)
- Customer satisfaction (target: >4.0/5)
- Error rate (target: <0.5%)

---

## 🔄 Rollback

If critical issues:
1. Remove columns from `neighborhub.app.php` function
2. Run `_install_db()` to reset schema OR use:
   ```sql
   ALTER TABLE neighborhub_orders 
   DROP COLUMN scheduled_for,
   DROP COLUMN scheduled_status,
   DROP INDEX idx_nh_orders_scheduled;
   ```
3. Disable scheduling feature flag in checkout API

---

**Next Steps:** Get approval on 5 decision points, then proceed with implementation.

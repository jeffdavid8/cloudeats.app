# Order Scheduling Feature Plan
## Add Order Scheduling When Merchant Goes Offline

**Date Created:** 2026-11-23  
**Status:** Planning / Analysis  
**Scope:** Neighborhub App - Customer Ordering System

---

## Executive Summary

This plan evaluates the technical effort required to implement **order scheduling** when:
1. **Primary Scenario:** A merchant becomes offline (status = 'offline' or outside store hours)
2. **Secondary Scenario (Conditional):** A merchant has no active menus or menu categories

This feature allows customers to place orders that are queued and confirmed when the merchant returns online (or when menus/categories become active).

---

## Current State Analysis

### 1. Merchant Status System

**Current Implementation:**
- **Status Field:** `neighborhub_merchants.status` (VARCHAR 20)
  - Values: `'online'`, `'offline'`, `'active'`, `'paused'`, `'suspended'`, `'disabled'`
  - Manual override: Merchant can toggle status
  - Hours-based: Determined by `store_hours` JSON field

- **Operational Status Method:** `Merchant::getOperationalStatus($merchant, ?DateTimeImmutable $now)`
  - Checks manual status first
  - Falls back to hours checking via `VendorHoursChecker::getOperationalDetails()`
  - Returns: `['status' => 'closed'|'open', 'reason' => 'manual_override'|'outside_hours', 'label' => string, 'message' => string]`

**Limitation:** Currently no "scheduled for later" capability — orders only allowed when status = 'online' and within hours.

---

### 2. Order Model & Schema

**Current Order Table Structure:**
```sql
CREATE TABLE neighborhub_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(100) UNIQUE NOT NULL,
    customer_id INT NOT NULL,
    merchant_id INT NOT NULL,
    -- ... fees and amounts ...
    state VARCHAR(50) NOT NULL DEFAULT 'PENDING_CONFIRMATION',
    -- ... address, payment, delivery info ...
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME,
    ready_at DATETIME,
    picked_up_at DATETIME,
    delivered_at DATETIME,
    cancelled_at DATETIME,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    -- ... foreign keys ...
);
```

**Current State Workflow:**
- `PENDING_CONFIRMATION` → Awaiting merchant confirmation
- `CONFIRMED` → Merchant acknowledged
- `READY` → Items prepared
- `PICKED_UP` → Courier has order
- `DELIVERED` → Order completed
- Cancelled states also exist

**Missing Capability:** No `scheduled_for` or `scheduled_start_time` field to indicate when order should be fulfilled.

---

### 3. Order Creation Flow

**Current Process (via `create.order.action.php`):**

```
1. Customer adds items to cart (via shopping_cart.php sidenav)
2. Session stores pending order: $_SESSION['nh_pending_checkout']
3. Stripe checkout session created via neighborhub.api.php
4. Payment processed via Stripe
5. Checkout callback: create.order.action.php executes
6. Order::create() inserts new record with state='PENDING_CONFIRMATION'
7. Merchant sees order in dashboard (nh-pending-queue)
```

**Current Validation:**
- Merchant must be online (status check in cart/checkout)
- Cart doesn't prevent submission if merchant goes offline mid-checkout
- No pre-flight check for merchant operational status before payment processing

---

### 4. Menu & Category Status

**Menu Activity System:**
- `neighborhub_menus.is_active` (TINYINT): 0 or 1
- `neighborhub_menu_categories.status` (VARCHAR 20): `'active'` or `'inactive'`
- `Menu::getProductsGroupedByCategory($menuId, $activeOnly = false)` filters by status
- Merchant staff can deactivate individual menus/categories at any time

**Current UI Behavior (merchant_products.php):**
```php
if (empty($menus)) {
    echo '<div class="container"><p>This merchant currently has no active menus available.</p></div>';
}
```
- Shows empty state when no active menus
- Cart/checkout likely disabled via UI but not enforced server-side

---

## Requirements Assessment

### Requirement 1: Offline Merchant Order Scheduling

**Question 1.1:** Should we allow customers to schedule orders when merchant is offline?
- **Decision Required:** Yes/No and when
  - If merchant's store_hours show they open in 2 hours: Allow scheduling?
  - If merchant's status = 'paused': Allow scheduling for when they resume?

**Question 1.2:** What scheduling options should customers have?
- **Option A:** Only allow "ASAP when merchant opens" (simple, no time picker)
- **Option B:** Allow specific time selection within next 7 days (complex)
- **Option C:** Hybrid: "ASAP" or "Pick a time" with restrictions

**Question 1.3:** Should payment be collected immediately or when order is confirmed?
- **Option A:** Collect now (Stripe) → If merchant doesn't confirm, refund
- **Option B:** Reserve payment (Stripe hold) → Charge when confirmed
- **Option C:** Collect at fulfillment time (requires additional payment setup)

**Question 1.4:** How should scheduled orders appear in merchant dashboard?
- **Option A:** Separate "Scheduled Orders" section
- **Option B:** Mixed in main queue with visual indicator (time badge)
- **Option C:** Automatic promotion to PENDING when merchant comes online

---

### Requirement 2: No Active Menus/Categories Scenario

**Question 2.1:** Should we treat "no active menus" the same as "offline"?
- **Analysis:** 
  - Merchant is technically online but not accepting orders
  - Likely temporary (staff toggling categories for setup)
  - Less critical than full offline scenario
  
- **Recommendation:** Implement separately or as phase 2
  - Different business logic (not time-dependent)
  - Requires category-aware scheduling ("When category X goes live")

---

## Technical Implementation Plan

### Phase 1: Offline Scheduling (MVP)

#### 1.1 Database Schema Changes

**Update existing `neighborhub_install_db()` function in `/html/apps/neighborhub/neighborhub.app.php`**

The app uses a PHP-based schema installation (not SQL migrations). Update the `neighborhub_orders` table definition within the `neighborhub_install_db()` function (starting around line 1437):

**Add these columns to the CREATE TABLE neighborhub_orders statement:**
```sql
-- Within the CREATE TABLE neighborhub_orders block, add:
scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP',
scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')),
```

**Add this index to the CREATE INDEX section (after line ~1595):**
```sql
CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_for, scheduled_status);
```

**Rationale:**
- `scheduled_for`: Stores customer's preferred fulfillment time
- `scheduled_status`: Tracks if scheduled order still pending confirmation or already confirmed
- Index enables efficient queries: "Get all scheduled orders for merchant X ready to confirm"

**Migration Path:**
- Since this app reinitializes schema via `neighborhub_install_db()` on demand, the new columns will be created when the function is called
- For existing databases: Either call `_install_db()` via admin panel or run ALTER TABLE manually:
  ```sql
  ALTER TABLE neighborhub_orders 
  ADD COLUMN scheduled_for DATETIME NULL,
  ADD COLUMN scheduled_status VARCHAR(20) DEFAULT 'active',
  ADD INDEX idx_nh_orders_scheduled (merchant_id, scheduled_for, scheduled_status);
  ```

---

#### 1.2 Order Model Updates

**New Static Methods:**

```php
// File: order.model.php

class Order {
    // ... existing methods ...
    
    /**
     * Create a scheduled order (when merchant is offline)
     * 
     * @param int $customerId
     * @param int $merchantId
     * @param array $itemsArray
     * @param float $subtotal
     * @param DateTime|null $scheduledFor - When to fulfill (null = ASAP when merchant opens)
     * @return int|false Order ID on success
     */
    public static function createScheduled(
        $customerId, 
        $merchantId, 
        $itemsArray, 
        $subtotal, 
        $processingFee, 
        $platformFee, 
        $deliveryRequested, 
        $deliveryFee, 
        $tips, 
        $salesTax, 
        $totalAmount, 
        $pickupAddress, 
        $deliveryAddress, 
        $notes, 
        $scheduledFor = null,
        $stripePaymentIntentId = null, 
        $meta = '{}', 
        $sandboxMode = false
    ) {
        // Similar to create() but sets scheduled_for and scheduled_status = 'active'
        // State should be 'PENDING_CONFIRMATION' or new 'SCHEDULED_PENDING'
    }
    
    /**
     * Get all scheduled orders ready to be promoted to PENDING_CONFIRMATION
     * Called when merchant comes online
     * 
     * @param int $merchantId
     * @param DateTimeImmutable $now
     * @return array Array of scheduled orders
     */
    public static function getReadyToConfirm($merchantId, ?DateTimeImmutable $now = null): array {
        // SELECT * WHERE merchant_id = $merchantId 
        //   AND scheduled_status = 'active' 
        //   AND (scheduled_for IS NULL OR scheduled_for <= NOW())
        //   AND state = 'SCHEDULED_PENDING'
    }
    
    /**
     * Promote scheduled order to PENDING_CONFIRMATION (merchant came online)
     * 
     * @param int $orderId
     * @return bool
     */
    public static function promoteFromScheduled($orderId): bool {
        // UPDATE set state = 'PENDING_CONFIRMATION', scheduled_status = 'confirmed'
    }
    
    /**
     * Cancel a scheduled order before merchant confirms it
     * 
     * @param int $orderId
     * @param string $reason
     * @return bool
     */
    public static function cancelScheduled($orderId, $reason = 'customer_requested'): bool {
        // UPDATE set scheduled_status = 'cancelled', cancelled_at = NOW()
        // Should trigger refund via Stripe
    }
}
```

---

#### 1.3 Merchant Model Enhancement

```php
// File: merchant.model.php

class Merchant {
    // ... existing methods ...
    
    /**
     * Determine if merchant can accept scheduled orders
     * 
     * @param Merchant $merchant
     * @param DateTimeImmutable|null $now
     * @return array ['allowed' => bool, 'reason' => string, 'next_open_time' => DateTime|null]
     */
    public static function canScheduleOrders($merchant, ?DateTimeImmutable $now = null): array {
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('America/Indiana/Indianapolis'));
        $operationalStatus = self::getOperationalStatus($merchant, $now);
        
        // If online: Yes, they can schedule for future
        if ($operationalStatus['status'] === 'open') {
            return ['allowed' => true, 'reason' => 'merchant_open'];
        }
        
        // If offline due to hours: Check if they have a scheduled open time
        if ($operationalStatus['reason'] === 'outside_hours') {
            $nextOpen = VendorHoursChecker::getNextOpenTime($merchant->store_hours, $now);
            if ($nextOpen) {
                return ['allowed' => true, 'reason' => 'will_be_open', 'next_open_time' => $nextOpen];
            }
        }
        
        // If offline due to manual pause/suspension: Don't allow
        return ['allowed' => false, 'reason' => $operationalStatus['reason'] ?? 'unknown'];
    }
}
```

---

#### 1.4 Checkout Flow Modifications

**File: `neighborhub.api.php`**

**Function: `create_checkout_session` handler**

**Current Logic:**
```php
// Existing: Only allow if merchant is online
if ($merchant->status !== 'online') {
    send_json_response(['error' => 'Merchant is currently offline.'], 400);
}
```

**New Logic:**
```php
// Check if merchant is online
$operationalStatus = Merchant::getOperationalStatus($merchant);
$canSchedule = Merchant::canScheduleOrders($merchant);

$checkoutContext = [
    'merchant_online' => $operationalStatus['status'] === 'open',
    'can_schedule' => $canSchedule['allowed'],
    'schedule_reason' => $canSchedule['reason'] ?? null,
    'next_open_time' => $canSchedule['next_open_time'] ?? null,
];

// Determine if order is scheduled
$isScheduled = false;
$scheduledFor = null;

if (!$checkoutContext['merchant_online']) {
    if (!$canSchedule['allowed']) {
        send_json_response(['error' => 'Merchant is not accepting orders.'], 400);
        return;
    }
    
    // Check if customer indicated they want to schedule
    $scheduleOption = get_var('schedule_option'); // 'asap_when_open' or timestamp
    if (!$scheduleOption) {
        send_json_response([
            'error' => 'Merchant is offline. Would you like to schedule this order?',
            'requires_scheduling' => true,
            'scheduling_options' => [
                'asap_when_open' => [
                    'label' => 'As soon as they open',
                    'next_open_time' => $canSchedule['next_open_time']->format('c')
                ]
            ]
        ], 400); // Soft error asking for scheduling preference
        return;
    }
    
    $isScheduled = true;
    $scheduledFor = ($scheduleOption === 'asap_when_open') 
        ? null 
        : DateTime::createFromFormat('c', $scheduleOption);
}

// Store in session for later use
$_SESSION['nh_pending_checkout']['is_scheduled'] = $isScheduled;
$_SESSION['nh_pending_checkout']['scheduled_for'] = $scheduledFor?->format('Y-m-d H:i:s');
$_SESSION['nh_pending_checkout']['merchant_operational_at_checkout'] = $checkoutContext['merchant_online'];

// ... rest of checkout flow ...
```

---

#### 1.5 Order Creation Action Update

**File: `create.order.action.php`**

**Current:** Always creates with state='PENDING_CONFIRMATION'

**New Logic:**
```php
// After line ~60 where we validate merchant exists

$isScheduled = $pendingOrder['is_scheduled'] ?? false;
$scheduledFor = $pendingOrder['scheduled_for'] ?? null;

// Validate scheduled_for is in reasonable range if provided
if ($isScheduled && $scheduledFor) {
    $scheduledTime = DateTime::createFromFormat('Y-m-d H:i:s', $scheduledFor);
    $now = new DateTime('now');
    
    if ($scheduledTime < $now) {
        session_notify('Scheduled time is in the past. Please reschedule.', 'error');
        return;
    }
    
    if ($scheduledTime > $now->modify('+30 days')) {
        session_notify('Orders can only be scheduled up to 30 days in advance.', 'error');
        return;
    }
}

// When creating order, pass scheduled info
$newOrderId = Order::create(
    // ... existing params ...
    $state = $isScheduled ? 'SCHEDULED_PENDING' : 'PENDING_CONFIRMATION',
    // ... 
);

// If order was created and is scheduled, store scheduled_for
if ($newOrderId && $isScheduled) {
    $db = $app->db;
    $stmt = $db->prepare("UPDATE neighborhub_orders SET scheduled_for = ? WHERE id = ?");
    $stmt->execute([
        $scheduledFor ?? null,
        $newOrderId
    ]);
}

// ... rest of event logging ...
```

---

#### 1.6 Frontend Changes

**Shopping Cart Component: `shopping_cart.php`**

**New UI Section (before checkout button):**
```html
<div id="nh-scheduling-notice" style="display:none; padding:10px; border-radius:4px; background:#fff3cd; border:1px solid #ffc107; margin-bottom:10px;">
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

**JavaScript Logic:**
```javascript
// In shopping_cart.php or separate included file
function checkMerchantStatus() {
    const merchantId = NHCart.getActiveMerchantId();
    
    // Poll merchant status via API
    mb.ajax({
        url: '/?api=neighborhub&action=get_merchant_status',
        data: { merchant_id: merchantId },
        success: (res) => {
            if (!res.operational) {
                $('#nh-scheduling-notice').show();
                $('#nh-scheduling-message').text(
                    `They're closed now. Next open: ${new Date(res.next_open_time).toLocaleString()}`
                );
                
                // Store scheduling preference in cart state
                NHCart.setSchedulingPreference({
                    is_scheduled: true,
                    scheduled_for: null, // ASAP
                    next_open_time: res.next_open_time
                });
            } else {
                $('#nh-scheduling-notice').hide();
                NHCart.setSchedulingPreference(null);
            }
        }
    });
}

// Check status on cart load and every 30 seconds
setInterval(checkMerchantStatus, 30000);
checkMerchantStatus();

// When checkout button clicked, include scheduling preference
$('#nh-checkout-stripe-btn').on('click', function() {
    const scheduling = NHCart.getSchedulingPreference();
    // Add to Stripe checkout data
});
```

---

#### 1.7 Merchant Dashboard Updates

**File: `merchant_dashboard.php` or relevant views**

**New Section: Scheduled Orders Queue**

```php
// When merchant comes online (or loads dashboard)
// Fetch scheduled orders ready to confirm

$readyScheduled = Order::getReadyToConfirm($merchantId);

if (!empty($readyScheduled)) {
    // Display banner: "X orders scheduled when you were offline are now ready to confirm"
    // Show each with time it was scheduled for
    // Action buttons: Confirm All / Confirm Individual
}
```

**JavaScript Auto-Promote (Optional):**
```javascript
// Auto-promote scheduled orders when merchant comes online
function promoteScheduledOrders() {
    mb.ajax({
        url: '/?api=neighborhub&action=promote_scheduled_orders',
        data: { merchant_id: MERCHANT_ID },
        success: (res) => {
            if (res.promoted_count > 0) {
                session_notify(`${res.promoted_count} scheduled orders are now ready to confirm`);
                reloadOrderQueue();
            }
        }
    });
}

// Call on page load and when socket detects merchant came online
promoteScheduledOrders();
```

---

### Phase 2: No Active Menus/Categories (Future)

**Deferred Decision:**
- Same architecture can support "no active menus" scheduling
- Would require additional fields: `scheduled_category_id` or similar
- Lower priority (less common scenario)
- Can be implemented after Phase 1 is validated

**Rough Approach:**
```php
// When merchant has no active menus but becomes operational later
Order::getReadyForCategory($merchantId, $categoryId);

// Order state might be: 'SCHEDULED_CATEGORY_WAIT' vs 'SCHEDULED_PENDING'
```

---

## Important Architecture Note ⚠️

**Neighborhub uses PHP-based schema installation, NOT traditional migrations**

The Neighborhub app defines its entire database schema in the `neighborhub_install_db()` PHP function (lines 1266-1600 in `/html/apps/neighborhub/neighborhub.app.php`) rather than separate migration files. This function is called by the `_install_db()` process.

**Key Implications:**
- Schema changes are made directly in the PHP function (see section 1.1 for exact edits)
- Schema can be reapplied at any time by calling `_install_db()` via admin panel
- For production databases, use `ALTER TABLE` on existing tables
- See companion document `SCHEMA_UPDATE_ORDER_SCHEDULING.md` for detailed, step-by-step schema change instructions

---

## Implementation Effort & Complexity

### Effort Breakdown

| Component | Effort | Complexity | Notes |
|-----------|--------|-----------|-------|
| Database Migration | 2 hrs | Low | Add 2 columns + 1 index |
| Order Model Updates | 4 hrs | Medium | 4 new methods, state handling |
| Merchant Model Enhancement | 2 hrs | Low | Wrapper around existing status check |
| Checkout API Updates | 3 hrs | Medium | Soft error handling for scheduling preference |
| Order Creation Action | 2 hrs | Low | Conditional state assignment |
| Shopping Cart UI | 3 hrs | Medium | Conditional notice + radio buttons |
| Merchant Dashboard Updates | 3 hrs | Medium | New section + promote logic |
| Testing (Unit + Integration) | 6 hrs | High | Multiple edge cases |
| **Total Phase 1** | **25-30 hrs** | **Medium** | 3-4 days with testing |

### Technical Debt & Risk

**Risks:**
1. **Race Condition:** Merchant comes online → Multiple scheduled orders promoted simultaneously → DB deadlock?
   - **Mitigation:** Use transaction with row locking (`SELECT ... FOR UPDATE`)

2. **Payment Hold Duration:** How long does Stripe hold payment for scheduled orders?
   - **Mitigation:** Implement nightly refund sweep if merchant never confirms

3. **Customer Notification:** How do we notify customer when order is auto-promoted?
   - **Mitigation:** Email + SMS via existing notification system

4. **Merchant Cancellation:** What if merchant rejects a scheduled order after payment taken?
   - **Mitigation:** Implement refund workflow; store refund_status in meta

**Complexity Spikes:**
- Stripe payment timing (immediate vs. deferred)
- Refund automation
- WebSocket notification updates (if real-time)

---

## Recommendations

### MVP Scope (Recommended First Phase)

✅ **Include:**
- Offline merchant scheduling (ASAP when open)
- Simple "Schedule?" prompt if merchant offline at checkout
- Scheduled orders appear in merchant dashboard with time badge
- Manual refunds if merchant rejects scheduled order

❌ **Exclude:**
- Specific time selection (too complex, low user demand)
- No Active Menus scenario (phase 2)
- Auto-refunds (manual for now)
- WebSocket real-time updates (can poll every 30s)

### Business Logic Decision Points (Need Approval)

**Decision 1:** Payment Timing
- [ ] Charge immediately via Stripe (simple, risk of refund churn)
- [ ] Request payment at fulfillment time (complex, requires new flow)

**Decision 2:** Auto-Promotion
- [ ] Manual: Merchant must confirm scheduled orders (safer)
- [ ] Automatic: Scheduled orders auto-promote when merchant comes online (convenient)

**Decision 3:** Scheduling Window
- [ ] ASAP only (simplest MVP)
- [ ] ASAP + specific time within 7 days (more flexible)
- [ ] Custom window per merchant (complex, merchant config needed)

---

## Implementation Checklist

### Pre-Implementation
- [ ] Approve MVP scope and decisions above
- [ ] Define refund policy for rejected scheduled orders
- [ ] Confirm Stripe payment timing approach
- [ ] Design UX for scheduling prompt (wireframe)

### Database
- [ ] Edit `neighborhub_install_db()` function in `/html/apps/neighborhub/neighborhub.app.php` (line ~1437)
- [ ] Add `scheduled_for` and `scheduled_status` columns to `CREATE TABLE neighborhub_orders`
- [ ] Add `idx_nh_orders_scheduled` index to the index creation section (line ~1595)
- [ ] Test schema by calling `_install_db()` on staging
- [ ] For existing databases, run ALTER TABLE or use admin install
- [ ] Backup production database before schema change

### Models
- [ ] Add `Order::createScheduled()` method
- [ ] Add `Order::getReadyToConfirm()` method
- [ ] Add `Order::promoteFromScheduled()` method
- [ ] Add `Order::cancelScheduled()` method
- [ ] Add `Merchant::canScheduleOrders()` method
- [ ] Update `Order::create()` to handle scheduled state

### API & Checkout
- [ ] Update `create_checkout_session` handler in `neighborhub.api.php`
- [ ] Add soft error response for offline merchant requiring scheduling choice
- [ ] Add `get_merchant_status` API endpoint (if not exists)
- [ ] Add `promote_scheduled_orders` API endpoint
- [ ] Update `create.order.action.php` to handle scheduled orders

### Frontend
- [ ] Add scheduling notice component to shopping cart
- [ ] Add merchant status check JavaScript
- [ ] Update checkout button to include scheduling preference
- [ ] Add "Scheduled Orders" section to merchant dashboard
- [ ] Style scheduled order badges/indicators

### Testing
- [ ] Unit tests for new Order methods
- [ ] Unit tests for Merchant::canScheduleOrders()
- [ ] Integration test: Offline merchant → Schedule order → Come online → Auto-promote
- [ ] Integration test: Scheduled order → Merchant rejects → Refund triggered
- [ ] E2E: Customer perspective: Browse → Offline warning → Schedule → Confirmation

### Documentation
- [ ] Update API documentation for new endpoints
- [ ] Document scheduled order state machine
- [ ] Document refund policy
- [ ] Add troubleshooting guide for scheduled orders

---

## Deployment Considerations

### Pre-Deployment
- [ ] Run migration on staging
- [ ] Test with real Stripe account (test mode)
- [ ] Load test: 100+ scheduled orders promoted simultaneously
- [ ] Verify refund automation works

### Rollout Strategy
- **Phase 1:** Deploy to staging, QA full workflow
- **Phase 2:** Soft-launch to select merchants (feature flag)
- **Phase 3:** Gradual rollout (10% → 50% → 100% over 1 week)
- **Phase 4:** Monitor refund rates, customer satisfaction, error logs

### Fallback
- [ ] Feature flag to disable scheduling if issues arise
- [ ] Manual refund process if automation fails
- [ ] Revert migration if critical bug found

---

## Success Metrics

**KPIs to Track:**

| Metric | Target | Notes |
|--------|--------|-------|
| Scheduled orders as % of total | 5-10% | Adoption rate |
| Merchant confirm rate on scheduled | > 80% | If too low, merchant unhappy |
| Refund rate on cancelled scheduled | < 2% | Churn indicator |
| Customer satisfaction (survey) | > 4.0/5 | Feature usability |
| Performance: Promote batch latency | < 500ms | 50+ orders |
| Error rate on scheduled orders | < 0.5% | Stability |

---

## Questions Remaining

1. **Should we notify merchants when customers schedule orders?**
   - Option A: Push notification immediately
   - Option B: Show in dashboard only, no proactive notify
   - Option C: Notify only when order is promoted (auto or manual)

2. **How should we handle merchant cancellation of scheduled order?**
   - Full refund to customer?
   - Deduct merchant platform fee?
   - Store reason in meta?

3. **Should customers be able to modify/reschedule their scheduled order?**
   - Add items/remove items?
   - Change scheduled time?
   - Recommend doing this in Phase 2

4. **Do we need category-aware scheduling?**
   - "Schedule when their Deli menu opens"
   - Recommend Phase 2 or manual workaround

5. **Stripe payment: Immediate or at fulfillment?**
   - Immediate = simpler, higher refund overhead
   - Delayed = complex, but better customer UX
   - **Recommend:** Immediate for MVP, revisit based on refund metrics

---

## Related Files & References

**Current Implementation Files:**
- `/html/apps/neighborhub/includes/models/order.model.php` - Order CRUD
- `/html/apps/neighborhub/includes/models/merchant.model.php` - Merchant status
- `/html/apps/neighborhub/neighborhub.api.php` - Checkout API
- `/html/apps/neighborhub/actions/order/create.order.action.php` - Order creation
- `/html/apps/neighborhub/views/components/sidenav/shopping_cart.php` - Cart UI
- `/html/apps/neighborhub/views/pages/merchant/merchant_dashboard.php` - Merchant UI
- `/html/apps/neighborhub/views/pages/customer/merchant_9/merchant_products.php` - Merchant storefront
- **SCHEMA SOURCE:** `/html/apps/neighborhub/neighborhub.app.php` - Lines 1266-1555 contain `neighborhub_install_db()` function

**New Files to Create:**
- **NO Migration Files Needed** - Neighborhub uses `neighborhub_install_db()` PHP function instead of migration files
- `/html/apps/neighborhub/actions/order/promote_scheduled.order.action.php` - Promotion logic
- `/html/apps/neighborhub/actions/order/schedule_order.order.action.php` - Scheduling validation

**Schema Update Required:**
- Update `neighborhub_orders` table definition in `neighborhub_install_db()` function (line ~1437)
- Add columns: `scheduled_for DATETIME NULL` and `scheduled_status VARCHAR(20) DEFAULT 'active'`
- Add index: `CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_for, scheduled_status)`

---

## Conclusion

**Feasibility: MEDIUM-HIGH**
- Core architecture supports this feature with moderate effort (~25-30 hours)
- Requires thoughtful decisions on payment timing and auto-promotion
- Biggest unknowns: Stripe refund automation, merchant preferences

**Recommendation: Proceed with Phase 1 MVP**
- Simple ASAP scheduling (no time picker)
- Immediate payment collection
- Manual merchant confirm on promotion
- Phased rollout to identify issues early

**Next Steps:**
1. Answer decision points above (5 approval items)
2. Create detailed wireframes for UI
3. Begin development with database migration
4. Coordinate with Stripe support on payment timing approach

# Decision Review & Implementation Guidance

**Date:** 2026-11-24  
**Status:** Decisions Approved ✅ Ready for Implementation

---

## 📋 Decision Review

### Decision 1: Payment Timing ⭐ **EXCELLENT CHOICE**

**Your Answer:** Charges handled same as normal checkout (Stripe session created immediately, but charges don't happen until merchant comes online)

**Analysis:**
- ✅ **Best UX:** Customer sees they're paying, payment is reserved
- ✅ **Business Safe:** Revenue is committed before merchant is online
- ✅ **Customer Safe:** No surprise charges, they know payment is pending confirmation
- ⚠️ **Requires:** Stripe `setup_future_usage` or `payment_method.on_behalf_of` setup
- ⚠️ **Complexity:** Medium (requires Stripe API changes for deferred capture)

**Implementation Notes:**
```php
// When creating scheduled order, use Stripe setup_future_usage
$session = \Stripe\Checkout\Session::create([
    'payment_intent_data' => [
        'setup_future_usage' => 'off_session',  // Can charge later
        'capture_method' => 'manual',            // Authorize now, capture when merchant online
    ],
    // ... rest of session config
]);
```

**When merchant comes online:**
```php
// Capture the authorized payment
\Stripe\PaymentIntent::retrieve($paymentIntentId)->capture();
```

---

### Decision 2: Auto-Promotion ⭐ **PERFECT FOR MVP**

**Your Answer:** No - Orders appear in queue when merchant comes online, requiring manual acceptance

**Analysis:**
- ✅ **Merchant Control:** They review & confirm, not automatic
- ✅ **Safety:** Prevents auto-promoting if something is wrong (categories disabled, etc.)
- ✅ **Simplicity:** No complex automation needed
- ✅ **Customer Communication:** Merchant sees them in queue, can notify customer of ETA

**Flow:**
```
1. Merchant goes online
2. API detects scheduled orders ready
3. Orders appear in dashboard as "Pending Acceptance"
4. Merchant confirms each one
5. Order moves to normal PENDING_CONFIRMATION → READY → etc
```

**Risk Mitigation:**
- Add batch "Confirm All Scheduled" button for merchant convenience
- Maybe 30-60 second auto-timeout after merchant comes online (can disable)

---

### Decision 3: Scheduling Window ⭐ **GREAT FLEXIBILITY**

**Your Answer:** Both - ASAP and specific times up to 7 days

**Analysis:**
- ✅ **Customer Options:** "ASAP" simple button + time picker for specific times
- ✅ **Business Value:** Customers can plan ahead, increase order volume
- ⚠️ **Complexity:** Moderate - requires date/time picker in UI
- ⚠️ **Validation:** Must validate time is within merchant hours (don't schedule for their closed day)

**UI Approach:**
```
[ ] Schedule ASAP when we open (default, radio button)
[ ] Schedule for a specific time:
    [Date Picker] [Time Picker]
    
Validation on submission:
- Must be within next 7 days
- Must be during their operating hours
- Must be at least 30 mins from now (processing time)
```

---

### Decision 4: No Active Menus ⭐ **WISE TO INCLUDE IN PHASE 1**

**Your Answer:** Yes - Handle in Phase 1

**Analysis:**
- ✅ **Completeness:** Handles both "merchant offline" AND "no active menu" scenarios
- ✅ **UX:** One unified scheduling experience
- ⚠️ **Complexity:** +2-3 hours of implementation
- ✅ **Business Value:** Prevents lost sales when merchant temporarily adjusts menu

**How It Works:**
```
Scenario: Merchant disables all categories for restocking
Customer tries to order → "No active menu, schedule when categories are available?"
Scheduled order state: "SCHEDULED_MENU_PENDING" (new state)

When merchant re-enables categories:
1. Order still needs to wait for merchant status to be online
2. Order appears in dashboard as "Pending Acceptance - Waiting for menu categories"
3. UI shows which categories are needed for items in the order
```

**Implementation:**
- Add `scheduled_state` field: `'AWAITING_MENU'`, `'AWAITING_MERCHANT'`, `'READY'`
- Or keep simple: state = `'SCHEDULED_PENDING'` with `meta` flag for reason
- When promoting: Check BOTH merchant is online AND menu categories are active

---

### Decision 5: Dashboard Indicators ⭐ **GREAT UX DETAIL**

**Your Answer:** Show as pending acceptance + flag items not in active categories

**Analysis:**
- ✅ **Merchant Clarity:** See exactly what's missing
- ✅ **UX Polish:** Professional, informative queue display
- ✅ **Business Value:** Helps merchant quickly understand action needed
- ⚠️ **Complexity:** Low - just UI conditional rendering

**Dashboard Card Example:**
```
┌─ SCHEDULED ORDER #NH-123456 ─────────────────┐
│ Customer: John Doe                            │
│ Scheduled: Fri Dec 1 @ 2:00 PM               │
│ Status: ⏳ PENDING YOUR ACCEPTANCE             │
│                                               │
│ Items:                                        │
│ ✓ Pepperoni Pizza (12") - Deli is active     │
│ ⚠ Spinach Salad - WARNING: Salads disabled    │
│ ⚠ Garlic Bread - WARNING: Sides disabled      │
│                                               │
│ [ACCEPT ORDER] [REJECT]                      │
└───────────────────────────────────────────────┘

Legend:
✓ = Item in active category
⚠ = Item in disabled category (needs attention)
```

---

## 🗄️ Schema Changes Required

I checked `sql/schema.sql` and the scheduled columns are **NOT yet added**. Here's what needs to be added:

### Edit 1: Add columns to `neighborhub_orders` table

**Location:** Line 323-359 in `sql/schema.sql`

**Add these columns (before the FOREIGN KEY lines):**

```sql
CREATE TABLE neighborhub_orders (
    -- ... existing columns ...
    meta JSON NOT NULL,
    scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP when merchant opens',
    scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')) COMMENT 'active=awaiting confirmation, confirmed=accepted by merchant, cancelled=customer cancelled',
    scheduled_reason VARCHAR(50) DEFAULT 'merchant_offline' CHECK(scheduled_reason IN ('merchant_offline', 'no_active_menu', 'customer_preference')) COMMENT 'Why order was scheduled',
    FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
    -- ... rest of foreign keys ...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Edit 2: Add index for scheduled orders queries

**Location:** After line 486 in `sql/schema.sql`

**Add this line:**

```sql
CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_status, scheduled_for);
```

---

## 🔧 Implementation Roadmap

Based on your decisions, here's the optimal implementation path:

### Phase 1A: Database (Day 1 - 2 hours)
- [ ] Add `scheduled_for`, `scheduled_status`, `scheduled_reason` columns to `neighborhub_orders`
- [ ] Add index for scheduled queries
- [ ] Update `neighborhub.app.php` function `neighborhub_install_db()` to match
- [ ] Run schema migration on staging/dev

### Phase 1B: Order Model (Day 1-2 - 4 hours)
- [ ] `Order::createScheduled()` - Create with state='SCHEDULED_PENDING'
- [ ] `Order::getReadyToConfirm()` - Query both offline AND no-menu scenarios
- [ ] `Order::promoteFromScheduled()` - Move to PENDING_CONFIRMATION
- [ ] `Order::cancelScheduled()` - Handle customer cancellation + refund

### Phase 1C: Stripe Integration (Day 2-3 - 5 hours)
- [ ] Update checkout session creation to use `capture_method: 'manual'`
- [ ] Add endpoint to capture payment when merchant comes online
- [ ] Add endpoint to refund if scheduled order rejected
- [ ] Handle edge case: Payment expires? (Stripe typically holds 7-30 days)

### Phase 1D: Checkout Flow (Day 3 - 4 hours)
- [ ] Update `create_checkout_session` API handler
- [ ] Add soft-error prompting scheduling preference if offline
- [ ] Add date/time picker modal for specific scheduling
- [ ] Validate scheduling constraints (7 days, merchant hours, 30min min buffer)
- [ ] Store in session: `is_scheduled`, `scheduled_for`, `scheduled_reason`

### Phase 1E: Order Creation (Day 3 - 2 hours)
- [ ] Update `create.order.action.php`
- [ ] Conditionally set state='SCHEDULED_PENDING' vs 'PENDING_CONFIRMATION'
- [ ] Store `scheduled_for` and `scheduled_reason` in DB

### Phase 1F: Merchant Dashboard (Day 4 - 6 hours)
- [ ] New section: "Scheduled Orders Pending Acceptance"
- [ ] Show list of orders with time + flags for inactive categories
- [ ] Buttons: Accept, Reject, Reject All
- [ ] When accepted: Trigger Stripe capture + move to PENDING_CONFIRMATION
- [ ] When rejected: Trigger Stripe refund + notify customer
- [ ] Auto-detect when merchant comes online (via status check)

### Phase 1G: Shopping Cart UI (Day 4 - 3 hours)
- [ ] Show "Merchant is offline" notice
- [ ] Show "ASAP when they open" with next_open_time
- [ ] Show "Pick a specific time" with date/time picker
- [ ] Real-time merchant status check (refresh every 30 seconds)
- [ ] Store scheduling preference in cart

### Phase 1H: Testing & QA (Day 5 - 6 hours)
- [ ] Unit tests: Order model methods
- [ ] Integration tests: Full workflow (offline → schedule → online → accept → capture)
- [ ] Stripe test mode: Deferred capture flow
- [ ] E2E: Customer perspective
- [ ] E2E: Merchant perspective
- [ ] Edge cases: Refund, rejection, payment failure, merchant goes offline again

---

## ⚠️ Implementation Notes

### Stripe Deferred Capture
Your decision to charge immediately (but capture on merchant online) requires setup:

```php
// At checkout, use setup_future_usage
\Stripe\Checkout\Session::create([
    // ... other config ...
    'payment_intent_data' => [
        'setup_future_usage' => 'off_session',
        'capture_method' => 'manual',  // KEY: Authorize now, capture later
        'confirm' => false,
    ],
]);

// When scheduled order is accepted by merchant:
$paymentIntent = \Stripe\PaymentIntent::retrieve($stripePaymentIntentId);
$paymentIntent->capture();

// When merchant rejects scheduled order:
$paymentIntent->cancel();  // This refunds to customer
```

### Payment Expiration
Stripe authorization (without capture) expires after 7-30 days. For 7-day scheduling:
- ✅ Safe: Order scheduled within 7 days will capture before expiration
- ⚠️ Risk: If customer schedules for day 7, capture must happen before expiration
- **Solution:** Add 1-2 day buffer to max scheduling window, or add daily capture-or-refund job

### No Active Menu Handling
Add validation when promoting scheduled order:

```php
public static function canPromoteScheduledOrder($orderId): array {
    $order = self::getById($orderId);
    $merchant = Merchant::getMerchantById($order['merchant_id']);
    
    // Check 1: Merchant online?
    $operStatus = Merchant::getOperationalStatus($merchant);
    if ($operStatus['status'] !== 'open') {
        return ['can_promote' => false, 'reason' => 'merchant_offline'];
    }
    
    // Check 2: All items have active categories?
    $items = self::getItems($orderId);
    foreach ($items as $item) {
        $product = Product::getById($item['product_id']);
        $hasActiveCategory = Menu::productHasActiveMenuAssignment(
            $item['product_id'], 
            $order['merchant_id']
        );
        if (!$hasActiveCategory) {
            return ['can_promote' => false, 'reason' => 'no_active_menu', 'missing_product_id' => $item['product_id']];
        }
    }
    
    return ['can_promote' => true];
}
```

---

## 📝 Updated Implementation Checklist

### Database
- [ ] Add `scheduled_for`, `scheduled_status`, `scheduled_reason` to `neighborhub_orders` in `sql/schema.sql`
- [ ] Add index `idx_nh_orders_scheduled` to `sql/schema.sql`
- [ ] Also update `neighborhub.app.php` function `neighborhub_install_db()` (lines 1437-1486)
- [ ] Test on staging: Run schema migration
- [ ] Verify columns with: `DESC neighborhub_orders;`

### Models
- [ ] `Order::createScheduled()` with state='SCHEDULED_PENDING'
- [ ] `Order::getReadyToConfirm()` checking merchant status AND menu status
- [ ] `Order::promoteFromScheduled()` with Stripe capture logic
- [ ] `Order::cancelScheduled()` with Stripe refund logic
- [ ] `Order::canPromoteScheduledOrder()` validation
- [ ] `Merchant::canScheduleOrders()` with reason

### API Endpoints (neighborhub.api.php)
- [ ] `create_checkout_session` - Add scheduling soft-error + Stripe setup_future_usage
- [ ] `get_merchant_status` (may exist) - Return operational status + next_open_time
- [ ] `schedule_order` - Validate & store scheduling preference
- [ ] `promote_scheduled_orders` - Trigger when merchant online (Stripe capture + move to queue)
- [ ] `accept_scheduled_order` - Accept individual order (refine as needed)
- [ ] `reject_scheduled_order` - Reject + refund

### Frontend
- [ ] `shopping_cart.php` - Add offline notice + scheduling UI
- [ ] Add date/time picker modal (or use Materialize datepicker)
- [ ] `merchant_dashboard.php` - Add "Scheduled Orders" section with accept/reject
- [ ] Dashboard card shows category status (✓ vs ⚠) for each item
- [ ] Real-time status check every 30 seconds

### Testing
- [ ] Unit: Order model methods
- [ ] Integration: Offline → Schedule → Online → Accept → Capture flow
- [ ] Integration: Offline → Schedule → Reject → Refund flow
- [ ] Integration: No active menu scenarios
- [ ] E2E: Customer scheduling perspective
- [ ] E2E: Merchant dashboard perspective
- [ ] Stripe test mode: Full deferred capture flow
- [ ] Edge case: Payment expires before merchant accepts

---

## 🚀 Risk Mitigation

| Risk | Impact | Mitigation |
|------|--------|-----------|
| Stripe payment authorization expires | High | Add calendar job to refresh or refund before expiration |
| Merchant accepts after payment expires | High | Validate payment is still valid before promoting; re-auth if needed |
| Double refunds | Medium | Use idempotency keys on Stripe refund calls |
| Order stuck in SCHEDULED state | Medium | Add admin tool to manually promote/cancel; log all state transitions |
| Customer confused by "pending acceptance" | Low | Show clear messaging: "Order placed! Waiting for merchant to review" |
| Performance: 1000+ scheduled orders | Low | Index is good; batch promotion in background job if needed |

---

## 💡 Nice-to-Have Enhancements (Future)

After MVP validates:
1. Auto-accept scheduled orders (optional config per merchant)
2. Email notification when merchant comes online
3. SMS reminder to customer when order accepted
4. Analytics: % of orders scheduled, conversion rate
5. Scheduled order limits per merchant (max queue size)
6. Customer can modify/reschedule before acceptance
7. Recurring order scheduling ("Every Friday at 2 PM")

---

## ✅ Your Decisions Summary

| Decision | Your Answer | Recommendation | Effort |
|----------|------------|-----------------|--------|
| Payment Timing | Deferred capture | ✅ Excellent - good UX | +3-4 hrs Stripe |
| Auto-Promotion | Manual merchant accept | ✅ Perfect MVP | Included |
| Scheduling Window | ASAP + specific times | ✅ Great flexibility | +2-3 hrs UI |
| Refund on Rejection | Yes | ✅ Required for trust | Included |
| No Active Menus | Phase 1 | ✅ Wise choice | +2 hrs validation |
| Dashboard Indicators | Flags for inactive categories | ✅ Great UX | +1 hr UI |
| **Total Revised Estimate** | **All** | **30-35 hours** | **4-5 days** |

---

## 🎯 Next Steps

1. **TODAY:** Add schema columns to `sql/schema.sql` and `neighborhub.app.php`
2. **TODAY:** Create feature branch: `feature/order-scheduling-phase1`
3. **DAY 1-2:** Implement Order model methods + database validation
4. **DAY 2-3:** Implement Stripe deferred capture + checkout flow
5. **DAY 3-4:** Implement dashboard UI + merchant acceptance flow
6. **DAY 4-5:** Comprehensive testing + refinement

---

Great decisions overall! The deferred Stripe capture is particularly smart—it gives you revenue certainty while maintaining good UX. Ready to proceed? 🚀

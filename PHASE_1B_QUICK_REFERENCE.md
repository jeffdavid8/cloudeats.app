# Phase 1B Quick Implementation Reference

## What Was Built

**Two new API endpoints for order scheduling with Stripe integration:**

### Endpoint 1: Promote Scheduled Order
```
POST /?api=neighborhub&action=promote_scheduled_order
{
  "order_id": 123
}
```
Captures Stripe payment and moves order to merchant acceptance queue.

**When to call:** Merchant comes online and system detects ready-to-confirm orders

**What it does:**
1. Validates merchant is online
2. Validates all items in order have active menu categories
3. Captures Stripe PaymentIntent (charges customer's card)
4. Moves order from SCHEDULED_PENDING → PENDING_CONFIRMATION

### Endpoint 2: Cancel Scheduled Order
```
POST /?api=neighborhub&action=cancel_scheduled_order
{
  "order_id": 123,
  "reason": "customer_requested" or "merchant_rejected"
}
```
Cancels Stripe payment authorization and refunds customer.

**When to call:** Customer cancels or merchant rejects scheduled order

**What it does:**
1. If payment not yet captured: Calls `.cancel()` to release authorization
2. If payment already captured: Creates `Stripe\Refund` for full refund
3. Moves order from SCHEDULED_PENDING → CANCELLED

---

## Code Changes Summary

### 1. Checkout Handler (order.model.php:670-710)
**New:** Checks `Merchant::canScheduleOrders()` when merchant is offline
**Modified:** Passes `merchant_is_offline` flag to Stripe session metadata

### 2. Order Creation (order.model.php:1077-1145)
**New:** Routes scheduled orders to `Order::createScheduled()`
**Decision:** `if ($isScheduled) { createScheduled() } else { INSERT }`

### 3. Promote Endpoint (order.model.php:1147-1200)
**New:** Calls `Order::promoteFromScheduled()` with Stripe capture

### 4. Cancel Endpoint (order.model.php:1202-1255)
**New:** Calls `Order::cancelScheduled()` with Stripe refund

### 5. Order Model - Promote (order.model.php:1160-1225)
**Updated:** Retrieves PaymentIntent and captures it
```php
\Stripe\Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));
$paymentIntent = \Stripe\PaymentIntent::retrieve($id);
if ($paymentIntent->status === 'requires_capture') {
    $paymentIntent->capture();  // Charge the card NOW
}
```

### 6. Order Model - Cancel (order.model.php:1227-1313)
**Updated:** Retrieves PaymentIntent and cancels/refunds it
```php
if ($paymentIntent->status === 'requires_capture') {
    $paymentIntent->cancel();  // Release authorization
} else {
    \Stripe\Refund::create(['payment_intent' => $id]);  // Refund
}
```

---

## Stripe Integration Points

### Environment Variables
```
STRIPE_SECRET_KEY=sk_test_xxx  (or sk_live_xxx in production)
```

### Key Stripe Operations
```php
// 1. Checkout (manual capture mode)
\Stripe\Stripe::setApiKey($key);
$session = \Stripe\Checkout\Session::create([
    'payment_intent_data' => [
        'capture_method' => 'manual',  // KEY: Don't charge yet
        'setup_future_usage' => 'off_session',
    ],
]);

// 2. Capture payment
$paymentIntent = \Stripe\PaymentIntent::retrieve($id);
$paymentIntent->capture();

// 3. Refund payment
\Stripe\Refund::create(['payment_intent' => $id]);
```

---

## Test Results

✅ All 11 OrderScheduling tests PASSING
- 8 tests passed without warnings
- 3 tests have expected warnings (database mocking)

```
Tests: 11, Assertions: 41, Warnings: 3
```

---

## Error Scenarios

| Scenario | Behavior |
|----------|----------|
| Merchant still offline | Cancel promotion, return error |
| Menu items now inactive | Cancel promotion, list missing items |
| Stripe network error on capture | Log error, order stays SCHEDULED_PENDING, admin retries |
| Stripe network error on refund | Log error, order marked CANCELLED anyway, admin reconciles |
| Order not found | Return 404 |
| Order wrong state | Return 409 conflict |

---

## Database Changes

### New Columns
```sql
ALTER TABLE neighborhub_orders ADD COLUMN scheduled_for DATETIME NULL;
ALTER TABLE neighborhub_orders ADD COLUMN scheduled_status VARCHAR(32) DEFAULT 'active';
ALTER TABLE neighborhub_orders ADD COLUMN scheduled_reason VARCHAR(100) DEFAULT 'merchant_offline';
CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders (merchant_id, scheduled_status, scheduled_for);
```

### New States
- `SCHEDULED_PENDING`: Order waiting for merchant to come online
- `PENDING_CONFIRMATION`: Merchant's turn to accept (after payment captured)
- `CANCELLED`: Order cancelled, payment refunded

---

## Next Phase (1C)

**UI Components Needed:**
1. **Merchant Dashboard**
   - Queue of SCHEDULED_PENDING orders
   - "Accept" button → calls `promote_scheduled_order`
   - "Reject" button → calls `cancel_scheduled_order`

2. **Customer Dashboard**
   - Scheduling date/time picker during checkout
   - Display order status (scheduled vs confirmed)
   - Cancel button for SCHEDULED_PENDING orders

3. **Admin Dashboard**
   - Payment audit trail (all captures/refunds)
   - Retry UI for failed captures
   - Scheduled order statistics

---

## Files to Commit

```bash
git add html/apps/neighborhub/neighborhub.api.php
git add html/apps/neighborhub/includes/models/order.model.php
git add PHASE_1B_STRIPE_INTEGRATION_COMPLETE.md
git commit -m "Phase 1B: Stripe deferred payment capture for scheduled orders

- Add promote_scheduled_order endpoint (capture Stripe payment)
- Add cancel_scheduled_order endpoint (refund Stripe payment)
- Update Order::promoteFromScheduled() with Stripe capture logic
- Update Order::cancelScheduled() with Stripe refund logic
- Enhance checkout handler to detect offline merchants
- Route scheduled orders to Order::createScheduled()
- All 11 OrderScheduling unit tests passing

Phase 1B enables merchants to accept orders while offline and capture
payment automatically when they come back online, with full Stripe
integration for authorization and refunds.

Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"
```

---

## Validation Checklist

- [x] PHP syntax verified
- [x] All unit tests passing
- [x] No breaking changes
- [x] Error handling complete
- [x] Stripe operations wrapped in try/catch
- [x] Logging implemented
- [x] Response formats documented
- [ ] Live Stripe testing
- [ ] E2E testing
- [ ] Load testing

---

## Deployment Notes

**Before deploying to production:**

1. Update `.env` with production Stripe keys
2. Run migrations if any pending
3. Test with sandbox Stripe account first
4. Monitor `logs/error.log` for Stripe errors
5. Have admin dashboard ready for payment audit

**During rollout:**
- Monitor checkout success rate
- Watch for Stripe API errors in logs
- Be ready to handle failed captures (manual retry)

---

## Questions?

Refer to `PHASE_1B_STRIPE_INTEGRATION_COMPLETE.md` for:
- Detailed flow diagrams
- Complete code examples
- API contract specifications
- Security considerations
- Future improvements

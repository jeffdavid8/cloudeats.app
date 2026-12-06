# Phase 1B Quick Start: Stripe Integration

**Status:** Ready to Implement  
**Foundation:** Phase 1A ✅ Complete (11/11 tests passing)  
**Estimated Duration:** 4-5 hours  

---

## 🎯 Phase 1B Objectives

Implement Stripe deferred payment capture and refund for scheduled orders.

| Task | File | Method | Status |
|------|------|--------|--------|
| Deferred Capture Setup | `neighborhub.api.php` | `handle_create_checkout_session()` | To Do |
| Promotion Endpoint | `neighborhub.api.php` | `handle_promote_scheduled_order()` | To Do |
| Cancellation Endpoint | `neighborhub.api.php` | `handle_cancel_scheduled_order()` | To Do |
| Payment Capture | `neighborhub.api.php` | Stripe API call | To Do |
| Refund Handling | `neighborhub.api.php` | Stripe API call | To Do |

---

## 📝 Implementation Checklist

### 1. Deferred Capture in Checkout

**Location:** `neighborhub.api.php` → `handle_create_checkout_session()`

**What to change:**
```php
// Current code creates normal checkout session:
$session = \Stripe\Checkout\Session::create([...]);

// New code should check if merchant is offline and add:
if ($merchantIsOffline) {
    'payment_intent_data' => [
        'capture_method' => 'manual',      // KEY: Don't capture yet
        'setup_future_usage' => 'off_session'
    ]
}
```

**When to do it:** Modify the `payment_intent_data` array creation

**How to detect offline:** Call `Merchant::canScheduleOrders($merchant)` - if `allowed === false`, merchant is offline

**Store the preference:** Add hidden form field or store in session:
```php
$_SESSION['scheduled_order_preference'] = 'asap';  // or null/specific datetime
```

---

### 2. Create Promotion Endpoint

**Location:** Create new handler in `neighborhub.api.php`

**Method signature:**
```php
private function handle_promote_scheduled_order() {
    // GET order_id from $_POST['order_id']
    
    // 1. Call Order::promoteFromScheduled($orderId)
    $result = Order::promoteFromScheduled($orderId);
    
    if (!$result['success']) {
        return $this->apiResponse(false, 'Failed to promote: ' . $result['message']);
    }
    
    // 2. If order has Stripe payment intent, capture it
    if (!empty($result['stripe_payment_intent_id'])) {
        try {
            $intent = \Stripe\PaymentIntent::retrieve($result['stripe_payment_intent_id']);
            $intent->capture();
            
            // Log success
            error_log("Captured payment for order {$orderId}");
        } catch (Exception $e) {
            // If capture fails, rollback the promotion
            Order::updateOrder($orderId, ['state' => 'SCHEDULED_PENDING']);
            error_log("Payment capture failed: " . $e->getMessage());
            return $this->apiResponse(false, 'Payment capture failed');
        }
    }
    
    return $this->apiResponse(true, 'Order accepted and payment captured');
}
```

**Route:** Add to the main switch statement:
```php
case 'promote_scheduled_order':
    return $this->handle_promote_scheduled_order();
```

---

### 3. Create Cancellation Endpoint

**Location:** Create new handler in `neighborhub.api.php`

**Method signature:**
```php
private function handle_cancel_scheduled_order() {
    // GET order_id from $_POST['order_id']
    // GET reason from $_POST['reason'] (optional)
    
    // 1. Call Order::cancelScheduled($orderId, $reason)
    $result = Order::cancelScheduled($orderId, $reason ?? 'merchant_rejected');
    
    if (!$result['success']) {
        return $this->apiResponse(false, 'Failed to cancel: ' . $result['message']);
    }
    
    // 2. If order has Stripe payment intent, refund it
    if (!empty($result['stripe_payment_intent_id'])) {
        try {
            $intent = \Stripe\PaymentIntent::retrieve($result['stripe_payment_intent_id']);
            $intent->cancel();  // Auto-refunds the customer
            
            // Log success
            error_log("Refunded payment for order {$orderId}: {$reason}");
        } catch (Exception $e) {
            error_log("Payment refund failed: " . $e->getMessage());
            // Don't rollback - order is already cancelled, but log the error
            return $this->apiResponse(false, 'Order cancelled but refund failed');
        }
    }
    
    return $this->apiResponse(true, 'Order cancelled and payment refunded');
}
```

**Route:** Add to the main switch statement:
```php
case 'cancel_scheduled_order':
    return $this->handle_cancel_scheduled_order();
```

---

## 🔑 Stripe API Calls Reference

### Authorize (at checkout, don't capture yet)
```php
$session = \Stripe\Checkout\Session::create([
    'payment_intent_data' => [
        'capture_method' => 'manual',      // KEY
        'setup_future_usage' => 'off_session'
    ],
    // ... rest of session config
]);
```

### Capture (when merchant accepts)
```php
$intent = \Stripe\PaymentIntent::retrieve('pi_...');
$intent->capture();
```

### Refund (when merchant rejects or customer cancels)
```php
$intent = \Stripe\PaymentIntent::retrieve('pi_...');
$intent->cancel();  // Automatically refunds the customer
```

### Error Handling
```php
try {
    // ... Stripe API call
} catch (\Stripe\Exception\CardException $e) {
    // Card declined
    error_log("Card error: " . $e->getMessage());
} catch (\Stripe\Exception\RateLimitException $e) {
    // Too many requests
    error_log("Rate limit: " . $e->getMessage());
} catch (\Stripe\Exception\InvalidRequestException $e) {
    // Invalid parameters
    error_log("Invalid request: " . $e->getMessage());
} catch (\Stripe\Exception\AuthenticationException $e) {
    // Authentication failed
    error_log("Auth failed: " . $e->getMessage());
} catch (\Stripe\Exception\ApiConnectionException $e) {
    // Network error
    error_log("Network error: " . $e->getMessage());
} catch (\Stripe\Exception\ApiErrorException $e) {
    // Generic Stripe error
    error_log("Stripe error: " . $e->getMessage());
}
```

---

## 🧪 Testing Phase 1B

After implementation, test these scenarios:

1. **Happy Path - Customer Schedules ASAP**
   - [ ] Merchant goes offline
   - [ ] Customer starts checkout
   - [ ] Payment authorized (not captured)
   - [ ] Order created with SCHEDULED_PENDING
   - [ ] Merchant comes online
   - [ ] Merchant sees "Scheduled Orders" queue
   - [ ] Merchant accepts order
   - [ ] Payment is captured
   - [ ] Order moves to PENDING_CONFIRMATION

2. **Happy Path - Customer Schedules Specific Time**
   - [ ] Repeat above but with specific time selection
   - [ ] Verify time is stored and respected

3. **Merchant Rejects**
   - [ ] Merchant sees scheduled order
   - [ ] Merchant clicks "Reject"
   - [ ] Order state changes to CANCELLED
   - [ ] Payment is refunded
   - [ ] Customer receives notification

4. **Customer Cancels Before Merchant Accepts**
   - [ ] Customer cancels scheduled order
   - [ ] Order state changes to CANCELLED
   - [ ] Payment is refunded
   - [ ] Confirmation shown to customer

5. **Payment Failure During Capture**
   - [ ] Promotion attempt triggers capture
   - [ ] Capture fails (simulate in test mode)
   - [ ] Order reverts to SCHEDULED_PENDING
   - [ ] Merchant sees error message
   - [ ] Can retry later

6. **Payment Expiration**
   - [ ] Schedule order for 7 days out
   - [ ] Verify auth doesn't expire (Stripe holds 7-30 days)
   - [ ] Merchant accepts on day 6
   - [ ] Payment successfully captures

---

## 📊 Database Verification Before Starting

```sql
-- Verify columns exist
DESC neighborhub_orders;

-- Look for these columns:
-- scheduled_for | DATETIME
-- scheduled_status | VARCHAR(20)  
-- scheduled_reason | VARCHAR(50)

-- Verify index exists
SHOW INDEX FROM neighborhub_orders WHERE Key_name = 'idx_nh_orders_scheduled';

-- Should show index on (merchant_id, scheduled_status, scheduled_for)
```

---

## 🔗 Key Files to Modify

1. **neighborhub.api.php** (3 new endpoints)
   - modify: `handle_create_checkout_session()` to add `payment_intent_data`
   - create: `handle_promote_scheduled_order()` - 30-40 lines
   - create: `handle_cancel_scheduled_order()` - 30-40 lines
   - add routes in main switch statement

2. **Order model** (already complete)
   - `Order::createScheduled()` - already handles scheduled order creation
   - `Order::promoteFromScheduled()` - already returns stripe_payment_intent_id
   - `Order::cancelScheduled()` - already returns stripe_payment_intent_id

3. **Configuration files** (already updated)
   - Database schema already has the 3 new columns
   - Ready to go!

---

## 🚀 Start with This

**Most important first:**
1. Update `handle_create_checkout_session()` to detect offline merchants
2. Add `payment_intent_data` with `capture_method: manual`
3. Create `handle_promote_scheduled_order()` endpoint
4. Create `handle_cancel_scheduled_order()` endpoint

**Test as you go:**
```bash
vendor/bin/phpunit tests/Unit/OrderSchedulingTestMocked.php
```

---

## ⚠️ Important Notes

**Payment Expiration:**
- Stripe authorizations are valid for 7-30 days
- Our scheduling limit is 7 days max
- Should be safe, but consider adding safeguard

**Transaction Handling:**
- If Stripe capture fails, need to rollback Order::promoteFromScheduled()
- Current code doesn't have automatic rollback - may need to add

**Testing:**
- Use Stripe test mode API keys
- Use test card numbers like `4242 4242 4242 4242`
- Refunds in test mode are instant

---

**Ready to begin Phase 1B? Let's go!** 🚀


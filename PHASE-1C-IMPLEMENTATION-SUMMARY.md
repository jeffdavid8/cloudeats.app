# Phase 1C: Customer Scheduler UI - Implementation Summary

## Overview
Phase 1C (UI Implementation) for order scheduling has been **COMPLETED**. The customer scheduler UI allows customers to schedule orders when the merchant is offline, and merchants can accept/reject these orders when they come back online.

## Implementation Status: ✅ COMPLETE

### Customer-Facing Features (Shopping Cart)
- ✅ Order scheduler component in shopping cart sidebar
- ✅ Radio buttons for "ASAP" vs "Scheduled" options
- ✅ Date/time picker with HTML5 input elements
- ✅ Quick select buttons: +30 min, +1 hour, +2 hours, tomorrow
- ✅ Validation: prevents past dates, enforces 7-day maximum window
- ✅ User-friendly messaging showing selected time
- ✅ Automatic initialization based on merchant operational status

### Merchant-Facing Features (Dashboard)
- ✅ Scheduled orders section in merchant dashboard
- ✅ Orange "WAITING FOR ACCEPTANCE" section header
- ✅ Order cards showing scheduled order details
- ✅ Category status indicators (green/red flags)
- ✅ Accept button (promotes order and captures Stripe payment)
- ✅ Reject button (cancels order and refunds Stripe payment)
- ✅ Order count display

### Backend Integration
- ✅ Order::createScheduled() - Creates order in SCHEDULED_PENDING state
- ✅ Order::promoteFromScheduled() - Transitions to PENDING_CONFIRMATION and captures payment
- ✅ Order::cancelScheduled() - Transitions to CANCELLED and refunds payment
- ✅ Order::canPromoteScheduledOrder() - Validates merchant is online and has active menus
- ✅ Order::getItemsWithCategoryStatus() - Returns category status for items
- ✅ Merchant::canScheduleOrders() - Checks if merchant allows scheduling
- ✅ Merchant::getOperationalStatus() - Returns current merchant status

### API Endpoints
- ✅ `create_checkout_session` - Accepts `scheduling_preference` parameter
- ✅ `get_merchant_operational_status` - Returns merchant status and scheduling capability
- ✅ `promote_scheduled_order` - Accept button action
- ✅ `cancel_scheduled_order` - Reject button action
- ✅ `get_scheduled_orders` - Loads scheduled orders for dashboard

### Database Schema
- ✅ `neighborhub_orders` table extended with scheduling fields:
  - `scheduled_for` - DateTime when order should be ready
  - `scheduled_status` - 'active', 'confirmed', 'cancelled'
  - `scheduled_reason` - 'merchant_offline', 'no_active_menu', 'customer_preference'
  - `cancelled_at` - Timestamp of cancellation

### Order States
- ✅ `SCHEDULED_PENDING` - Order placed while merchant offline, awaiting acceptance
- ✅ `PENDING_CONFIRMATION` - After merchant accepts scheduled order

### Bug Fixes
- ✅ Fixed `get_merchant_operational_status` API endpoint response format
  - Now returns consistent `data` wrapper structure
  - Includes `can_schedule` boolean flag
  - Includes merchant status, reason, label, and message

## File Changes

### Modified Files
1. **html/apps/neighborhub/neighborhub.api.php**
   - Updated `handle_get_merchant_operational_status()` to return proper response format
   - Response now includes `data` object with all necessary fields

### Existing Components (Already Implemented)
1. **html/apps/neighborhub/views/components/scheduler/order_scheduler.php**
   - Order scheduler UI with ASAP/Scheduled options
   - Date/time picker with validation
   - Quick select buttons

2. **html/apps/neighborhub/views/components/sidenav/shopping_cart.php**
   - Scheduler integration in checkout flow
   - Passes `scheduling_preference` to Stripe session
   - Validates scheduling before checkout

3. **html/apps/neighborhub/views/components/cards/scheduled_order_card.php**
   - Displays scheduled orders in merchant dashboard
   - Shows category status for items
   - Accept/Reject action buttons

4. **html/apps/neighborhub/views/pages/merchant/merchant_dashboard.php**
   - Scheduled orders section with orange theme
   - Conditional rendering (only shows if orders exist)

5. **html/apps/neighborhub/includes/models/order.model.php**
   - Order::createScheduled() method
   - Order::promoteFromScheduled() method
   - Order::cancelScheduled() method
   - Order::canPromoteScheduledOrder() method
   - Order::getItemsWithCategoryStatus() method

6. **html/apps/neighborhub/includes/models/merchant.model.php**
   - Merchant::canScheduleOrders() method
   - Merchant::getOperationalStatus() method

## Workflow

### Customer Places Scheduled Order
1. Customer adds items to cart
2. Cart checks if merchant is online
3. If merchant offline, scheduler UI appears
4. Customer selects ASAP or specific date/time
5. Customer clicks "Checkout"
6. Scheduling preference sent to `create_checkout_session` API
7. Stripe session created with `capture_method: 'manual'`
8. Order created with `SCHEDULED_PENDING` state
9. Payment intent stored for later capture

### Merchant Accepts Scheduled Order
1. Merchant comes back online
2. Dashboard loads and shows "WAITING FOR ACCEPTANCE" section
3. Merchant reviews order details and category status
4. Merchant clicks "Accept" button
5. `promote_scheduled_order` API called
6. Payment is captured from Stripe
7. Order transitions to `PENDING_CONFIRMATION`
8. Order moves to "Pending Orders" section
9. Order appears in fulfillment queue

### Merchant Rejects Scheduled Order
1. Merchant reviews scheduled order
2. Merchant clicks "Reject" button
3. `cancel_scheduled_order` API called
4. Payment is refunded from Stripe
5. Order transitions to `CANCELLED`
6. Order removed from "WAITING FOR ACCEPTANCE" section
7. Customer receives cancellation notification

## Testing

### Test Coverage
- ✅ OrderSchedulingTest.php - 11 test cases
  - Create scheduled orders (ASAP and specific time)
  - Promote from scheduled state
  - Cancel scheduled orders
  - Validate order state transitions
  - Validate category status indicators
  - Merchant scheduling capability checks

### How to Run Tests
```bash
vendor/bin/phpunit tests/Unit/OrderSchedulingTest.php
```

## Next Steps (Future Phases)

### Phase 2: Notifications & Communication
- Send customer confirmation of scheduled order
- Send merchant alert when scheduled time approaches
- Send customer notification when order is ready for pickup

### Phase 3: Dashboard Analytics
- Show metrics for scheduled vs immediate orders
- Track acceptance/rejection rates
- Analyze scheduling patterns

### Phase 4: Advanced Features
- Allow customers to modify scheduled order time
- Allow merchants to suggest reschedule time
- Bulk accept/reject scheduled orders

## Notes

- Scheduling is only available when merchant is offline or not accepting orders
- Customers can still schedule even if merchant is online (customer preference)
- Maximum scheduling window is 7 days into future
- Stripe payment is deferred until merchant accepts the order
- Database indexes created for efficient scheduled order queries
- All scheduling decisions are logged with reason (merchant_offline, no_active_menu, customer_preference)

## Configuration

No additional configuration needed. All features use existing Stripe and merchant operational status systems.

## References

- Project plan: AI-DEVELOPMENT-NOTES.md
- Database schema: sql/schema.sql
- Order model: html/apps/neighborhub/includes/models/order.model.php
- Merchant model: html/apps/neighborhub/includes/models/merchant.model.php

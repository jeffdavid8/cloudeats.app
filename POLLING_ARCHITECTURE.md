# Scheduled Orders Polling Architecture

## Overview
The customer scheduled orders page uses AJAX polling (no WebSocket) to provide real-time status updates for orders waiting merchant acceptance.

## Polling Flow

```
Page Load
  ↓
Display all scheduled orders (from server)
  ↓
Start polling loop (15 seconds)
  ↓
Send lightweight status request (order IDs only)
  ↓
Compare responses with current state
  ↓
If status changed:
  ├─ Update order card UI
  ├─ Show toast notification
  └─ Trigger refresh
  ↓
Wait 15 seconds
  ↓
Repeat polling cycle
```

## API Endpoints

### 1. Initial Load: `get_customer_scheduled_orders`
```
Request:
  POST /api=neighborhub&action=get_customer_scheduled_orders
  
Response:
  {
    "success": true,
    "data": [
      {
        "id": 123,
        "order_number": "ORD-001",
        "merchant_id": 1,
        "merchant_name": "Tony's Pizza",
        "scheduled_for": "2024-12-06T18:30:00",
        "scheduled_status": "active",
        "total_amount": "25.99",
        "items": [
          {
            "product_name": "Pepperoni Pizza",
            "quantity": 1,
            "price_at_order": "19.99"
          }
        ]
      }
    ],
    "count": 1
  }
```

### 2. Polling: `get_scheduled_orders_status`
```
Request:
  POST /api=neighborhub&action=get_scheduled_orders_status
  Data: { "order_ids": [123, 124, 125] }
  
Response (Lightweight):
  {
    "success": true,
    "data": [
      {
        "id": 123,
        "order_number": "ORD-001",
        "scheduled_status": "confirmed",  // Changed from "active"
        "scheduled_for": "2024-12-06T18:30:00",
        "updated_at": "2024-12-06T16:15:00"
      }
    ],
    "count": 1
  }
```

## Client-Side Logic

### Initialization
```javascript
ScheduledOrdersManager.init()
  ├─ Render initial orders
  ├─ Start polling interval (15 seconds)
  └─ Show "Auto-updating" indicator
```

### Polling Logic
```javascript
pollStatusUpdates()
  ├─ Collect all order IDs
  ├─ Send status request
  ├─ Compare with current state
  ├─ Update changed orders
  ├─ Show notifications
  └─ Re-render UI
```

### Status Change Handling
```
Order Status Change Detected
  ├─ If "confirmed" → Show green toast + "✓ Order Accepted!"
  ├─ If "cancelled" → Show red toast + "✗ Order Rejected"
  └─ Always → Update UI card with new status
```

## Configuration

### Polling Frequency
Default: 15 seconds (can be adjusted via `pollingFrequency` property)

**Rationale:**
- Frequent enough for good UX (customer sees updates quickly)
- Not too frequent to strain server (more sustainable than 1-5 second polls)
- Reasonable for customer monitoring use case

### Fallback Behavior
If polling fails:
- Silently continues polling (doesn't break page)
- Logs error to browser console
- Shows warning only on network/auth errors
- User can manually click "Check Status"

## Server-Side Considerations

### Authentication
Both endpoints require:
- User must be logged in (`$_SESSION['customer_id']` present)
- Order must belong to requesting customer
- Returns 401 Unauthorized if not authenticated

### Database Performance
- Uses indexed queries on `(customer_id, order_status)`
- Status endpoint only fetches 5 columns (minimal data)
- Both endpoints support LIMIT 50

### Error Handling
- 400: Invalid parameters
- 401: Not authenticated
- 500: Server error (logged for debugging)
- All errors return JSON with descriptive message

## Comparison: Polling vs WebSocket

### Polling (Current Implementation)
✅ **Advantages:**
- Simple to implement and maintain
- No persistent connection required
- Works with standard HTTP infrastructure
- Easy to scale horizontally
- Stateless server
- Works behind all proxies/firewalls
- Lower dev/ops complexity

❌ **Disadvantages:**
- Slight latency (up to 15 seconds)
- More HTTP requests
- More server load on many concurrent users
- More client battery usage on mobile

### WebSocket (Not Implemented)
✅ **Advantages:**
- True real-time updates (milliseconds)
- Lower server load per connection
- Better battery on mobile (single connection)
- Can push updates immediately

❌ **Disadvantages:**
- Complex server implementation
- Persistent connections at scale
- Requires WebSocket infrastructure
- Harder to scale horizontally
- Stateful server (session management)
- May fail behind certain proxies

## Real-World Scenarios

### Scenario 1: Order Accepted While Customer Watching
```
t=0s   Customer loads page → sees "Pending Acceptance"
t=15s  Polling runs → status still "active"
t=20s  Merchant accepts order (server state changes to "confirmed")
t=30s  Polling runs → detects change → updates UI → shows green toast
Result: Customer sees update within 30 seconds max
```

### Scenario 2: Order Rejected Immediately
```
t=0s   Customer loads page → sees "Pending Acceptance"
t=5s   Merchant immediately rejects
t=15s  Polling runs → detects "cancelled" status → shows red toast
Result: Customer notified within 15 seconds
```

### Scenario 3: Page Left Open Overnight
```
Every 15s: Polling continues
Every poll: Checks if orders still exist/changed
Cleanup: Page cleanup when user navigates away (stops polling)
Result: No resource waste, polling stops automatically
```

## Network Efficiency

### Bandwidth Comparison (per poll)
**Status Endpoint (Lightweight):**
- Request: ~50 bytes
- Response: ~300 bytes per order
- Total for 5 orders: ~1.6 KB

**Full Details Endpoint (Initial Load):**
- Request: ~50 bytes  
- Response: ~2KB per order
- Total for 5 orders: ~10+ KB

**Efficiency:** Polling uses 80-90% less bandwidth than re-fetching full details

## Monitoring & Debugging

### Browser Console Indicators
- Shows polling intervals in developer tools
- Logs all AJAX requests/responses
- Error messages when polls fail

### Admin Monitoring
- Database logs show polling queries
- API logs track status checks
- Polling requests are low-impact

## Future Optimization Opportunities

1. **Adaptive Polling:**
   - Poll faster when orders near scheduled time
   - Poll slower for older scheduled orders

2. **Batch Updates:**
   - Multiple customers' orders via single query
   - Webhook notifications from merchant system

3. **WebSocket Optional:**
   - Upgrade to WebSocket if available
   - Fallback to polling if unavailable
   - Best-of-both-worlds approach

4. **Service Worker:**
   - Continue polling in background
   - Show push notifications
   - Offline support

## Conclusion

This polling-based approach provides:
- ✅ Real-time customer visibility
- ✅ Simple, maintainable architecture  
- ✅ Responsive user experience
- ✅ Scalable server implementation
- ✅ No WebSocket complexity

Perfect for the order scheduling feature while keeping the system simple and reliable.

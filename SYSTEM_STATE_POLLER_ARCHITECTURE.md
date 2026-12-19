# System State Poller - Architecture Diagram & Flow

## 🏗️ System Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                     Web Browser (Client)                        │
├─────────────────────────────────────────────────────────────────┤
│                                                                  │
│  ┌────────────────────────────────────────────────────────────┐ │
│  │            JavaScript Classes (polling.js)                │ │
│  ├────────────────────────────────────────────────────────────┤ │
│  │                                                             │ │
│  │  ┌──────────────────────┐  ┌──────────────────────────┐  │ │
│  │  │ NeighborhubPoller    │  │ SystemStatePoller (NEW)  │  │ │
│  │  │                      │  │                          │  │ │
│  │  │ • Orders            │  │ • Notifications        │  │ │
│  │  │ • State transitions  │  │ • Alerts               │  │ │
│  │  │ • Delivery tracking  │  │ • User status          │  │ │
│  │  │                      │  │ • Merchant status      │  │ │
│  │  │ Interval: 3-5s       │  │ • (Extensible)         │  │ │
│  │  │                      │  │                          │  │ │
│  │  │                      │  │ Interval: 6-10s         │  │ │
│  │  └──────────────────────┘  └──────────────────────────┘  │ │
│  │           │                           │                   │ │
│  └───────────┼───────────────────────────┼──────────────────┘ │
│              │                           │                     │
│              ▼                           ▼                     │
│  ┌────────────────────────────────────────────────────────────┐ │
│  │            DOM Update Handlers                            │ │
│  ├────────────────────────────────────────────────────────────┤ │
│  │ • updateCustomerUI()   • updateMerchantUI()              │ │
│  │ • updateCourierUI()    • updateNotifications()           │ │
│  │ • updateStatusBadge()  • updateAlerts()                  │ │
│  │ • updateOrderSection() • updateUserStatus()             │ │
│  └────────────────────────────────────────────────────────────┘ │
│              │                           │                     │
│              ▼                           ▼                     │
│  ┌────────────────────────────────────────────────────────────┐ │
│  │            DOM Elements (HTML)                            │ │
│  ├────────────────────────────────────────────────────────────┤ │
│  │                                                             │ │
│  │  [data-orders-section]  [data-notification-badge]        │ │
│  │  [data-notification-list]  [data-user-status]            │ │
│  │  [data-merchant-status]    [data-system-alerts]          │ │
│  │                                                             │ │
│  └────────────────────────────────────────────────────────────┘ │
│                                                                  │
└──────────────────────────────────────┬──────────────────────────┘
                                       │ AJAX Requests
                                       │
                                       ▼
┌──────────────────────────────────────────────────────────────────┐
│                    Web Server (Backend)                          │
├──────────────────────────────────────────────────────────────────┤
│                                                                  │
│  ┌────────────────────────────────────────────────────────────┐ │
│  │        Neighborhub API (neighborhub.api.php)             │ │
│  ├────────────────────────────────────────────────────────────┤ │
│  │                                                             │ │
│  │  Route Router (switch statement)                          │ │
│  │  ├─ list_customer_orders → handle_list_customer_orders() │ │
│  │  ├─ get_pending_orders → handle_get_pending_orders()     │ │
│  │  ├─ get_available_jobs → handle_get_available_jobs()     │ │
│  │  ├─ get_unread_notification_count → ...                  │ │
│  │  └─ get_system_state → handle_get_system_state() (NEW)   │ │
│  │                                                             │ │
│  └────────────────────────────────────────────────────────────┘ │
│              │                                                   │
│              ▼                                                   │
│  ┌────────────────────────────────────────────────────────────┐ │
│  │     handle_get_system_state() Handler Function (NEW)      │ │
│  ├────────────────────────────────────────────────────────────┤ │
│  │                                                             │ │
│  │  1. Validate parameters (mode, entity_id)                │ │
│  │  2. Fetch notifications from database                     │ │
│  │  3. Fetch alerts from database                            │ │
│  │  4. Fetch user/merchant status                            │ │
│  │  5. Compile systemState JSON response                     │ │
│  │  6. Return unified response                               │ │
│  │                                                             │ │
│  └────────────────────────────────────────────────────────────┘ │
│              │                                                   │
│              ▼                                                   │
│  ┌────────────────────────────────────────────────────────────┐ │
│  │            Database                                       │ │
│  ├────────────────────────────────────────────────────────────┤ │
│  │                                                             │ │
│  │  neighborhub_notifications                                │ │
│  │  ├─ id, recipient_id, recipient_type                      │ │
│  │  ├─ title, message, is_read                               │ │
│  │  ├─ created_at, updated_at                                │ │
│  │  └─ (soft delete via status field)                        │ │
│  │                                                             │ │
│  │  neighborhub_merchants                                    │ │
│  │  ├─ id, status, operational_mode                          │ │
│  │  └─ business_name, ...                                    │ │
│  │                                                             │ │
│  │  neighborhub_users                                        │ │
│  │  ├─ id, status, ...                                       │ │
│  │  └─ (custom user fields)                                  │ │
│  │                                                             │ │
│  └────────────────────────────────────────────────────────────┘ │
│                                                                  │
└──────────────────────────────────────────────────────────────────┘
```

---

## 🔄 Data Flow Sequence

### Scenario: Merchant Receiving Order Notification

```
Time    Client                      Server
─────────────────────────────────────────────────────────────
  0ms   [SystemStatePoller init]
        └─ start() timer
        └─ schedules poll() @ 6000ms

 1000ms [User creates order]
        (Server-side)
        └─ Notification::create()
           ├─ INSERT into neighborhub_notifications
           └─ recipient_id = 12, recipient_type = 'merchant'

 6000ms [Poll interval reached]
        └─ poll()
        │  └─ getSystemState()
        │     └─ AJAX GET /?api=neighborhub&action=get_system_state
        │        ├─ mode: 'merchant'
        │        └─ merchant_id: 12
        │
        └─────────────────────────────────────────────────► [Server receives]
                                                            handle_get_system_state()
                                                            ├─ Query notifications:
                                                            │  SELECT * FROM neighborhub_notifications
                                                            │  WHERE recipient_id = 12
                                                            │  AND recipient_type = 'merchant'
                                                            │  LIMIT 5
                                                            │
                                                            ├─ Results: [{
                                                            │    id: 1,
                                                            │    title: 'New Order',
                                                            │    message: 'Order #1234 from John',
                                                            │    is_read: false
                                                            │  }]
                                                            │
                                                            ├─ Build systemState JSON
                                                            │  {
                                                            │    notifications: {
                                                            │      unreadCount: 1,
                                                            │      items: [...]
                                                            │    },
                                                            │    alerts: {...},
                                                            │    merchantStatus: {...}
                                                            │  }
                                                            │
                                                            └─ return JSON response
                                                               ◄─────────────────────── [Response back]
 6050ms └─ updateSystemState()
        │  ├─ updateNotifications()
        │  │  ├─ updateNotificationBadge()
        │  │  │  └─ Create/update [data-notification-badge]
        │  │  │     with count = 1
        │  │  │
        │  │  └─ updateNotificationList()
        │  │     └─ Create notification items in [data-notification-list]
        │  │
        │  ├─ updateAlerts()
        │  ├─ updateMerchantStatus()
        │  └─ (store in lastPolledState)
        │
        └─ DOM Updates ✓
           ├─ Badge appears with "1"
           ├─ Notification appears in dropdown
           └─ User sees notification!

 12000ms [Poll interval reached again]
        └─ poll() (repeats every 6 seconds)
```

---

## 🔀 State Machine Diagram

```
┌─────────────────────────────────────────────────────────────┐
│                 SystemStatePoller States                   │
└─────────────────────────────────────────────────────────────┘

                    ┌──────────────┐
                    │  STOPPED     │
                    │ (init state) │
                    └──────┬───────┘
                           │ init() called
                           │ start() called
                           ▼
                    ┌──────────────┐
                    │   IDLE       │
                    │ (not polling)│
                    └──────┬───────┘
                           │ start() called
                           │ window visible
                           ▼
            ┌──────────────────────────────┐
            │   RUNNING (Polling Active)   │
            │                              │
            │  - Timer active              │
            │  - Poll() every N seconds    │
            │  - Updating DOM              │
            │                              │
            └──────────────────────────────┘
                    ▲          │
                    │          │ pause() OR
                    │          │ window hidden
                    │          ▼
                    │   ┌──────────────┐
                    │   │   PAUSED     │
                    │   │ (timer clear)│
                    │   └──────────────┘
                    │          │
                    └──────────┘ resume() called
                               OR window visible


Events Triggering State Changes:
  • new SystemStatePoller() → STOPPED
  • init() fired → IDLE
  • start() called → RUNNING
  • stop() called → IDLE
  • pause() called → PAUSED
  • resume() called → RUNNING
  • Page unload → STOPPED
  • Tab hidden (visibility API) → PAUSED
  • Tab visible (visibility API) → RUNNING
```

---

## 📊 Data Structure - API Response

```
{
  "success": true,                           ← Operation success
  "timestamp": "2026-12-14T07:20:00Z",       ← Server time
  
  "systemState": {
    
    "notifications": {
      "unreadCount": 3,                      ← Total unread count
      "items": [                             ← Last 5 items
        {
          "id": 42,
          "title": "Order Scheduled",
          "message": "Order #1234 scheduled for tomorrow",
          "is_read": false,
          "created_at": "2026-12-14T07:15:00Z"
        },
        {
          "id": 41,
          "title": "New Order",
          "message": "Order #1233 from John",
          "is_read": true,
          "created_at": "2026-12-14T07:00:00Z"
        }
      ]
    },
    
    "alerts": {
      "count": 0,
      "items": []
      // Can be extended with alert types
    },
    
    "userStatus": {
      "online": true
      // Can be extended with presence data
    },
    
    "merchantStatus": {
      "online": true,
      "mode": "active"
      // Can be extended with availability
    }
    
    // Easily add more datasets:
    // "messages": { ... },
    // "promotions": { ... },
    // "inventory": { ... },
    // etc.
  }
}
```

---

## 🎯 Polling Strategy Comparison

```
┌────────────────────────────────────────────────────────────────┐
│                 Polling Interval Comparison                   │
└────────────────────────────────────────────────────────────────┘

Customer Mode:
├─ Order Polling (NeighborhubPoller)
│  ├─ Interval: 3 seconds
│  ├─ Routes: list_customer_orders
│  ├─ Data: Order status, tracking, delivery info
│  └─ Why: Users want real-time order tracking
│
└─ System State Polling (SystemStatePoller) ◄── NEW
   ├─ Interval: 8 seconds
   ├─ Route: get_system_state
   ├─ Data: Notifications, alerts, user status
   └─ Why: Status changes less frequently

Merchant Mode:
├─ Order Polling (NeighborhubPoller)
│  ├─ Interval: 4 seconds
│  ├─ Routes: get_pending_orders
│  ├─ Data: Pending, confirmed, ready orders
│  └─ Why: Need to respond quickly to orders
│
└─ System State Polling (SystemStatePoller) ◄── NEW
   ├─ Interval: 6 seconds (faster than customer)
   ├─ Route: get_system_state
   ├─ Data: Notifications, alerts, merchant status
   └─ Why: Critical business notifications

Courier Mode:
├─ Order Polling (NeighborhubPoller)
│  ├─ Interval: 5 seconds
│  ├─ Routes: get_available_jobs
│  ├─ Data: Available delivery jobs
│  └─ Why: Need quick access to new jobs
│
└─ System State Polling (SystemStatePoller) ◄── NEW
   ├─ Interval: 10 seconds (slowest)
   ├─ Route: get_system_state
   ├─ Data: Notifications, alerts, courier status
   └─ Why: Status less critical for delivery work
```

---

## 🔌 Extension Architecture

```
Current State (Before):
  NeighborhubPoller ──► handle_list_customer_orders()
                   ──► handle_get_pending_orders()
                   ──► handle_get_available_jobs()
  
  get_unread_notification_count() [separate, limited]

New State (After):
  NeighborhubPoller ──► handle_list_customer_orders()
                   ──► handle_get_pending_orders()
                   ──► handle_get_available_jobs()
  
  SystemStatePoller ──► handle_get_system_state()
                      {
                        notifications: {...},
                        alerts: {...},
                        userStatus: {...},
                        merchantStatus: {...},
                        
                        messages: {...}         ◄── Add here
                        promotions: {...}       ◄── Add here
                        inventory: {...}        ◄── Add here
                        services: {...}         ◄── Add here
                      }

Benefits:
  ✓ Single endpoint for all system state
  ✓ Easy to add new datasets
  ✓ Unified response structure
  ✓ Separates order logic from state logic
  ✓ More efficient polling (fewer requests)
```

---

## 📈 Network Traffic Optimization

```
Before (Without SystemStatePoller):
  Every 2-3 seconds:
    GET /api/neighborhub?action=list_customer_orders (or similar)
    └─ Response: 50-200 KB (order data + status)
  
  Separate:
    GET /api/neighborhub?action=get_unread_notification_count
    └─ Response: 1-2 KB (just count)
    └─ Drawback: Limited to notification count only

After (With SystemStatePoller):
  Every 3-5 seconds:
    GET /api/neighborhub?action=list_customer_orders
    └─ Response: 50-200 KB (order data + status)
  
  Every 6-10 seconds:
    GET /api/neighborhub?action=get_system_state
    └─ Response: 2-5 KB (notifications + status + alerts)
    └─ Much more efficient!

Result:
  ✓ System state changes less frequently (slower polling)
  ✓ Single endpoint for all system-level data
  ✓ Reduced API requests overall
  ✓ Better separation of concerns
  ✓ More extensible for future needs
```

---

## 🎓 Key Takeaways

1. **Separation:** Order polling and system state polling are independent
2. **Efficiency:** System state polls slower (6-10s) than orders (3-5s)
3. **Extensibility:** New datasets added in one place (API handler)
4. **Resilience:** Failed updates don't break entire polling
5. **Resource Aware:** Pauses when tab hidden, resumes when visible
6. **Clean API:** Unified response structure for all system-level data

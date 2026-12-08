# Notifications System Documentation Index

## 📌 Start Here

**Question: "How do I find where system notifications are triggered?"**
👉 **[WHERE_ARE_NOTIFICATIONS_TRIGGERED.md](WHERE_ARE_NOTIFICATIONS_TRIGGERED.md)**

This document directly answers your question with:
- 3 main trigger locations
- Specific line numbers
- Code examples
- Complete flow map

---

## 📚 Documentation Files (Created Dec 7, 2026)

### Core Documentation

#### 1. [WHERE_ARE_NOTIFICATIONS_TRIGGERED.md](WHERE_ARE_NOTIFICATIONS_TRIGGERED.md) ⭐ START HERE
**Direct answer to: "How do I find where notifications are triggered?"**
- 3 main locations: Order Model, Service, Database
- Specific line numbers (1045, 1235, 1328)
- Flow map from trigger to display
- Quick search guide
- File organization reference

---

#### 2. [NOTIFICATIONS_SUMMARY.md](NOTIFICATIONS_SUMMARY.md) 🎯 OVERVIEW
**Central hub for notifications documentation**
- Quick start guide
- Architecture overview
- File location index (all key files)
- Common tasks and solutions
- Learning paths (beginner to advanced)
- Testing procedures

---

#### 3. [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) 📋 COMPREHENSIVE
**Complete architecture and trigger points documentation**
- Detailed architecture (Model/Service/API layers)
- Database schema reference
- All notification types (implemented and ready)
- When each notification is triggered
- Recipient handling
- API endpoint documentation
- Polling strategy
- Table reference

---

#### 4. [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) ⚡ QUICK LOOKUP
**Visual diagrams and quick references**
- Flow diagram (notification system)
- Notification types summary table
- Code location reference map
- Step-by-step: Add new notification
- Database schema
- API endpoints
- Polling details
- Testing checklist
- Debugging commands

---

#### 5. [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) 💻 IMPLEMENTATION
**Actual code with full examples**
- Complete implementation for each notification type
- NotificationService methods (full code)
- Example database records
- Order Ready notification (ready to implement)
- Browser polling implementation
- UI display implementation
- Testing procedures
- Important notes and patterns

---

#### 6. [NOTIFICATIONS_POLLING_MIGRATION.md](NOTIFICATIONS_POLLING_MIGRATION.md) 🔄 MIGRATION
**Why we switched from WebSockets to AJAX polling**
- Problem: WebSocket handshake errors
- Solution: AJAX polling
- Changes made
- Polling strategy
- Backward compatibility
- Benefits
- Testing results
- Fallback behavior

---

## 🗂️ Notification System Architecture

```
Notifications System Dec 7, 2026
│
├── TRIGGERS (order.model.php)
│   ├── Line 1045: Order::create() → scheduled order placed
│   ├── Line 1235: Order::updateScheduledStatus() → order accepted
│   └── Line 1328: Order::updateScheduledStatus() → order rejected
│
├── SERVICE (NotificationService.php)
│   ├── notifyMerchantScheduledOrderPlaced()
│   ├── notifyCustomerScheduledOrderAccepted()
│   ├── notifyCustomerScheduledOrderRejected()
│   └── notifyCustomerOrderReady() [ready to trigger]
│
├── MODEL (notification.model.php)
│   ├── Notification::create() → Database INSERT
│   ├── Notification::getForUser() → Fetch
│   ├── Notification::markAsRead() → Update status
│   └── Notification::delete() → Remove
│
├── DATABASE (neighborhub_notifications table)
│   ├── Stores: ID, UUID, Recipient, Type, Title, Message
│   ├── Status: unread/read/dismissed
│   └── Metadata: JSON context
│
├── API (neighborhub.api.php:1932)
│   ├── GET /?api=neighborhub&action=get_notifications
│   ├── GET /?api=neighborhub&action=get_unread_notification_count
│   └── POST /?api=neighborhub&action=mark_notification_read
│
├── BROWSER (notification-poller.js)
│   ├── Polls every 3 seconds
│   ├── Calls get_notifications API
│   ├── Emits events for new notifications
│   └── Maintains last notification ID
│
└── UI
    ├── notification_badge.php (badge + dropdown)
    ├── header_right.php (header area)
    └── notifications_center.php (full history)
```

---

## 🎓 Reading Guide

### For Different Needs:

**"I need a quick overview"**
→ [NOTIFICATIONS_SUMMARY.md](NOTIFICATIONS_SUMMARY.md)

**"I need to find trigger points"**
→ [WHERE_ARE_NOTIFICATIONS_TRIGGERED.md](WHERE_ARE_NOTIFICATIONS_TRIGGERED.md)

**"I need complete architecture details"**
→ [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md)

**"I need to add a new notification"**
→ [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md)

**"I need quick reference and debugging"**
→ [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md)

**"I need to understand the polling system"**
→ [NOTIFICATIONS_POLLING_MIGRATION.md](NOTIFICATIONS_POLLING_MIGRATION.md)

---

## ✅ What's Implemented

### Notification Types (3 Active)

| Type | Recipient | Status |
|------|-----------|--------|
| `scheduled_order_placed` | Merchant | ✅ Implemented & Triggered |
| `scheduled_order_accepted` | Customer | ✅ Implemented & Triggered |
| `scheduled_order_rejected` | Customer | ✅ Implemented & Triggered |
| `order_ready` | Customer | 🔄 Implemented (not triggered) |

### Transport
- **Previous:** WebSocket (failed with "Unexpected response code: 200")
- **Current:** AJAX Polling (3-second interval)
- **Status:** ✅ Working, no errors

### UI Components
- ✅ Notification badge (shows unread count)
- ✅ Dropdown menu (shows recent notifications)
- ✅ Notifications center (full history page)
- ✅ Browser polling (real-time updates)

---

## 🚀 Key Files

| File | Purpose | Type |
|------|---------|------|
| `order.model.php:1045,1235,1328` | Trigger points | PHP Model |
| `NotificationService.php` | Create notifications | PHP Service |
| `notification.model.php` | Database operations | PHP Model |
| `notification-poller.js` | Browser polling | JavaScript |
| `notification_badge.php` | UI - Badge & dropdown | PHP View |
| `notifications_center.php` | UI - Full page | PHP View |
| `neighborhub.api.php:1932` | API endpoint | PHP API |
| `neighborhub_notifications` | Database table | SQL |

---

## 🧪 Testing

### Quick Test
1. Create a scheduled order
2. Check browser console (should see polling)
3. Notification should appear in badge within 3 seconds
4. Click notification to verify action URL

### Database Test
```sql
-- Check notifications created
SELECT * FROM neighborhub_notifications 
WHERE notification_type = 'scheduled_order_placed'
ORDER BY created_at DESC LIMIT 5;
```

### Browser Console
```
✅ No WebSocket errors (we migrated to polling!)
✅ "Notification polling connected" (once on page load)
✅ "Notification received:" (when new notification arrives)
```

---

## 📖 Version History

| Date | Change | Commit |
|------|--------|--------|
| Dec 7, 2026 | Added WHERE_ARE_NOTIFICATIONS_TRIGGERED.md | cbdbb4b |
| Dec 7, 2026 | Added NOTIFICATIONS_SUMMARY.md | 60f3dfc |
| Dec 7, 2026 | Added NOTIFICATIONS_CODE_EXAMPLES.md | 622b55c |
| Dec 7, 2026 | Added NOTIFICATIONS_QUICK_REFERENCE.md | 9d5b114 |
| Dec 7, 2026 | Added NOTIFICATIONS_TRIGGER_GUIDE.md | 9dcae8c |
| Dec 7, 2026 | Migrated WebSocket → AJAX Polling | 63e4242 |

---

## 🤔 Common Questions

**Q: Where are notifications created?**
A: See [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) - Full implementations for each type

**Q: How do I add a new notification?**
A: See [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) - Step-by-step guide

**Q: Why does my notification not appear?**
A: See [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) - Debugging section

**Q: How does polling work?**
A: See [NOTIFICATIONS_POLLING_MIGRATION.md](NOTIFICATIONS_POLLING_MIGRATION.md) - Architecture details

**Q: What are the notification types?**
A: See [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) - Complete reference

**Q: Where should I call a notification trigger?**
A: See [WHERE_ARE_NOTIFICATIONS_TRIGGERED.md](WHERE_ARE_NOTIFICATIONS_TRIGGERED.md) - 3 trigger locations

---

## 🎯 Next Steps

### To Use This Documentation:
1. Start with [WHERE_ARE_NOTIFICATIONS_TRIGGERED.md](WHERE_ARE_NOTIFICATIONS_TRIGGERED.md)
2. Refer to other docs based on your specific need
3. Use [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) for quick lookups
4. Consult [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) when coding

### To Add a New Notification:
1. Read [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md)
2. Create NotificationService method
3. Call at trigger point
4. Test following the checklist

### To Understand Everything:
1. Read [NOTIFICATIONS_SUMMARY.md](NOTIFICATIONS_SUMMARY.md) for overview
2. Read [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) for details
3. Read [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) for implementation
4. Refer to others as needed

---

## 📞 Support

If you have questions about notifications:
1. Check the [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) - Debugging section
2. Search the codebase: `grep -r "NotificationService::" html/apps/neighborhub/`
3. Check database: `SELECT * FROM neighborhub_notifications LIMIT 10;`
4. Test API directly: `curl "https://cloudeats.app.local/?api=neighborhub&action=get_notifications"`

---

**Last Updated:** December 7, 2026  
**Status:** Complete documentation for notifications system  
**Transport:** AJAX Polling (3-second interval)  
**Coverage:** 3 active notification types + 1 ready to implement

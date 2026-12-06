# WebSocket Quick Start - 60 Seconds

**Goal**: Enable instant notifications instead of 10-second polling  
**Time**: 1-2 minutes to start  
**Complexity**: Very Simple  

---

## Step 1: Start the WebSocket Server (Choose One)

### Option A: Direct Command (Simplest)
```bash
cd /path/to/cloudeats.app
php html/apps/neighborhub/ws/notifications-server.php
```

### Option B: Background (Using Script)
```bash
bash start-websocket-server.sh &
```

### Option C: Docker
```bash
docker exec -d mediabrainapp-mediabrain-app-1 \
  php /var/www/cloudeats.app.local/html/apps/neighborhub/ws/notifications-server.php
```

---

## Step 2: Verify Server Started

```bash
# Check if listening
netstat -tlnp | grep 8080

# Should see:
# tcp  0  0 0.0.0.0:8080  0.0.0.0:*  LISTEN  <PID>/php
```

---

## Step 3: Test in Browser

1. Open CloudEats: `https://cloudeats.app.local`
2. Open DevTools: `F12` → Console tab
3. You should see:
   ```
   [WebSocket] Server listening on 0.0.0.0:8080
   WebSocket connected
   Client abc123 subscribed to user 42
   ```

---

## Step 4: Test Notifications

Create a scheduled order and watch:
- Badge updates **instantly** (not after 10 seconds)
- Dropdown shows new notification **immediately**
- Notification center refreshes **in real-time**

---

## That's It! ✅

Instant notifications are now active. If the server ever stops:
- System automatically falls back to **polling (10 seconds)**
- No broken notifications
- No code changes needed
- Just restart the server for instant updates again

---

## Stopping the Server

```bash
# Find process
ps aux | grep notifications-server.php

# Kill it
kill <PID>

# Or use the PID file
kill $(cat /var/run/cloudeats-websocket.pid)
```

---

## Troubleshooting

| Problem | Solution |
|---------|----------|
| "Port 8080 in use" | Kill other process: `kill $(lsof -t -i :8080)` |
| "No logs showing" | Server running in background - check logs: `tail -f /var/log/cloudeats-websocket.log` |
| "Notifications still slow" | WebSocket server crashed - restart it |
| "Can't connect to 8080" | Firewall blocking - allow port 8080 |

---

**Ready to go!** Enjoy instant notifications 🚀

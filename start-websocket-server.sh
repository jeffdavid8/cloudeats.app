#!/bin/bash
#
# WebSocket Notification Server Startup Script
# 
# Starts the PHP WebSocket server for real-time notifications
# 
# Usage:
#   ./start-websocket-server.sh
#   ./start-websocket-server.sh &  # Run in background
#   ./start-websocket-server.sh > /var/log/websocket-server.log 2>&1 &
#

set -e

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WS_SERVER="$PROJECT_DIR/html/apps/neighborhub/ws/notifications-server.php"
LOG_FILE="/var/log/cloudeats-websocket.log"
PID_FILE="/var/run/cloudeats-websocket.pid"

# Check if server file exists
if [ ! -f "$WS_SERVER" ]; then
    echo "Error: WebSocket server not found at $WS_SERVER"
    exit 1
fi

# Check if already running
if [ -f "$PID_FILE" ]; then
    OLD_PID=$(cat "$PID_FILE")
    if ps -p "$OLD_PID" > /dev/null 2>&1; then
        echo "WebSocket server already running (PID: $OLD_PID)"
        exit 0
    fi
fi

echo "Starting CloudEats WebSocket Notification Server..."
echo "WebSocket Server: $WS_SERVER"
echo "PID File: $PID_FILE"
echo "Log File: $LOG_FILE"

# Start server and capture PID
php "$WS_SERVER" >> "$LOG_FILE" 2>&1 &
NEW_PID=$!

# Save PID
echo "$NEW_PID" > "$PID_FILE"

echo "✓ WebSocket server started successfully (PID: $NEW_PID)"
echo "✓ Listening on ws://0.0.0.0:8080"
echo "✓ Logs: $LOG_FILE"
echo ""
echo "To stop the server:"
echo "  kill $NEW_PID"
echo ""

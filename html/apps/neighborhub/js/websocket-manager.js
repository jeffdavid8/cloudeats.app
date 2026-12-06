/**
 * WebSocket Manager for Real-Time Notifications
 * 
 * Provides WebSocket connection management and event handling for real-time
 * notification updates. Falls back to polling if WebSocket is unavailable.
 * 
 * Usage:
 *   if (typeof WebSocketManager !== 'undefined') {
 *       WebSocketManager.connect();
 *       WebSocketManager.on('notification', (data) => {
 *           console.log('New notification:', data);
 *       });
 *   }
 */

const WebSocketManager = (() => {
    let ws = null;
    let reconnectAttempts = 0;
    const maxReconnectAttempts = 5;
    const reconnectDelay = 3000; // 3 seconds
    const handlers = {};
    const wsUrl = (() => {
        const protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        const host = window.location.host;
        return `${protocol}//${host}/apps/neighborhub/ws/notifications`;
    })();

    return {
        /**
         * Connect to WebSocket server
         */
        connect: function() {
            if (ws && ws.readyState === WebSocket.OPEN) {
                return; // Already connected
            }

            try {
                ws = new WebSocket(wsUrl);

                ws.onopen = () => {
                    console.log('WebSocket connected');
                    reconnectAttempts = 0;
                    this.emit('connected');
                };

                ws.onmessage = (event) => {
                    try {
                        const data = JSON.parse(event.data);
                        
                        // Route to appropriate handler
                        if (data.type === 'notification') {
                            this.emit('notification', data);
                        } else if (data.type === 'heartbeat') {
                            // Acknowledge heartbeat
                            console.log('WebSocket heartbeat');
                        }
                    } catch (e) {
                        console.error('Failed to parse WebSocket message:', e);
                    }
                };

                ws.onerror = (error) => {
                    console.error('WebSocket error:', error);
                    this.emit('error', error);
                };

                ws.onclose = () => {
                    console.log('WebSocket disconnected');
                    this.emit('disconnected');
                    
                    // Attempt reconnection
                    if (reconnectAttempts < maxReconnectAttempts) {
                        reconnectAttempts++;
                        const delay = reconnectDelay * reconnectAttempts;
                        console.log(`Reconnecting in ${delay}ms (attempt ${reconnectAttempts}/${maxReconnectAttempts})`);
                        setTimeout(() => this.connect(), delay);
                    } else {
                        console.error('WebSocket reconnection failed - max attempts reached');
                    }
                };
            } catch (e) {
                console.error('Failed to create WebSocket:', e);
            }
        },

        /**
         * Send message to WebSocket server
         */
        send: function(type, data = {}) {
            if (ws && ws.readyState === WebSocket.OPEN) {
                ws.send(JSON.stringify({
                    type,
                    ...data,
                    timestamp: new Date().toISOString()
                }));
            } else {
                console.warn('WebSocket not connected');
            }
        },

        /**
         * Register event handler
         */
        on: function(eventName, callback) {
            if (!handlers[eventName]) {
                handlers[eventName] = [];
            }
            handlers[eventName].push(callback);
        },

        /**
         * Unregister event handler
         */
        off: function(eventName, callback) {
            if (handlers[eventName]) {
                handlers[eventName] = handlers[eventName].filter(h => h !== callback);
            }
        },

        /**
         * Emit event to all registered handlers
         */
        emit: function(eventName, data) {
            if (handlers[eventName]) {
                handlers[eventName].forEach(callback => {
                    try {
                        callback(data);
                    } catch (e) {
                        console.error(`Error in ${eventName} handler:`, e);
                    }
                });
            }
        },

        /**
         * Check connection status
         */
        isConnected: function() {
            return ws && ws.readyState === WebSocket.OPEN;
        },

        /**
         * Disconnect from WebSocket
         */
        disconnect: function() {
            if (ws) {
                ws.close();
                ws = null;
            }
        }
    };
})();

// Auto-initialize WebSocket on document ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        // Optionally connect on page load - this is now optional
        // as the UI controllers call connect() when needed
    });
}

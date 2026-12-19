/**
 * Notification Poller for Real-Time Notifications via AJAX
 * 
 * Replaces WebSocket with periodic polling to fetch notifications.
 * Provides the same event interface for backward compatibility.
 * 
 * Usage:
 *   if (typeof NotificationPoller !== 'undefined') {
 *       NotificationPoller.connect();
 *       NotificationPoller.on('notification', (data) => {
 *           console.log('New notification:', data);
 *       });
 *   }
 */

const NotificationPoller = (() => {
    let pollTimer = null;
    let isConnected = false;
    let lastNotificationId = 0;
    const handlers = {};
    const pollInterval = 3000; // 3 seconds - same as customer polling

    return {
        /**
         * Connect to notification polling
         */
        connect: function() {
            if (isConnected) {
                return; // Already connected
            }

            isConnected = true;
            //console.log('Notification polling connected');
            this.emit('connected');

            // Start polling immediately
            this.poll();

            // Then set interval for subsequent polls
            pollTimer = setInterval(() => this.poll(), pollInterval);
        },

        /**
         * Poll for new notifications
         */
        poll: function() {
            // Get current user/entity context
            const userId = this.getUserId();
            const userType = this.getUserType();

            if (!userId) {
                return; // Can't poll without user context
            }

            mb.ajax({
                url: '/?api=neighborhub&action=get_notifications',
                type: 'GET',
                data: {
                    user_id: userId,
                    user_type: userType,
                    status: 'unread',
                    limit: 100
                },
                success: (response) => {
                    if (response.success && response.data) {
                        response.data.forEach((notification) => {
                            // Check if this is a new notification (ID higher than lastNotificationId)
                            if (notification.id > lastNotificationId) {
                                lastNotificationId = notification.id;

                                // Emit notification event
                                this.emit('notification', {
                                    type: 'notification',
                                    data: notification,
                                    timestamp: new Date().toISOString()
                                });
                            }
                        });
                    }
                },
                error: (xhr, status, error) => {
                    console.error('Notification polling error:', error);
                    // Don't disconnect on error - just continue polling
                }
            });
        },

        /**
         * Get current user ID from DOM or context
         */
        getUserId: function() {
            // Try to get from data attributes
            const dataElement = document.querySelector('[data-user-id]');
            if (dataElement) {
                return dataElement.dataset.userId;
            }

            // Try to get from global context
            if (typeof window.currentUserId !== 'undefined') {
                return window.currentUserId;
            }

            // Try to get from page context
            const pageContext = document.querySelector('[data-page-context]');
            if (pageContext && pageContext.dataset.pageContext) {
                try {
                    const context = JSON.parse(pageContext.dataset.pageContext);
                    return context.user_id || context.userId;
                } catch (e) {
                    console.error('Failed to parse page context:', e);
                }
            }

            return null;
        },

        /**
         * Get current user type (customer, merchant, courier, admin)
         */
        getUserType: function() {
            // Try to get from data attributes
            const dataElement = document.querySelector('[data-user-type]');
            if (dataElement) {
                return dataElement.dataset.userType;
            }

            // Try to get from global context
            if (typeof window.currentUserType !== 'undefined') {
                return window.currentUserType;
            }

            // Try to infer from URL
            const urlParams = new URLSearchParams(window.location.search);
            const view = urlParams.get('view');
            if (view && ['customer', 'merchant', 'courier'].includes(view)) {
                return view;
            }

            return 'customer'; // Default fallback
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
            return isConnected;
        },

        /**
         * Disconnect from polling
         */
        disconnect: function() {
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
            isConnected = false;
            console.log('Notification polling disconnected');
            this.emit('disconnected');
        },

        /**
         * Send a notification (for testing or manual triggers)
         * Note: This is a no-op since polling is read-only
         */
        send: function(type, data = {}) {
            console.log('NotificationPoller is read-only (polling). Cannot send messages.');
        }
    };
})();

// Auto-initialize notification polling on document ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        // Polling will be initiated by UI components when needed
    });
}

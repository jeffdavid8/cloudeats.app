<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Notification Badge & Dropdown Menu
 * 
 * Displays notification count badge in user dropdown
 * Shows recent notifications with quick actions
 */

$isUserLoggedIn = isset($_SESSION['user']);
$userId = $isUserLoggedIn ? $this->user->id : null;
$userType = get_var('view', 'customer') === 'merchant' ? 'merchant' : 'customer';

// Fetch unread notification count
$unreadCount = 0;
if ($isUserLoggedIn && $userId) {
    try {
        $this->app->includeModel('notification');
        $unreadCount = Notification::getUnreadCount($userId, $userType);
    } catch (Exception $e) {
        error_log("notification_badge.php - getUnreadCount error: " . $e->getMessage());
    }
}
?>

<!-- Notification Badge Wrapper (positioned absolutely within user dropdown) -->
<span class="notification-badge-wrapper" style="position: absolute; top: -8px; right: -8px; z-index: 10;">
    <span class="notification-count-badge badge" id="notification-count-badge"
        style="
            position: absolute;
            top: 0;
            right: 0;
            background-color: #ff5252;
            color: white;
            font-size: 11px;
            font-weight: 700;
            min-width: 20px;
            height: 20px;
            line-height: 20px;
            padding: 0;
            border-radius: 50%;
            display: <?= ($unreadCount > 0) ? 'flex' : 'none' ?>;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        "
        data-count="<?= $unreadCount ?>">
        <?= min($unreadCount, 99) ?>
    </span>
</span>

<!-- Notification Menu Section in Dropdown (will be inserted into #user-dropdown) -->
<div id="notification-menu-section" style="display: none;">
    <!-- Notification Section Header -->
    <li class="divider" role="separator" style="margin-top: 0.5rem;"></li>

    <li class="header" style="color: var(--gray-500); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.75rem 1rem;">
        <span>🔔 Notifications</span>
        <span style="float: right; cursor: pointer; font-size: 0.65rem; color: var(--primary-color);"
            onclick="Notification.markAllAsRead()">Mark all read</span>
    </li>

    <!-- Notifications List Container -->
    <div id="notification-list-container" style="max-height: 400px; overflow-y: auto; min-width: 320px;">
        <!-- Loading State -->
        <li style="padding: 1rem; text-align: center; color: var(--gray-500);">
            <small><i>Loading notifications...</i></small>
        </li>
    </div>

    <!-- View All Notifications Link -->
    <li class="divider" role="separator"></li>
    <li>
        <a href="/?app=neighborhub&view=public&p=notifications-center"
            style="text-align: center; color: var(--primary-color); font-weight: 600; padding: 0.5rem 1rem !important;">
            <i class="material-icons" style="font-size: 1rem;">arrow_forward</i> View All Notifications
        </a>
    </li>
</div>

<style>
    #notification-list-container li {
        list-style: none;
        padding: 0.75rem 1rem;
        border-bottom: 1px solid var(--gray-200);
        cursor: pointer;
        transition: background-color 150ms ease;
    }

    #notification-list-container li:hover {
        background-color: var(--gray-50);
    }

    #notification-list-container li.unread {
        background-color: rgba(37, 99, 235, 0.03);
        border-left: 3px solid var(--primary-color);
        padding-left: calc(1rem - 3px);
    }

    #notification-list-container .notification-item {
        display: flex;
        gap: 0.75rem;
        align-items: flex-start;
        padding: 0.75rem 1rem;
        cursor: pointer;
        transition: all 150ms ease;
    }

    #notification-list-container .notification-item:hover {
        background-color: var(--gray-50);
    }

    #notification-list-container .notification-item.unread {
        background-color: rgba(37, 99, 235, 0.05);
        border-left: 3px solid var(--primary-color);
        font-weight: 500;
    }

    #notification-list-container .notification-icon {
        min-width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background-color: var(--gray-100);
        font-size: 1rem;
        flex-shrink: 0;
    }

    #notification-list-container .notification-content {
        flex-grow: 1;
        min-width: 0;
    }

    #notification-list-container .notification-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-900);
        margin-bottom: 0.25rem;
        white-space: normal;
        word-wrap: break-word;
    }

    #notification-list-container .notification-message {
        font-size: 0.8rem;
        color: var(--gray-700);
        line-height: 1.4;
        white-space: normal;
        word-wrap: break-word;
        margin-bottom: 0.5rem;
    }

    #notification-list-container .notification-time {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    #notification-list-container .notification-actions {
        display: flex;
        gap: 0.5rem;
        margin-top: 0.5rem;
        justify-content: flex-end;
    }

    #notification-list-container .notification-actions button {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        background: none;
        border: 1px solid var(--gray-300);
        border-radius: 3px;
        cursor: pointer;
        transition: all 150ms ease;
        color: var(--gray-700);
    }

    #notification-list-container .notification-actions button:hover {
        background-color: var(--gray-100);
        color: var(--gray-900);
    }

    #notification-list-container .empty-state {
        padding: 2rem 1rem;
        text-align: center;
        color: var(--gray-500);
    }

    #notification-list-container .empty-state i {
        font-size: 2rem;
        display: block;
        margin-bottom: 0.5rem;
        opacity: 0.5;
    }
</style>

<script>
    /**
     * Notification UI Controller
     */
    const Notification = {
        /**
         * Initialize notification UI and start polling
         */
        init: function() {
            // Initial load
            this.loadNotifications();

            // Start Notification Polling
            if (typeof NotificationPoller !== 'undefined') {
                NotificationPoller.connect();
                NotificationPoller.on('notification', (data) => {
                    console.log('Notification received:', data);
                    this.handleNewNotification(data);
                });
            } else {
                // Fallback to polling every 10 seconds if NotificationPoller unavailable
                console.log('NotificationPoller not available, using manual polling');
                setInterval(() => {
                    this.updateNotificationCount();
                }, 10000);
            }

            // Listen for user dropdown open
            const userDropdown = document.querySelector('.dropdown-trigger.user-badge');
            if (userDropdown) {
                userDropdown.addEventListener('click', () => {
                    setTimeout(() => this.loadNotifications(), 100);
                });
            }
        },

        /**
         * Load notifications list
         */
        loadNotifications: function() {
            const container = document.getElementById('notification-list-container');
            if (!container) return;

            mb.ajax({
                url: '/?api=neighborhub&action=get_notifications',
                type: 'POST',
                data: {
                    status: 'unread',
                    limit: 5
                },
                success: (response) => {
                    if (response.success && response.data) {
                        this.renderNotifications(response.data, container);
                    } else {
                        container.innerHTML = this.getEmptyTemplate();
                    }
                },
                error: (error) => {
                    console.error('Failed to load notifications:', error);
                    container.innerHTML = '<li style="padding: 1rem; text-align: center; color: red;"><small>Error loading notifications</small></li>';
                }
            });
        },

        /**
         * Render notifications list
         */
        renderNotifications: function(notifications, container) {
            if (!notifications || notifications.length === 0) {
                container.innerHTML = this.getEmptyTemplate();
                return;
            }

            let html = '';
            notifications.forEach((notif) => {
                const icon = notif.icon || 'notifications';
                const time = this.formatTime(notif.created_at);

                html += `
                <div class="notification-item ${notif.status === 'unread' ? 'unread' : ''}" 
                     data-notification-id="${notif.id}"
                     onclick="Notification.handleNotificationClick(${notif.id}, '${notif.action_url || ''}')">
                    
                    <div class="notification-icon">
                        <i class="material-icons">${this.getIconForType(notif.notification_type)}</i>
                    </div>
                    
                    <div class="notification-content">
                        <div class="notification-title">${this.escapeHtml(notif.title)}</div>
                        <div class="notification-message">${this.escapeHtml(notif.message)}</div>
                        <div class="notification-time">${time}</div>
                    </div>
                    
                    <div class="notification-actions" style="position: absolute; right: 1rem; top: 0.75rem;">
                        ${notif.status === 'unread' ? `
                            <button onclick="event.stopPropagation(); Notification.markAsRead(${notif.id})" 
                                    title="Mark as read">✓</button>
                        ` : ''}
                        <button onclick="event.stopPropagation(); Notification.dismiss(${notif.id})" 
                                title="Dismiss">✕</button>
                    </div>
                </div>
            `;
            });

            container.innerHTML = html;
        },

        /**
         * Get icon for notification type
         */
        getIconForType: function(type) {
            const iconMap = {
                'scheduled_order_placed': 'schedule',
                'scheduled_order_accepted': 'check_circle',
                'scheduled_order_rejected': 'cancel',
                'order_ready': 'package',
                'order_status_update': 'info',
                'merchant_online': 'store',
                'menu_item_unavailable': 'warning',
                'default': 'notifications'
            };
            return iconMap[type] || iconMap['default'];
        },

        /**
         * Handle notification click - navigate to action URL and mark as read
         */
        handleNotificationClick: function(notificationId, actionUrl) {
            this.markAsRead(notificationId);
            if (actionUrl) {
                window.location.href = actionUrl;
            }
        },

        /**
         * Mark single notification as read
         */
        markAsRead: function(notificationId) {
            mb.ajax({
                url: '/?api=neighborhub&action=mark_notification_read',
                type: 'POST',
                data: {
                    notification_id: notificationId
                },
                success: (response) => {
                    if (response.success) {
                        // Update UI
                        const item = document.querySelector(`[data-notification-id="${notificationId}"]`);
                        if (item) {
                            item.classList.remove('unread');
                        }
                        this.updateNotificationCount();
                    }
                },
                error: (error) => console.error('Failed to mark notification as read:', error)
            });
        },

        /**
         * Mark all notifications as read
         */
        markAllAsRead: function() {
            mb.ajax({
                url: '/?api=neighborhub&action=mark_all_notifications_read',
                type: 'POST',
                success: (response) => {
                    if (response.success) {
                        this.loadNotifications();
                        this.updateNotificationCount();
                    }
                },
                error: (error) => console.error('Failed to mark all notifications as read:', error)
            });
        },

        /**
         * Dismiss a notification
         */
        dismiss: function(notificationId) {
            mb.ajax({
                url: '/?api=neighborhub&action=dismiss_notification',
                type: 'POST',
                data: {
                    notification_id: notificationId
                },
                success: (response) => {
                    if (response.success) {
                        // Remove from UI
                        const item = document.querySelector(`[data-notification-id="${notificationId}"]`);
                        if (item) {
                            item.style.opacity = '0.5';
                            setTimeout(() => item.remove(), 200);
                        }
                        this.updateNotificationCount();
                    }
                },
                error: (error) => console.error('Failed to dismiss notification:', error)
            });
        },

        /**
         * Update notification count badge
         */
        updateNotificationCount: function() {
            if (mb.user) {
                mb.ajax({
                    url: '/?api=neighborhub&action=get_unread_notification_count',
                    type: 'POST',
                    success: (response) => {
                        if (response.success) {
                            const badge = document.getElementById('notification-count-badge');
                            if (badge) {
                                const count = response.unread_count || 0;
                                badge.textContent = Math.min(count, 99);
                                badge.style.display = count > 0 ? 'flex' : 'none';
                                badge.setAttribute('data-count', count);
                            }
                        }
                    }
                });
            }
        },

        /**
         * Handle new notification from WebSocket
         */
        handleNewNotification: function(data) {
            this.updateNotificationCount();
            this.loadNotifications();

            // Show toast notification
            if (typeof M !== 'undefined' && M.toast) {
                M.toast({
                    html: `<span>${data.title}</span>`,
                    classes: 'notification-toast',
                    displayLength: 4000
                });
            }
        },

        /**
         * Format time relative to now
         */
        formatTime: function(timestamp) {
            const now = new Date();
            const date = new Date(timestamp);
            const diff = now - date;

            const minutes = Math.floor(diff / 60000);
            const hours = Math.floor(diff / 3600000);
            const days = Math.floor(diff / 86400000);

            if (minutes < 1) return 'just now';
            if (minutes < 60) return `${minutes}m ago`;
            if (hours < 24) return `${hours}h ago`;
            if (days < 7) return `${days}d ago`;

            return date.toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric'
            });
        },

        /**
         * Escape HTML special characters
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        /**
         * Get empty state template
         */
        getEmptyTemplate: function() {
            return `
            <div class="empty-state">
                <i class="material-icons">notifications_none</i>
                <p style="margin: 0.5rem 0;">No new notifications</p>
            </div>
        `;
        }
    };

    // Initialize on document ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => Notification.init());
    } else {
        Notification.init();
    }
</script>
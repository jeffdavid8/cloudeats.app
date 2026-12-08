<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Notifications Center Page
 * 
 * Full notification management interface with:
 * - Filter by status (all, unread, read, dismissed)
 * - Pagination
 * - Bulk actions
 * - Real-time updates via WebSocket
 */
?>

<div class="notifications-center-container" style="padding: 2rem 0;">
    <div class="container">
        <!-- Page Header -->
        <div style="margin-bottom: 2rem;">
            <h1 style="margin: 0 0 0.5rem 0; display: flex; align-items: center; gap: 1rem;">
                <i class="material-icons" style="font-size: 2.5rem;">notifications</i>
                <span>Notifications</span>
            </h1>
            <p style="color: var(--gray-600); margin: 0;">Manage all your notifications in one place</p>
        </div>

        <!-- Filter Bar -->
        <div style="display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; align-items: center;">
            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <button class="notification-filter-btn active" data-filter="all" onclick="NotificationCenter.filterByStatus('all')">
                    All
                </button>
                <button class="notification-filter-btn" data-filter="unread" onclick="NotificationCenter.filterByStatus('unread')">
                    <span class="unread-count">0</span> Unread
                </button>
                <button class="notification-filter-btn" data-filter="read" onclick="NotificationCenter.filterByStatus('read')">
                    Read
                </button>
                <button class="notification-filter-btn" data-filter="dismissed" onclick="NotificationCenter.filterByStatus('dismissed')">
                    Dismissed
                </button>
            </div>

            <div style="flex-grow: 1;"></div>

            <div style="display: flex; gap: 0.5rem;">
                <button class="btn btn-flat waves-effect" onclick="NotificationCenter.markAllAsRead()">
                    <i class="material-icons left">done_all</i>Mark All Read
                </button>
                <button class="btn btn-flat waves-effect red-text" onclick="NotificationCenter.deleteAllDismissed()">
                    <i class="material-icons left">delete</i>Clear Dismissed
                </button>
            </div>
        </div>

        <!-- Notifications List -->
        <div id="notifications-list" style="display: grid; gap: 1rem;">
            <!-- Loading State -->
            <div style="text-align: center; padding: 3rem 1rem; color: var(--gray-500);">
                <i class="material-icons" style="font-size: 3rem; display: block; margin-bottom: 1rem; opacity: 0.5;">hourglass_empty</i>
                <p>Loading notifications...</p>
            </div>
        </div>

        <!-- Pagination -->
        <div id="pagination-controls" style="display: flex; justify-content: center; align-items: center; gap: 1rem; margin-top: 2rem; display: none;">
            <button class="btn-floating btn-flat" onclick="NotificationCenter.previousPage()">
                <i class="material-icons">chevron_left</i>
            </button>
            <span id="pagination-info" style="min-width: 150px; text-align: center; color: var(--gray-700);">
                Page 1 of 1
            </span>
            <button class="btn-floating btn-flat" onclick="NotificationCenter.nextPage()">
                <i class="material-icons">chevron_right</i>
            </button>
        </div>
    </div>
</div>

<style>
    .notifications-center-container {
        /* background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); */
        min-height: 100vh;
        padding-top: 2rem;
    }

    .notification-filter-btn {
        padding: 0.5rem 1rem;
        /* background-color: white; */
        border: 2px solid var(--gray-300);
        border-radius: 20px;
        cursor: pointer;
        transition: all 150ms ease;
        font-weight: 500;
        /*color: var(--gray-700); */
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .notification-filter-btn:hover {
        border-color: var(--primary-color);
        color: var(--primary-color);
    }

    .notification-filter-btn.active {
        background-color: var(--primary-color);
        border-color: var(--primary-color);
        color: white;
    }

    .notification-filter-btn .unread-count {
        display: inline-block;
        min-width: 20px;
        height: 20px;
        line-height: 20px;
        text-align: center;
        background-color: rgba(255, 82, 82, 0.9);
        color: white;
        border-radius: 50%;
        font-size: 0.75rem;
        font-weight: 700;
    }

    .notification-card {
        background: white;
        border-radius: 8px;
        padding: 1.5rem;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        transition: all 150ms ease;
        display: grid;
        grid-template-columns: auto 1fr auto;
        gap: 1rem;
        align-items: flex-start;
    }

    .notification-card:hover {
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        transform: translateY(-2px);
    }

    .notification-card.unread {
        background-color: rgba(37, 99, 235, 0.03);
        border-left: 4px solid var(--primary-color);
    }

    .notification-card-icon {
        min-width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background-color: var(--gray-100);
        font-size: 1.5rem;
        color: var(--primary-color);
    }

    .notification-card-content {
        min-width: 0;
    }

    .notification-card-title {
        font-size: 1rem;
        font-weight: 600;
        color: var(--gray-900);
        margin: 0 0 0.5rem 0;
    }

    .notification-card-message {
        font-size: 0.95rem;
        color: var(--gray-700);
        line-height: 1.5;
        margin: 0 0 0.75rem 0;
    }

    .notification-card-metadata {
        display: flex;
        gap: 1rem;
        font-size: 0.85rem;
        color: var(--gray-500);
        flex-wrap: wrap;
    }

    .notification-card-metadata span {
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }

    .notification-card-actions {
        display: flex;
        gap: 0.5rem;
        justify-self: flex-end;
        align-self: center;
    }

    .notification-card-actions button {
        padding: 0.5rem;
        background: none;
        border: 1px solid var(--gray-300);
        border-radius: 4px;
        cursor: pointer;
        color: var(--gray-600);
        transition: all 150ms ease;
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 36px;
        height: 36px;
    }

    .notification-card-actions button:hover {
        background-color: var(--gray-100);
        color: var(--gray-900);
        border-color: var(--gray-500);
    }

    .notification-card-actions button.danger:hover {
        background-color: rgba(255, 82, 82, 0.1);
        color: #ff5252;
        border-color: #ff5252;
    }

    .empty-state-container {
        text-align: center;
        padding: 4rem 2rem;
        color: var(--gray-500);
    }

    .empty-state-container i {
        font-size: 4rem;
        display: block;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    .empty-state-container p {
        font-size: 1.1rem;
        margin: 0;
    }
</style>

<script>
    /**
     * Notification Center Controller
     */
    const NotificationCenter = {
        currentFilter: 'all',
        currentPage: 1,
        limit: 10,
        totalNotifications: 0,
        totalPages: 1,

        /**
         * Initialize notification center
         */
        init: function() {
            console.log('Initializing NotificationCenter');
            this.loadNotifications();

            // Setup Notification Polling listener for real-time updates
            if (typeof NotificationPoller !== 'undefined') {
                NotificationPoller.connect();
                NotificationPoller.on('notification', (data) => {
                    console.log('Notification received in center:', data);
                    this.loadNotifications();
                });
            } else {
                // Fallback: poll every 15 seconds
                setInterval(() => this.loadNotifications(), 15000);
            }
        },

        /**
         * Load notifications
         */
        loadNotifications: function() {
            const listContainer = document.getElementById('notifications-list');
            if (!listContainer) return;

            mb.ajax({
                url: '/?api=neighborhub&action=get_notifications',
                type: 'POST',
                data: {
                    status: this.currentFilter,
                    limit: this.limit,
                    offset: (this.currentPage - 1) * this.limit
                },
                success: (response) => {
                    if (response.success && response.data) {
                        this.renderNotifications(response.data);

                        // Update unread count in filter button
                        if (this.currentFilter === 'all') {
                            this.updateUnreadCount();
                        }
                    } else {
                        this.renderEmpty();
                    }
                },
                error: (error) => {
                    console.error('Failed to load notifications:', error);
                    listContainer.innerHTML = '<div class="empty-state-container"><p>Error loading notifications</p></div>';
                }
            });
        },

        /**
         * Update unread count in filter button
         */
        updateUnreadCount: function() {
            if (mb.user) {
                mb.ajax({
                    url: '/?api=neighborhub&action=get_unread_notification_count',
                    type: 'POST',
                    success: (response) => {
                        if (response.success) {
                            const countSpan = document.querySelector('.notification-filter-btn[data-filter="unread"] .unread-count');
                            if (countSpan) {
                                countSpan.textContent = response.unread_count || 0;
                            }
                        }
                    }
                });
            }
        },

        /**
         * Render notifications
         */
        renderNotifications: function(notifications) {
            const container = document.getElementById('notifications-list');
            if (!container) return;

            if (!notifications || notifications.length === 0) {
                this.renderEmpty();
                return;
            }

            let html = '';
            notifications.forEach((notif) => {
                const icon = this.getIconForType(notif.notification_type);
                const time = this.formatDateTime(notif.created_at);
                const priorityClass = this.getPriorityClass(notif.priority);

                html += `
                <div class="notification-card ${notif.status === 'unread' ? 'unread' : ''}" data-notification-id="${notif.id}">
                    <div class="notification-card-icon" style="color: ${this.getColorForPriority(notif.priority)};">
                        <i class="material-icons">${icon}</i>
                    </div>

                    <div class="notification-card-content">
                        <div class="notification-card-title">${this.escapeHtml(notif.title)}</div>
                        <div class="notification-card-message">${this.escapeHtml(notif.message)}</div>
                        <div class="notification-card-metadata">
                            <span>
                                <i class="material-icons" style="font-size: 0.95rem;">schedule</i>
                                ${time}
                            </span>
                            <span style="text-transform: capitalize; padding: 0.25rem 0.5rem; background-color: var(--gray-100); border-radius: 3px;">
                                ${notif.status}
                            </span>
                            ${notif.priority !== 'normal' ? `
                                <span style="text-transform: capitalize; color: ${this.getColorForPriority(notif.priority)};">
                                    <i class="material-icons" style="font-size: 0.95rem;">flag</i>
                                    ${notif.priority}
                                </span>
                            ` : ''}
                        </div>
                    </div>

                    <div class="notification-card-actions">
                        ${notif.status === 'unread' ? `
                            <button onclick="NotificationCenter.markAsRead(${notif.id})" 
                                    title="Mark as read">
                                <i class="material-icons">done</i>
                            </button>
                        ` : ''}
                        ${notif.action_url ? `
                            <button onclick="window.location.href = '${notif.action_url}'" 
                                    title="Open">
                                <i class="material-icons">arrow_forward</i>
                            </button>
                        ` : ''}
                        ${notif.status !== 'dismissed' ? `
                            <button onclick="NotificationCenter.dismiss(${notif.id})" 
                                    title="Dismiss">
                                <i class="material-icons">close</i>
                            </button>
                        ` : ''}
                        <button class="danger" onclick="NotificationCenter.delete(${notif.id})" 
                                title="Delete permanently">
                            <i class="material-icons">delete</i>
                        </button>
                    </div>
                </div>
            `;
            });

            container.innerHTML = html;
            this.updatePaginationControls(notifications.length);
        },

        /**
         * Render empty state
         */
        renderEmpty: function() {
            const container = document.getElementById('notifications-list');
            if (!container) return;

            container.innerHTML = `
            <div class="empty-state-container">
                <i class="material-icons">notifications_none</i>
                <p>No notifications ${this.currentFilter !== 'all' ? 'with this filter' : ''}</p>
            </div>
        `;
        },

        /**
         * Filter by status
         */
        filterByStatus: function(status) {
            this.currentFilter = status;
            this.currentPage = 1;

            // Update active button
            document.querySelectorAll('.notification-filter-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            document.querySelector(`.notification-filter-btn[data-filter="${status}"]`).classList.add('active');

            this.loadNotifications();
        },

        /**
         * Mark notification as read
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
                        this.loadNotifications();
                    }
                }
            });
        },

        /**
         * Mark all as read
         */
        markAllAsRead: function() {
            if (!confirm('Mark all notifications as read?')) return;

            mb.ajax({
                url: '/?api=neighborhub&action=mark_all_notifications_read',
                type: 'POST',
                success: (response) => {
                    if (response.success) {
                        this.loadNotifications();
                    }
                }
            });
        },

        /**
         * Dismiss notification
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
                        this.loadNotifications();
                    }
                }
            });
        },

        /**
         * Delete notification permanently
         */
        delete: function(notificationId) {
            if (!confirm('Delete this notification permanently?')) return;

            mb.ajax({
                url: '/?api=neighborhub&action=delete_notification',
                type: 'POST',
                data: {
                    notification_id: notificationId
                },
                success: (response) => {
                    if (response.success) {
                        this.loadNotifications();
                    }
                }
            });
        },

        /**
         * Delete all dismissed notifications
         */
        deleteAllDismissed: function() {
            if (!confirm('Delete all dismissed notifications permanently?')) return;

            mb.ajax({
                url: '/?api=neighborhub&action=delete_all_dismissed_notifications',
                type: 'POST',
                success: (response) => {
                    if (response.success) {
                        this.loadNotifications();
                    }
                }
            });
        },

        /**
         * Next page
         */
        nextPage: function() {
            if (this.currentPage < this.totalPages) {
                this.currentPage++;
                this.loadNotifications();
            }
        },

        /**
         * Previous page
         */
        previousPage: function() {
            if (this.currentPage > 1) {
                this.currentPage--;
                this.loadNotifications();
            }
        },

        /**
         * Update pagination controls
         */
        updatePaginationControls: function(itemCount) {
            // For now, simple pagination based on limit
            // Can be enhanced with actual total count from API
            const controls = document.getElementById('pagination-controls');
            const info = document.getElementById('pagination-info');

            if (controls && info) {
                if (itemCount >= this.limit) {
                    controls.style.display = 'flex';
                    info.textContent = `Page ${this.currentPage}`;
                } else if (this.currentPage > 1) {
                    controls.style.display = 'flex';
                    info.textContent = `Page ${this.currentPage}`;
                } else {
                    controls.style.display = 'none';
                }
            }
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
                'menu_item_unavailable': 'warning'
            };
            return iconMap[type] || 'notifications';
        },

        /**
         * Get priority class
         */
        getPriorityClass: function(priority) {
            const classMap = {
                'urgent': 'priority-urgent',
                'high': 'priority-high',
                'normal': 'priority-normal',
                'low': 'priority-low'
            };
            return classMap[priority] || 'priority-normal';
        },

        /**
         * Get color for priority
         */
        getColorForPriority: function(priority) {
            const colorMap = {
                'urgent': '#ff5252',
                'high': '#ff9800',
                'normal': '#2196F3',
                'low': '#4CAF50'
            };
            return colorMap[priority] || '#2196F3';
        },

        /**
         * Format date/time
         */
        formatDateTime: function(timestamp) {
            const date = new Date(timestamp);
            const now = new Date();
            const diff = now - date;

            // Relative time for recent notifications
            const minutes = Math.floor(diff / 60000);
            const hours = Math.floor(diff / 3600000);
            const days = Math.floor(diff / 86400000);

            if (minutes < 1) return 'just now';
            if (minutes < 60) return `${minutes}m ago`;
            if (hours < 24) return `${hours}h ago`;
            if (days < 7) return `${days}d ago`;

            // Format older dates
            return date.toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        },

        /**
         * Escape HTML
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    // Initialize on document ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => NotificationCenter.init());
    } else {
        NotificationCenter.init();
    }
</script>
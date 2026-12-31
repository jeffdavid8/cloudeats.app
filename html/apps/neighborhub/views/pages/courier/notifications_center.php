<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Courier Notifications Center Page
 * 
 * Full notification management interface for couriers with:
 * - Filter by status (all, unread, read, dismissed)
 * - Pagination
 * - Bulk actions
 * - Real-time updates via polling system
 */
$courier_id = get_var('courier_id', $_SESSION['user']['courier_id'] ?? 0);
$courier = $this->get('courier');
?>

<div class="notifications-center-container" style="padding: 2rem 0;">
    <div class="container">
        <!-- Page Header -->
        <div style="margin-bottom: 2rem;">
            <h1 style="margin: 0 0 0.5rem 0; display: flex; align-items: center; gap: 1rem;">
                <i class="material-icons" style="font-size: 2.5rem;">notifications</i>
                <span>Courier Notifications</span>
            </h1>
            <p style="color: var(--gray-600); margin: 0;">Manage all your delivery notifications</p>
        </div>

        <!-- Filter Bar -->
        <div style="display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; align-items: center;">
            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <button class="notification-filter-btn active" data-filter="all" onclick="CourierNotificationCenter.filterByStatus('all')">
                    All
                </button>
                <button class="notification-filter-btn" data-filter="unread" onclick="CourierNotificationCenter.filterByStatus('unread')">
                    <span class="unread-count">0</span> Unread
                </button>
                <button class="notification-filter-btn" data-filter="read" onclick="CourierNotificationCenter.filterByStatus('read')">
                    Read
                </button>
                <button class="notification-filter-btn" data-filter="dismissed" onclick="CourierNotificationCenter.filterByStatus('dismissed')">
                    Dismissed
                </button>
            </div>

            <div style="flex-grow: 1;"></div>

            <div style="display: flex; gap: 0.5rem;">
                <button class="btn btn-flat waves-effect" onclick="CourierNotificationCenter.markAllAsRead()">
                    <i class="material-icons left">done_all</i>Mark All Read
                </button>
                <button class="btn btn-flat waves-effect red-text" onclick="CourierNotificationCenter.deleteAllDismissed()">
                    <i class="material-icons left">delete</i>Clear Dismissed
                </button>
            </div>
        </div>

        <!-- Top Pagination -->
        <div id="pagination-controls-top" style="display: none; justify-content: center; align-items: center; gap: 1rem; margin-bottom: 2rem;">
            <button class="btn-floating btn-flat" onclick="CourierNotificationCenter.previousPage()">
                <i class="material-icons">chevron_left</i>
            </button>
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <div style="min-width: 100px; max-width: 100px;">
                    <select id="page-selector-top" onchange="CourierNotificationCenter.goToPage(parseInt(this.value))">
                        <option value="1">Page 1</option>
                    </select>
                </div>
                <span id="pagination-info-top" style="min-width: 100px; text-align: center; color: var(--gray-700); white-space: nowrap;">
                    of 1
                </span>
            </div>
            <button class="btn-floating btn-flat" onclick="CourierNotificationCenter.nextPage()">
                <i class="material-icons">chevron_right</i>
            </button>
        </div>

        <!-- Notifications List -->
        <div id="notifications-list" style="display: grid; gap: 1rem;">
            <!-- Loading State -->
            <div style="text-align: center; padding: 3rem 1rem; color: var(--gray-500);">
                <i class="material-icons" style="font-size: 3rem; display: block; margin-bottom: 1rem; opacity: 0.5;">hourglass_empty</i>
                <p>Loading notifications...</p>
            </div>
        </div>

        <!-- Bottom Pagination -->
        <div id="pagination-controls" style="display: none; justify-content: center; align-items: center; gap: 1rem; margin-top: 2rem;">
            <button class="btn-floating btn-flat" onclick="CourierNotificationCenter.previousPage()">
                <i class="material-icons">chevron_left</i>
            </button>
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <div style="min-width: 100px; max-width: 100px;">
                <select id="page-selector" onchange="CourierNotificationCenter.goToPage(parseInt(this.value))">
                    <option value="1">Page 1</option>
                </select>
                </div>
                <span id="pagination-info" style="min-width: 100px; text-align: center; color: var(--gray-700); white-space: nowrap;">
                    of 1
                </span>
            </div>
            <button class="btn-floating btn-flat" onclick="CourierNotificationCenter.nextPage()">
                <i class="material-icons">chevron_right</i>
            </button>
        </div>
    </div>
</div>

<style>
    .notifications-center-container {
        min-height: 100vh;
        padding-top: 2rem;
    }

    .notification-filter-btn {
        padding: 0.5rem 1rem;
        border: 2px solid var(--gray-300);
        border-radius: 20px;
        cursor: pointer;
        transition: all 150ms ease;
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .notification-filter-btn:hover {
        border-color: var(--primary-color);
        background-color: var(--gray-100);
    }

    .notification-filter-btn.active {
        background-color: var(--primary-color);
        color: white;
        border-color: var(--primary-color);
    }

    .notification-card {
        display: flex;
        gap: 1rem;
        padding: 1.5rem;
        background-color: white;
        border-radius: 8px;
        border-left: 4px solid var(--gray-200);
        transition: all 150ms ease;
        cursor: default;
    }

    .notification-card:hover {
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        border-left-color: var(--primary-color);
    }

    .notification-card.unread {
        background-color: rgba(33, 150, 243, 0.05);
        border-left-color: var(--primary-color);
    }

    .notification-card-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 48px;
        width: 48px;
        height: 48px;
        background-color: var(--gray-100);
        border-radius: 50%;
        font-size: 1.5rem;
    }

    .notification-card-content {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .notification-card-title {
        font-weight: 600;
        color: var(--gray-900);
        font-size: 1rem;
    }

    .notification-card-message {
        color: var(--gray-600);
        font-size: 0.95rem;
        line-height: 1.4;
    }

    .notification-card-metadata {
        display: flex;
        gap: 0.75rem;
        font-size: 0.85rem;
        color: var(--gray-500);
        flex-wrap: wrap;
        align-items: center;
    }

    .notification-card-metadata span {
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }

    .notification-card-actions {
        display: flex;
        gap: 0.5rem;
        align-items: center;
        justify-content: flex-end;
    }

    .notification-card-actions button {
        background: none;
        border: none;
        cursor: pointer;
        color: var(--gray-500);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0.5rem;
        border-radius: 4px;
        transition: all 150ms ease;
    }

    .notification-card-actions button:hover {
        background-color: var(--gray-100);
        color: var(--primary-color);
    }

    .notification-card-actions button i {
        font-size: 1.25rem;
    }

    .empty-state-container {
        text-align: center;
        padding: 3rem 1rem;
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

    .btn-flat {
        background-color: white;
        border: 1px solid var(--gray-300);
        color: var(--gray-700);
        padding: 0.5rem 1rem;
        border-radius: 4px;
        cursor: pointer;
        transition: all 150ms ease;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }

    .btn-flat:hover {
        background-color: var(--gray-100);
        border-color: var(--gray-400);
    }

    .btn-flat i {
        font-size: 1.25rem;
    }

    .btn-floating {
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        cursor: pointer;
        transition: all 150ms ease;
        background-color: white;
        border: 1px solid var(--gray-300);
    }

    .btn-floating:hover {
        background-color: var(--gray-100);
    }

    .red-text {
        color: #ff5252;
    }

    /* Loading indicator on notification card */
    .notification-card-loader {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: rgba(255, 255, 255, 0.9);
        border-radius: 4px;
        z-index: 10;
    }

    .notification-loader-spinner {
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        color: var(--primary-color);
        animation: spin 1.5s linear infinite;
    }

    .notification-loader-spinner i {
        font-size: 2rem;
    }

    @keyframes spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    /* Page selector dropdown styling */
    #page-selector-top,
    #page-selector {
        padding: 0.5rem 0.75rem;
        border-radius: 4px;
        border: 1px solid var(--gray-300);
        cursor: pointer;
        min-width: 120px;
        font-size: 14px;
        font-family: inherit;
        transition: all 150ms ease;
    }

    /* Day Mode - Light */
    .dayMode #page-selector-top,
    .dayMode #page-selector {
        background-color: white;
        color: #000;
        border-color: #ccc;
    }

    .dayMode #page-selector-top:hover,
    .dayMode #page-selector:hover {
        border-color: var(--primary-color);
        background-color: #f9f9f9;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .dayMode #page-selector-top:focus,
    .dayMode #page-selector:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
    }

    .dayMode #page-selector-top option,
    .dayMode #page-selector option {
        background-color: white;
        color: #000;
        padding: 0.5rem;
    }

    /* Night Mode - Dark */
    .nightMode #page-selector-top,
    .nightMode #page-selector {
        background-color: #2a2a2a;
        color: #e0e0e0;
        border-color: #444;
    }

    .nightMode #page-selector-top:hover,
    .nightMode #page-selector:hover {
        border-color: var(--primary-color);
        background-color: #333;
        box-shadow: 0 2px 4px rgba(255, 255, 255, 0.05);
    }

    .nightMode #page-selector-top:focus,
    .nightMode #page-selector:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.25);
    }

    .nightMode #page-selector-top option,
    .nightMode #page-selector option {
        background-color: #2a2a2a;
        color: #e0e0e0;
        padding: 0.5rem;
    }

    /* Mobile/Small Screen: Move actions to next row */
    @media (max-width: 768px) {
        .notification-card {
            flex-wrap: wrap;
        }

        .notification-card-actions {
            width: 100%;
            justify-content: flex-start;
            margin-top: 0.5rem;
            padding-top: 0.75rem;
            border-top: 1px solid var(--gray-300);
            order: 3;
        }
    }
</style>

<script>
    /**
     * Courier Notification Center Controller
     */
    const CourierNotificationCenter = {
        currentFilter: 'all',
        currentPage: 1,
        limit: 10,
        totalNotifications: 0,
        totalPages: 1,
        courierId: <?php echo intval($courier_id); ?>,

        /**
         * Initialize courier notification center
         */
        init: function() {
            //console.log('Initializing CourierNotificationCenter with courier_id:', this.courierId);

            this.loadNotifications();

            // Listen to SystemStatePoller for real-time courier notification updates
            if (window.systemStatePoller) {
                console.log('[Neighborhub] CourierNotificationCenter: Listening to SystemStatePoller');
                // Store reference to this controller for polling callback
                window.systemStatePoller.courierNotificationCenterController = this;
            }
        },

        /**
         * Handle new notification from polling system
         * Called by SystemStatePoller when new courier notification detected
         */
        onPolledNotification: function(notification) {
            console.log('[Neighborhub] CourierNotificationCenter: Received polled notification:', notification);

            // Only auto-add if viewing "All" filter to avoid confusing pagination
            if (this.currentFilter !== 'all') {
                console.log('[Neighborhub] CourierNotificationCenter: Skipping - filter is not "all"');
                return;
            }

            // Don't add if already on this page (avoid duplicates)
            if (this.currentPage !== 1) {
                console.log('[Neighborhub] CourierNotificationCenter: Skipping - not on first page');
                return;
            }

            console.log('[Neighborhub] CourierNotificationCenter: Adding polled notification to top of list');
            this.prependNotification(notification);
        },

        /**
         * Prepend a new notification to the top of the list (from polling)
         */
        prependNotification: function(notification) {
            const container = document.getElementById('notifications-list');
            if (!container) return;

            const icon = this.getIconForType(notification.notification_type);
            const time = this.formatDateTime(notification.created_at);
            const notifHtml = `
                <div class="notification-card ${notification.status === 'unread' ? 'unread' : ''}" data-notification-id="${notification.id}">
                    <div class="notification-card-icon" style="color: ${this.getColorForPriority(notification.priority)};">
                        <i class="material-icons">${icon}</i>
                    </div>

                    <div class="notification-card-content">
                        <div class="notification-card-title">${this.escapeHtml(notification.title)}</div>
                        <div class="notification-card-message">${this.escapeHtml(notification.message)}</div>
                        <div class="notification-card-metadata">
                            <span>
                                <i class="material-icons" style="font-size: 0.95rem;">schedule</i>
                                ${time}
                            </span>
                            <span style="text-transform: capitalize; padding: 0.25rem 0.5rem; background-color: var(--gray-100); border-radius: 3px;">
                                ${notification.status}
                            </span>
                            ${notification.priority !== 'normal' ? `
                                <span style="text-transform: capitalize; color: ${this.getColorForPriority(notification.priority)};">
                                    <i class="material-icons" style="font-size: 0.95rem;">flag</i>
                                    ${notification.priority}
                                </span>
                            ` : ''}
                        </div>
                    </div>

                    <div class="notification-card-actions">
                        ${notification.status === 'unread' ? `
                            <button onclick="CourierNotificationCenter.markAsRead(${notification.id})" 
                                    title="Mark as read">
                                <i class="material-icons">done</i>
                            </button>
                        ` : ''}
                        ${notification.action_url ? `
                            <button onclick="window.location.href = '${notification.action_url}'" 
                                    title="Open">
                                <i class="material-icons">arrow_forward</i>
                            </button>
                        ` : ''}
                        <button onclick="CourierNotificationCenter.dismiss(${notification.id})" 
                                title="Dismiss">
                            <i class="material-icons">close</i>
                        </button>
                        <button onclick="CourierNotificationCenter.delete(${notification.id})" 
                                title="Delete">
                            <i class="material-icons">delete</i>
                        </button>
                    </div>
                </div>
            `;

            // Insert at beginning of list
            const firstChild = container.firstChild;
            if (firstChild) {
                container.insertBefore(this.htmlToElement(notifHtml), firstChild);
            } else {
                container.innerHTML = notifHtml;
            }

            // Update unread count
            if (notification.status === 'unread') {
                this.updateUnreadCount();
            }
        },

        /**
         * Helper to convert HTML string to element
         */
        htmlToElement: function(html) {
            const temp = document.createElement('div');
            temp.innerHTML = html.trim();
            return temp.firstChild;
        },

        /**
         * Load courier notifications
         */
        loadNotifications: function() {
            const listContainer = document.getElementById('notifications-list');
            if (!listContainer) return;

            const ajaxData = {
                user_type: 'courier',
                courier_id: this.courierId,
                status: this.currentFilter,
                limit: this.limit,
                offset: (this.currentPage - 1) * this.limit
            };
            console.log('Courier NotificationCenter.loadNotifications: Sending data:', ajaxData);

            loading(4);

            mb.ajax({
                url: '/?api=neighborhub&action=get_notifications',
                type: 'POST',
                data: JSON.stringify(ajaxData),
                success: (response) => {
                    loading(0);
                    if (response.success && response.data) {
                        // Update pagination with total count from API BEFORE rendering
                        if (response.total_count !== undefined) {
                            this.totalNotifications = response.total_count;
                            this.totalPages = Math.ceil(this.totalNotifications / this.limit);
                        }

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
                    console.error('Failed to load courier notifications:', error);
                    listContainer.innerHTML = '<div class="empty-state-container"><p>Error loading notifications</p></div>';
                },
                complete: () => function() {
                    loading(0);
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
                    data: {
                        user_type: 'courier',
                        courier_id: this.courierId
                    },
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
            const listContainer = document.getElementById('notifications-list');
            if (!listContainer) return;

            if (!notifications || notifications.length === 0) {
                this.renderEmpty();
                return;
            }

            const notificationIds = notifications.map(n => n.id);
            listContainer.innerHTML = notifications.map(notification => `
                <div class="notification-card ${notification.status === 'unread' ? 'unread' : ''}" data-notification-id="${notification.id}">
                    <div class="notification-card-icon" style="color: ${this.getColorForPriority(notification.priority)};">
                        <i class="material-icons">${this.getIconForType(notification.notification_type)}</i>
                    </div>

                    <div class="notification-card-content">
                        <div class="notification-card-title">${this.escapeHtml(notification.title)}</div>
                        <div class="notification-card-message">${this.escapeHtml(notification.message)}</div>
                        <div class="notification-card-metadata">
                            <span>
                                <i class="material-icons" style="font-size: 0.95rem;">schedule</i>
                                ${this.formatDateTime(notification.created_at)}
                            </span>
                            <span style="text-transform: capitalize; padding: 0.25rem 0.5rem; background-color: var(--gray-100); border-radius: 3px;">
                                ${notification.status}
                            </span>
                            ${notification.priority !== 'normal' ? `
                                <span style="text-transform: capitalize; color: ${this.getColorForPriority(notification.priority)};">
                                    <i class="material-icons" style="font-size: 0.95rem;">flag</i>
                                    ${notification.priority}
                                </span>
                            ` : ''}
                        </div>
                    </div>

                    <div class="notification-card-actions">
                        ${notification.status === 'unread' ? `
                            <button onclick="CourierNotificationCenter.markAsRead(${notification.id})" 
                                    title="Mark as read">
                                <i class="material-icons">done</i>
                            </button>
                        ` : ''}
                        ${notification.action_url ? `
                            <button onclick="window.location.href = '${notification.action_url}'" 
                                    title="Open">
                                <i class="material-icons">arrow_forward</i>
                            </button>
                        ` : ''}
                        <button onclick="CourierNotificationCenter.dismiss(${notification.id})" 
                                title="Dismiss">
                            <i class="material-icons">close</i>
                        </button>
                        <button onclick="CourierNotificationCenter.delete(${notification.id})" 
                                title="Delete">
                            <i class="material-icons">delete</i>
                        </button>
                    </div>
                </div>
            `).join('');

            // Sync polling system with rendered notifications to prevent duplicate prepends
            if (window.systemStatePoller) {
                // Track ALL currently visible notification IDs to prevent polling from treating them as "new"
                window.systemStatePoller.lastCourierNotificationIds = notificationIds;
            }

            // Update pagination
            this.updatePaginationControls(notifications.length);
        },

        /**
         * Render empty state
         */
        renderEmpty: function() {
            const listContainer = document.getElementById('notifications-list');
            if (!listContainer) return;

            listContainer.innerHTML = `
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
                btn.classList.toggle('active', btn.dataset.filter === status);
            });

            this.loadNotifications();
        },

        /**
         * Mark as read
         */
        markAsRead: function(notificationId) {
            const card = document.querySelector(`[data-notification-id="${notificationId}"]`);
            if (card) {
                this.showCardLoading(card);
            }

            mb.ajax({
                url: '/?api=neighborhub&action=mark_notification_read',
                type: 'POST',
                data: JSON.stringify({
                    notification_id: notificationId
                }),
                success: (response) => {
                    if (response.success) {
                        if (card) {
                            card.classList.remove('unread');
                            const readBtn = card.querySelector('[title="Mark as read"]');
                            if (readBtn) {
                                readBtn.remove();
                            }
                            this.hideCardLoading(card);
                        }
                        this.updateUnreadCount();
                    } else if (card) {
                        this.hideCardLoading(card);
                    }
                },
                error: () => {
                    if (card) {
                        this.hideCardLoading(card);
                    }
                }
            });
        },

        /**
         * Mark all as read
         */
        markAllAsRead: function() {
            mb.ajax({
                url: '/?api=neighborhub&action=mark_all_notifications_read',
                type: 'POST',
                data: JSON.stringify({
                    user_type: 'courier',
                    courier_id: this.courierId
                }),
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
            const card = document.querySelector(`[data-notification-id="${notificationId}"]`);
            if (card) {
                this.showCardLoading(card);
            }

            mb.ajax({
                url: '/?api=neighborhub&action=dismiss_notification',
                type: 'POST',
                data: JSON.stringify({
                    notification_id: notificationId
                }),
                success: (response) => {
                    if (response.success) {
                        if (card) {
                            card.remove();
                        }
                        this.updateUnreadCount();
                    } else if (card) {
                        this.hideCardLoading(card);
                    }
                },
                error: () => {
                    if (card) {
                        this.hideCardLoading(card);
                    }
                }
            });
        },

        /**
         * Delete notification
         */
        delete: function(notificationId) {
            const card = document.querySelector(`[data-notification-id="${notificationId}"]`);
            if (card) {
                this.showCardLoading(card);
            }

            mb.ajax({
                url: '/?api=neighborhub&action=delete_notification',
                type: 'POST',
                data: JSON.stringify({
                    notification_id: notificationId
                }),
                success: (response) => {
                    if (response.success) {
                        if (card) {
                            card.remove();
                        }
                        this.updateUnreadCount();
                    } else if (card) {
                        this.hideCardLoading(card);
                    }
                },
                error: () => {
                    if (card) {
                        this.hideCardLoading(card);
                    }
                }
            });
        },

        /**
         * Delete all dismissed
         */
        deleteAllDismissed: function() {
            mb.ajax({
                url: '/?api=neighborhub&action=delete_all_dismissed_notifications',
                type: 'POST',
                data: JSON.stringify({
                    user_type: 'courier',
                    courier_id: this.courierId
                }),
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
            this.currentPage++;
            this.loadNotifications();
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
            if (itemCount < this.limit) {
                this.totalPages = this.currentPage;
            } else {
                this.totalPages = Math.max(this.currentPage + 1, Math.ceil(this.totalNotifications / this.limit));
            }

            const paginationInfoTop = document.getElementById('pagination-info-top');
            const paginationInfoBottom = document.getElementById('pagination-info');
            const selectorTop = document.getElementById('page-selector-top');
            const selectorBottom = document.getElementById('page-selector');

            const pageText = `of ${Math.max(1, this.totalPages)}`;
            if (paginationInfoTop) {
                paginationInfoTop.textContent = pageText;
            }
            if (paginationInfoBottom) {
                paginationInfoBottom.textContent = pageText;
            }

            if (selectorTop) {
                this.updatePageSelector(selectorTop);
            }
            if (selectorBottom) {
                this.updatePageSelector(selectorBottom);
            }

            const paginationControlsTop = document.getElementById('pagination-controls-top');
            const paginationControlsBottom = document.getElementById('pagination-controls');
            if (paginationControlsTop) {
                paginationControlsTop.style.display = this.totalPages > 1 ? 'flex' : 'none';
            }
            if (paginationControlsBottom) {
                paginationControlsBottom.style.display = this.totalPages > 1 ? 'flex' : 'none';
            }
        },

        /**
         * Update the page selector dropdown with all available pages
         */
        updatePageSelector: function(selector) {
            // If no selector passed, update both
            if (!selector) {
                const selectorTop = document.getElementById('page-selector-top');
                const selectorBottom = document.getElementById('page-selector');
                if (selectorTop) this.updatePageSelector(selectorTop);
                if (selectorBottom) this.updatePageSelector(selectorBottom);
                return;
            }

            // Build options
            let optionsHtml = '';
            for (let i = 1; i <= this.totalPages; i++) {
                optionsHtml += `<option value="${i}" ${i === this.currentPage ? 'selected' : ''}>Page ${i}</option>`;
            }

            selector.innerHTML = optionsHtml;
            selector.value = this.currentPage;
            M.FormSelect.init(selector);
        },

        /**
         * Go to a specific page
         */
        goToPage: function(pageNumber) {
            if (pageNumber < 1) {
                pageNumber = 1;
            }

            if (pageNumber > this.totalPages) {
                pageNumber = this.totalPages;
            }

            this.currentPage = pageNumber;
            this.loadNotifications();
        },

        /**
         * Get icon for notification type
         */
        getIconForType: function(type) {
            const iconMap = {
                'delivery_assigned': 'local_shipping',
                'delivery_ready': 'package',
                'delivery_route': 'directions',
                'delivery_complete': 'check_circle',
                'delivery_issue': 'warning',
                'order_status_update': 'info',
                'courier_online': 'store'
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
        },

        /**
         * Show loading indicator on notification card
         */
        showCardLoading: function(card) {
            if (!card) return;

            // Disable all buttons on the card
            const buttons = card.querySelectorAll('button');
            buttons.forEach(btn => {
                btn.disabled = true;
                btn.style.opacity = '0.5';
            });

            // Create loading overlay
            const loader = document.createElement('div');
            loader.className = 'notification-card-loader';
            loader.innerHTML = `
                <div class="notification-loader-spinner">
                    <i class="material-icons">hourglass_empty</i>
                </div>
            `;

            // Add overlay to card
            const actions = card.querySelector('.notification-card-actions');
            if (actions) {
                actions.appendChild(loader);
            } else {
                card.appendChild(loader);
            }

            card.style.opacity = '0.7';
            card.dataset.loading = 'true';
        },

        /**
         * Hide loading indicator on notification card
         */
        hideCardLoading: function(card) {
            if (!card) return;

            // Remove loading overlay
            const loader = card.querySelector('.notification-card-loader');
            if (loader) {
                loader.remove();
            }

            // Re-enable all buttons on the card
            const buttons = card.querySelectorAll('button');
            buttons.forEach(btn => {
                btn.disabled = false;
                btn.style.opacity = '1';
            });

            card.style.opacity = '1';
            card.dataset.loading = 'false';
        }
    };

    // Expose globally for polling system access
    window.CourierNotificationCenter = CourierNotificationCenter;

    // Initialize on document ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => CourierNotificationCenter.init());
    } else {
        CourierNotificationCenter.init();
    }
</script>
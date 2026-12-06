<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Customer Scheduled Orders Page
 * 
 * Displays all scheduled orders placed by the customer that are waiting
 * for merchant acceptance or confirmation. Includes real-time polling
 * for status updates.
 */

$customer = $this->get('customer');
$customerId = $customer->id ?? 0;
$userName = isset($_SESSION['user']['username']) ? htmlspecialchars($_SESSION['user']['username']) : 'Customer';
$scheduledOrders = $this->get('scheduled_orders', array());
$scheduledOrderCount = count($scheduledOrders);

?>

<style>
  .nh-scheduled-orders-wrapper {
    padding: 2rem 0;
  }

  .nh-scheduled-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    gap: 1rem;
  }

  .nh-scheduled-header h2 {
    margin: 0;
    font-size: 1.75rem;
    font-weight: 700;
  }

  .nh-scheduled-header-actions {
    display: flex;
    gap: 0.5rem;
  }

  .nh-scheduled-status-badge {
    display: inline-block;
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.875rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }

  .nh-scheduled-status-badge.pending {
    background: #fff3e0;
    color: #e65100;
  }

  .nh-scheduled-status-badge.accepted {
    background: #e8f5e9;
    color: #2e7d32;
  }

  .nh-scheduled-status-badge.rejected {
    background: #ffebee;
    color: #c62828;
  }

  .nh-filter-bar {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 8px;
    padding: 1rem 1.5rem;
    margin-bottom: 2rem;
  }

  .nh-scheduled-orders-grid {
    display: grid;
    gap: 1.5rem;
  }

  .nh-scheduled-order-item {
    border: 2px solid #ff9800;
    border-radius: 8px;
    background: rgba(255, 152, 0, 0.02);
    overflow: hidden;
    transition: all 0.3s ease;
  }

  .nh-scheduled-order-item:hover {
    box-shadow: 0 4px 16px rgba(255, 152, 0, 0.2);
    transform: translateY(-2px);
  }

  .nh-scheduled-order-header {
    padding: 1.5rem;
    border-bottom: 1px solid rgba(255, 152, 0, 0.1);
    background: rgba(255, 152, 0, 0.05);
  }

  .nh-scheduled-order-header-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 1rem;
  }

  .nh-scheduled-order-number {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--gray-900);
  }

  .nh-scheduled-time-box {
    background: #fff3e0;
    padding: 0.75rem 1rem;
    border-radius: 6px;
    border-left: 4px solid #ff9800;
    margin-top: 0.5rem;
  }

  .nh-scheduled-time-label {
    font-size: 0.875rem;
    font-weight: 600;
    color: #e65100;
    display: block;
    margin-bottom: 0.25rem;
  }

  .nh-scheduled-time-value {
    font-size: 1rem;
    font-weight: 600;
    color: #bf360c;
  }

  .nh-scheduled-order-body {
    padding: 1.5rem;
  }

  .nh-scheduled-merchant-info {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid rgba(0, 0, 0, 0.1);
  }

  .nh-scheduled-merchant-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: #ff9800;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.5rem;
    flex-shrink: 0;
  }

  .nh-scheduled-merchant-details h4 {
    margin: 0 0 0.25rem 0;
    font-size: 1.125rem;
    font-weight: 700;
  }

  .nh-scheduled-merchant-details p {
    margin: 0;
    font-size: 0.875rem;
    color: #666;
  }

  .nh-scheduled-items-section {
    margin-bottom: 1.5rem;
  }

  .nh-scheduled-items-header {
    font-size: 0.875rem;
    font-weight: 700;
    color: #666;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 0.75rem;
  }

  .nh-scheduled-items-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .nh-scheduled-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem;
    background: rgba(0, 0, 0, 0.02);
    border-radius: 4px;
    font-size: 0.95rem;
  }

  .nh-scheduled-item-name {
    font-weight: 500;
    flex: 1;
  }

  .nh-scheduled-item-qty {
    padding: 0 0.75rem;
    color: #999;
  }

  .nh-scheduled-item-price {
    font-weight: 600;
    color: #2e7d32;
  }

  .nh-scheduled-totals {
    background: rgba(0, 0, 0, 0.02);
    padding: 1rem;
    border-radius: 6px;
    margin-bottom: 1.5rem;
  }

  .nh-scheduled-total-row {
    display: flex;
    justify-content: space-between;
    padding: 0.5rem 0;
    font-size: 0.95rem;
  }

  .nh-scheduled-total-row.final {
    border-top: 2px solid rgba(0, 0, 0, 0.1);
    padding-top: 0.75rem;
    margin-top: 0.75rem;
    font-weight: 700;
    font-size: 1.125rem;
  }

  .nh-scheduled-status-section {
    padding: 1rem;
    border-radius: 6px;
    margin-bottom: 1.5rem;
  }

  .nh-scheduled-status-section.pending {
    background: #fff3e0;
    border-left: 4px solid #ff9800;
  }

  .nh-scheduled-status-section.accepted {
    background: #e8f5e9;
    border-left: 4px solid #2e7d32;
  }

  .nh-scheduled-status-section.rejected {
    background: #ffebee;
    border-left: 4px solid #c62828;
  }

  .nh-scheduled-status-message {
    font-weight: 600;
    margin-bottom: 0.5rem;
  }

  .nh-scheduled-status-details {
    font-size: 0.875rem;
    color: #555;
    line-height: 1.5;
  }

  .nh-scheduled-status-details i {
    margin-right: 0.5rem;
  }

  .nh-scheduled-order-footer {
    display: flex;
    gap: 0.75rem;
    padding-top: 1rem;
    border-top: 1px solid rgba(0, 0, 0, 0.1);
  }

  .nh-scheduled-btn {
    flex: 1;
    padding: 0.75rem 1rem;
    border: none;
    border-radius: 4px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    font-size: 0.95rem;
  }

  .nh-scheduled-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }

  .nh-scheduled-btn-primary {
    background: #2e7d32;
    color: white;
  }

  .nh-scheduled-btn-primary:hover:not(:disabled) {
    background: #1b5e20;
    box-shadow: 0 2px 8px rgba(46, 125, 50, 0.3);
  }

  .nh-scheduled-btn-secondary {
    background: #ff9800;
    color: white;
  }

  .nh-scheduled-btn-secondary:hover:not(:disabled) {
    background: #e65100;
    box-shadow: 0 2px 8px rgba(255, 152, 0, 0.3);
  }

  .nh-scheduled-btn-danger {
    background: #c62828;
    color: white;
  }

  .nh-scheduled-btn-danger:hover:not(:disabled) {
    background: #b71c1c;
    box-shadow: 0 2px 8px rgba(198, 40, 40, 0.3);
  }

  .nh-empty-state {
    text-align: center;
    padding: 3rem 2rem;
    background: rgba(255, 255, 255, 0.03);
    border: 2px dashed rgba(255, 255, 255, 0.1);
    border-radius: 8px;
  }

  .nh-empty-state i {
    font-size: 3rem;
    margin-bottom: 1rem;
    opacity: 0.5;
  }

  .nh-empty-state h4 {
    margin: 1rem 0;
    color: #666;
  }

  .nh-empty-state p {
    color: #999;
    margin-bottom: 1.5rem;
  }

  .nh-status-polling-indicator {
    position: fixed;
    top: 1rem;
    right: 1rem;
    padding: 0.75rem 1rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    display: none;
    gap: 0.5rem;
    align-items: center;
    background: #e8f5e9;
    color: #2e7d32;
    z-index: 100;
  }

  .nh-status-polling-indicator.active {
    display: flex;
  }

  .nh-status-polling-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #2e7d32;
    animation: pulse 1.5s infinite;
  }

  @keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.5; }
  }
</style>

<div class="nh-wrapper">
  <main class="nh-main">
    <div class="nh-container nh-scheduled-orders-wrapper">

      <!-- Header -->
      <div class="nh-scheduled-header">
        <div>
          <h2>Your Scheduled Orders</h2>
          <p style="color: #999; margin: 0.5rem 0 0 0;">Orders waiting for merchant confirmation</p>
        </div>
        <div class="nh-scheduled-header-actions">
          <a href="/?app=neighborhub&p=dashboard&view=customer" class="btn waves-effect waves-light" style="background: #666;">
            <i class="material-icons left">arrow_back</i> Back to Orders
          </a>
        </div>
      </div>

      <!-- Status Polling Indicator -->
      <div id="nh-status-polling-indicator" class="nh-status-polling-indicator">
        <div class="nh-status-polling-dot"></div>
        <span>Auto-updating</span>
      </div>

      <!-- Orders Grid -->
      <div class="nh-scheduled-orders-grid" id="nh-scheduled-orders-container">
        <!-- Populated via JavaScript -->
      </div>

    </div>
  </main>
</div>

<script>
  /**
   * Customer Scheduled Orders Manager
   * Handles display and real-time polling for scheduled order status updates
   */
  const ScheduledOrdersManager = {
    orders: <?= json_encode($scheduledOrders) ?>,
    pollingInterval: null,
    pollingFrequency: 15000, // Poll every 15 seconds
    lastUpdate: new Date(),

    /**
     * Initialize the scheduled orders page
     */
    init: function() {
      this.render();
      this.startPolling();
    },

    /**
     * Render all scheduled orders
     */
    render: function() {
      const container = document.getElementById('nh-scheduled-orders-container');
      
      if (!this.orders || this.orders.length === 0) {
        container.innerHTML = this.getEmptyTemplate();
        return;
      }

      let html = '';
      this.orders.forEach((order, index) => {
        html += this.getOrderTemplate(order, index);
      });
      container.innerHTML = html;
    },

    /**
     * Get empty state template
     */
    getEmptyTemplate: function() {
      return `
        <div class="nh-empty-state">
          <i class="fas fa-inbox"></i>
          <h4>No Scheduled Orders Yet</h4>
          <p>Orders you schedule will appear here while waiting for merchant confirmation.</p>
          <a href="/?app=neighborhub&view=customer&p=merchant_products" class="btn waves-effect waves-light orange">
            <i class="fas fa-shopping-bag left"></i> Browse Merchants
          </a>
        </div>
      `;
    },

    /**
     * Get template for a single scheduled order
     */
    getOrderTemplate: function(order, index) {
      const orderId = order.id;
      const orderNumber = order.order_number || 'N/A';
      const merchantName = order.merchant_name || 'Unknown Merchant';
      const status = order.scheduled_status || 'active';
      const scheduledFor = order.scheduled_for ? new Date(order.scheduled_for) : null;
      const scheduledForDisplay = scheduledFor 
        ? scheduledFor.toLocaleString('en-US', { 
            month: 'short', 
            day: 'numeric', 
            year: 'numeric',
            hour: '2-digit', 
            minute: '2-digit',
            meridiem: 'short'
          })
        : 'ASAP';

      const statusClass = status === 'active' ? 'pending' : (status === 'confirmed' ? 'accepted' : 'rejected');
      const statusText = status === 'active' ? '⏱ PENDING ACCEPTANCE' : (status === 'confirmed' ? '✓ ACCEPTED' : '✕ REJECTED');
      
      let statusMessage = '';
      let statusDetails = '';
      let actionButtons = '';

      if (status === 'active') {
        statusMessage = '⏳ Waiting for merchant to review and accept your order.';
        statusDetails = `Your order is scheduled for <strong>${scheduledForDisplay}</strong>. The merchant will charge your payment when they accept it.`;
        actionButtons = `
          <button class="nh-scheduled-btn nh-scheduled-btn-secondary" onclick="ScheduledOrdersManager.cancelOrder(${orderId})">
            <i class="fas fa-times-circle"></i> Cancel Order
          </button>
          <button class="nh-scheduled-btn nh-scheduled-btn-primary" onclick="ScheduledOrdersManager.refreshStatus(${orderId})">
            <i class="fas fa-sync-alt"></i> Check Status
          </button>
        `;
      } else if (status === 'confirmed') {
        statusMessage = '✓ Order Accepted! Payment has been captured.';
        statusDetails = `The merchant has accepted your order and will begin preparation. You'll receive updates as they complete your order.`;
        actionButtons = `
          <button class="nh-scheduled-btn nh-scheduled-btn-primary" onclick="window.location.href='/?app=neighborhub&p=dashboard&view=customer'">
            <i class="fas fa-arrow-right"></i> View Order Tracking
          </button>
        `;
      } else if (status === 'cancelled') {
        statusMessage = '✕ Order Rejected by Merchant';
        statusDetails = `The merchant rejected your order. Any payment authorization has been cancelled. You can place a new order at any time.`;
        actionButtons = `
          <button class="nh-scheduled-btn nh-scheduled-btn-primary" onclick="window.location.href='/?app=neighborhub&view=customer&p=merchant_products&merchant_id=${order.merchant_id}'">
            <i class="fas fa-redo"></i> Place New Order
          </button>
        `;
      }

      let itemsHtml = '';
      if (order.items && order.items.length > 0) {
        order.items.forEach(item => {
          const itemPrice = parseFloat(item.price_at_order) * parseInt(item.quantity);
          itemsHtml += `
            <div class="nh-scheduled-item">
              <span class="nh-scheduled-item-name">${this.escapeHtml(item.product_name)}</span>
              <span class="nh-scheduled-item-qty">x${item.quantity}</span>
              <span class="nh-scheduled-item-price">$${itemPrice.toFixed(2)}</span>
            </div>
          `;
        });
      }

      return `
        <div class="nh-scheduled-order-item" data-order-id="${orderId}" data-status="${status}">
          
          <!-- Header -->
          <div class="nh-scheduled-order-header">
            <div class="nh-scheduled-order-header-top">
              <div>
                <div class="nh-scheduled-order-number">Order #${this.escapeHtml(orderNumber)}</div>
                <span class="nh-scheduled-status-badge ${statusClass}">${statusText}</span>
              </div>
            </div>
            <div class="nh-scheduled-time-box">
              <span class="nh-scheduled-time-label">⏰ Scheduled For:</span>
              <span class="nh-scheduled-time-value">${scheduledForDisplay}</span>
            </div>
          </div>

          <!-- Body -->
          <div class="nh-scheduled-order-body">
            
            <!-- Merchant Info -->
            <div class="nh-scheduled-merchant-info">
              <div class="nh-scheduled-merchant-icon">
                <i class="fas fa-store"></i>
              </div>
              <div class="nh-scheduled-merchant-details">
                <h4>${this.escapeHtml(merchantName)}</h4>
                <p>Placed on ${new Date(order.created_at).toLocaleDateString('en-US', { 
                  month: 'short', 
                  day: 'numeric', 
                  year: 'numeric',
                  hour: '2-digit',
                  minute: '2-digit'
                })}</p>
              </div>
            </div>

            <!-- Items -->
            <div class="nh-scheduled-items-section">
              <div class="nh-scheduled-items-header">Order Items</div>
              <div class="nh-scheduled-items-list">
                ${itemsHtml}
              </div>
            </div>

            <!-- Totals -->
            <div class="nh-scheduled-totals">
              <div class="nh-scheduled-total-row">
                <span>Subtotal:</span>
                <span>$${parseFloat(order.subtotal_amount).toFixed(2)}</span>
              </div>
              ${order.delivery_fee ? `
                <div class="nh-scheduled-total-row">
                  <span>Delivery Fee:</span>
                  <span>$${parseFloat(order.delivery_fee).toFixed(2)}</span>
                </div>
              ` : ''}
              ${order.processing_fee ? `
                <div class="nh-scheduled-total-row">
                  <span>Processing Fee:</span>
                  <span>$${parseFloat(order.processing_fee).toFixed(2)}</span>
                </div>
              ` : ''}
              <div class="nh-scheduled-total-row final">
                <span>Total:</span>
                <span>$${parseFloat(order.total_amount).toFixed(2)}</span>
              </div>
            </div>

            <!-- Status Section -->
            <div class="nh-scheduled-status-section ${statusClass}">
              <div class="nh-scheduled-status-message">${statusMessage}</div>
              <div class="nh-scheduled-status-details">${statusDetails}</div>
            </div>

            <!-- Actions -->
            <div class="nh-scheduled-order-footer">
              ${actionButtons}
            </div>
          </div>

        </div>
      `;
    },

    /**
     * Start polling for status updates
     */
    startPolling: function() {
      const indicator = document.getElementById('nh-status-polling-indicator');
      if (indicator) {
        indicator.classList.add('active');
      }

      this.pollingInterval = setInterval(() => {
        this.pollStatusUpdates();
      }, this.pollingFrequency);

      // Also poll immediately on init
      this.pollStatusUpdates();
    },

    /**
     * Poll for status updates on all orders
     */
    pollStatusUpdates: function() {
      if (!this.orders || this.orders.length === 0) return;

      const orderIds = this.orders.map(o => o.id);

      mb.ajax({
        url: '?api=neighborhub&action=get_scheduled_orders_status',
        type: 'POST',
        data: JSON.stringify({ order_ids: orderIds }),
        success: (response) => {
          if (response.success && response.data) {
            this.updateOrdersFromResponse(response.data);
            this.lastUpdate = new Date();
          }
        },
        error: (error) => {
          console.warn('Failed to poll scheduled orders status:', error);
        }
      });
    },

    /**
     * Update orders from API response
     */
    updateOrdersFromResponse: function(updatedOrders) {
      let hasChanges = false;

      updatedOrders.forEach(updatedOrder => {
        const existingOrder = this.orders.find(o => o.id === updatedOrder.id);
        if (existingOrder && existingOrder.scheduled_status !== updatedOrder.scheduled_status) {
          existingOrder.scheduled_status = updatedOrder.scheduled_status;
          hasChanges = true;

          // Show notification on status change
          this.showStatusChangeNotification(updatedOrder);
        }
      });

      if (hasChanges) {
        this.render();
      }
    },

    /**
     * Show notification for order status change
     */
    showStatusChangeNotification: function(order) {
      const status = order.scheduled_status;
      let message = '';
      let icon = '';

      if (status === 'confirmed') {
        message = `✓ Order #${order.order_number} has been accepted!`;
        icon = 'check_circle';
      } else if (status === 'cancelled') {
        message = `✕ Order #${order.order_number} was rejected by the merchant.`;
        icon = 'cancel';
      }

      if (message && typeof M !== 'undefined' && M.toast) {
        M.toast({
          html: message,
          classes: status === 'confirmed' ? 'green' : 'red',
          displayLength: 5000
        });
      }
    },

    /**
     * Cancel a scheduled order
     */
    cancelOrder: function(orderId) {
      if (!confirm('Are you sure you want to cancel this scheduled order?')) {
        return;
      }

      mb.ajax({
        url: '?api=neighborhub&action=cancel_scheduled_order',
        type: 'POST',
        data: JSON.stringify({ 
          order_id: orderId,
          reason: 'customer_cancelled'
        }),
        success: (response) => {
          if (response.success) {
            M.toast({ html: '✓ Order cancelled and payment released.', classes: 'green' });
            // Refresh orders
            this.refreshOrders();
          } else {
            M.toast({ html: '✕ Error: ' + (response.error || 'Failed to cancel order'), classes: 'red' });
          }
        },
        error: () => {
          M.toast({ html: '✕ Network error while cancelling order', classes: 'red' });
        }
      });
    },

    /**
     * Manually refresh status for a specific order
     */
    refreshStatus: function(orderId) {
      mb.ajax({
        url: '?api=neighborhub&action=get_scheduled_orders_status',
        type: 'POST',
        data: JSON.stringify({ order_ids: [orderId] }),
        success: (response) => {
          if (response.success && response.data && response.data.length > 0) {
            this.updateOrdersFromResponse(response.data);
            M.toast({ html: '✓ Status updated', classes: 'green' });
          }
        },
        error: () => {
          M.toast({ html: '✕ Failed to refresh status', classes: 'red' });
        }
      });
    },

    /**
     * Refresh entire orders list
     */
    refreshOrders: function() {
      mb.ajax({
        url: '?api=neighborhub&action=get_customer_scheduled_orders',
        type: 'POST',
        data: JSON.stringify({}),
        success: (response) => {
          if (response.success && response.data) {
            this.orders = response.data;
            this.render();
          }
        },
        error: () => {
          console.error('Failed to refresh scheduled orders');
        }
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
     * Stop polling
     */
    stopPolling: function() {
      if (this.pollingInterval) {
        clearInterval(this.pollingInterval);
      }
      const indicator = document.getElementById('nh-status-polling-indicator');
      if (indicator) {
        indicator.classList.remove('active');
      }
    }
  };

  // Initialize on document ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
      ScheduledOrdersManager.init();
    });
  } else {
    ScheduledOrdersManager.init();
  }

  // Stop polling when leaving page
  window.addEventListener('beforeunload', () => {
    ScheduledOrdersManager.stopPolling();
  });
</script>

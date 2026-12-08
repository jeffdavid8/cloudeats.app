<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Order Scheduler Component
 * 
 * Displays scheduling options for customers to schedule orders
 * when merchant is offline or by customer preference
 * 
 * @var bool $merchantIsOffline - Whether the merchant is currently offline
 * @var array $merchantSchedulingInfo - Info about merchant's scheduling capabilities
 */

$merchantIsOffline = $this->get('merchant_offline', false);
$merchantCanSchedule = $this->get('merchant_can_schedule', false);
$merchantSchedulingMessage = $this->get('merchant_scheduling_message', '');
?>

<!-- 🌟 NEW: Order Scheduler Component -->
<div id="nh-order-scheduler-container" style="display: none; padding: 12px; border-radius: 6px; margin: 12px 0; border-left: 4px solid #ff9800;">
  
  <p style="margin: 0 0 12px 0; font-weight: 600;">
    <i class="fas fa-clock" style="margin-right: 8px; color: #ff9800;"></i>
    <span id="nh-scheduler-title">Schedule Your Order</span>
  </p>

  <!-- ASAP Option (Always available when scheduling) -->
  <div style="margin-bottom: 12px;">
    <label style="display: flex; align-items: center; cursor: pointer;">
      <input type="radio" name="scheduling_preference" value="asap" class="nh-scheduling-option" checked>
      <span style="margin-left: 8px; font-weight: 500;">
        ASAP - <span style="font-size: 0.85rem;">As soon as we're back online</span>
      </span>
    </label>
  </div>

  <!-- Scheduled Time Option -->
  <div style="margin-bottom: 12px;">
    <label style="display: flex; align-items: center; cursor: pointer;">
      <input type="radio" name="scheduling_preference" value="scheduled" class="nh-scheduling-option" id="nh-schedule-time-radio">
      <span style="margin-left: 8px; font-weight: 500;">Schedule for a specific time</span>
    </label>
  </div>

  <!-- Date/Time Picker (Initially Hidden) -->
  <div id="nh-datetime-picker-wrapper" style="display: none; margin-left: 28px; margin-top: 8px; padding: 12px; background: white; border-radius: 4px; border: 1px solid #e0e0e0;">
    
    <!-- Date Picker -->
    <div style="margin-bottom: 12px;">
      <label style="display: block; font-size: 0.875rem; font-weight: 600; color: #555; margin-bottom: 4px;">
        <i class="fas fa-calendar" style="margin-right: 4px;"></i>Select Date
      </label>
      <input 
        type="date" 
        id="nh-scheduled-date" 
        class="nh-scheduling-input"
        style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">
    </div>

    <!-- Time Picker -->
    <div style="margin-bottom: 12px;">
      <label style="display: block; font-size: 0.875rem; font-weight: 600; color: #555; margin-bottom: 4px;">
        <i class="fas fa-clock" style="margin-right: 4px;"></i>Select Time
      </label>
      <input 
        type="time" 
        id="nh-scheduled-time" 
        class="nh-scheduling-input"
        style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">
    </div>

    <!-- Validation Message -->
    <div id="nh-scheduling-validation-msg" style="display: none; padding: 8px; border-radius: 4px; font-size: 0.85rem; margin-top: 8px;">
    </div>

    <!-- Quick Selection Buttons -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
      <button type="button" class="nh-quick-schedule-btn btn-flat" data-minutes="30" style="padding: 6px 12px; font-size: 0.75rem; border: 1px solid #26a69a; color: #26a69a; border-radius: 4px; cursor: pointer;">
        +30 min
      </button>
      <button type="button" class="nh-quick-schedule-btn btn-flat" data-minutes="60" style="padding: 6px 12px; font-size: 0.75rem; border: 1px solid #26a69a; color: #26a69a; border-radius: 4px; cursor: pointer;">
        +1 hour
      </button>
      <button type="button" class="nh-quick-schedule-btn btn-flat" data-minutes="120" style="padding: 6px 12px; font-size: 0.75rem; border: 1px solid #26a69a; color: #26a69a; border-radius: 4px; cursor: pointer;">
        +2 hours
      </button>
      <button type="button" class="nh-quick-schedule-btn btn-flat" data-minutes="1440" style="padding: 6px 12px; font-size: 0.75rem; border: 1px solid #26a69a; color: #26a69a; border-radius: 4px; cursor: pointer;">
        Tomorrow
      </button>
    </div>
  </div>

  <!-- Info Message -->
  <div id="nh-scheduler-info-msg" style="display: none; margin-top: 12px; padding: 8px 12px; background: #e3f2fd; border-left: 3px solid #2196f3; border-radius: 2px; font-size: 0.85rem; color: #1565c0;">
  </div>

</div>

<script>
  /**
   * Order Scheduler UI Handler
   */
  NHCart.OrderScheduler = {
    enabled: false,
    merchantIsOffline: false,
    
    /**
     * Initialize scheduler based on merchant status
     */
    init: function(merchantIsOffline, merchantCanSchedule, message) {
      this.merchantIsOffline = merchantIsOffline;
      this.enabled = merchantIsOffline && merchantCanSchedule;
      
      const container = $('#nh-order-scheduler-container');
      
      if (this.enabled) {
        container.show();
        
        // Update title based on merchant status
        if (merchantIsOffline) {
          $('#nh-scheduler-title').text('Schedule Your Order - We\'re temporarily offline');
          $('#nh-scheduler-info-msg').html(
            '<strong>✓ No problem!</strong> Schedule your order and we\'ll start preparing it as soon as we\'re back online. ' +
            (message ? 'Expected to reopen: ' + message : '')
          ).show();
        } else {
          $('#nh-scheduler-title').text('Schedule Your Order for Later');
          $('#nh-scheduler-info-msg').html(
            '<strong>ℹ️ Optional:</strong> You can place this order now, or schedule it for a later time.'
          ).show();
        }
        
        this.setupEventHandlers();
      } else {
        // Store is open (or can't take scheduled orders): fall back to ASAP
        $('input[name="scheduling_preference"][value="asap"]').prop('checked', true);
        $('#nh-datetime-picker-wrapper').hide();
        container.hide();
      }
    },
    
    /**
     * Set up event handlers for scheduler
     */
    setupEventHandlers: function() {
      if (this.handlersBound) return;
      this.handlersBound = true;
      const self = this;
      
      // Handle radio button changes
      $(document).on('change', '.nh-scheduling-option', function() {
        const value = $(this).val();
        if (value === 'scheduled') {
          $('#nh-datetime-picker-wrapper').slideDown(300);
          // Set default date/time to 1 hour from now
          self.setDefaultDateTime();
        } else {
          $('#nh-datetime-picker-wrapper').slideUp(300);
        }
      });
      
      // Handle date/time input changes
      $(document).on('change', '.nh-scheduling-input', function() {
        self.validateDateTime();
      });
      
      // Handle quick schedule buttons
      $(document).on('click', '.nh-quick-schedule-btn', function(e) {
        e.preventDefault();
        const minutes = $(this).data('minutes');
        self.setScheduledTime(minutes);
      });
    },
    
    /**
     * Set default date/time to 1 hour from now
     */
    setDefaultDateTime: function() {
      const now = new Date();
      const oneHourLater = new Date(now.getTime() + 60 * 60 * 1000);
      
      // Set date
      const dateStr = this.formatDateForInput(oneHourLater);
      $('#nh-scheduled-date').val(dateStr);
      
      // Set time
      const timeStr = this.formatTimeForInput(oneHourLater);
      $('#nh-scheduled-time').val(timeStr);
    },
    
    /**
     * Set scheduled time by adding minutes to current time
     */
    setScheduledTime: function(minutes) {
      const now = new Date();
      const scheduledTime = new Date(now.getTime() + minutes * 60 * 1000);
      
      const dateStr = this.formatDateForInput(scheduledTime);
      const timeStr = this.formatTimeForInput(scheduledTime);
      
      $('#nh-scheduled-date').val(dateStr);
      $('#nh-scheduled-time').val(timeStr);
      
      // Validate after setting
      this.validateDateTime();
    },
    
    /**
     * Format date for input[type=date]
     */
    formatDateForInput: function(date) {
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      return year + '-' + month + '-' + day;
    },
    
    /**
     * Format time for input[type=time]
     */
    formatTimeForInput: function(date) {
      const hours = String(date.getHours()).padStart(2, '0');
      const minutes = String(date.getMinutes()).padStart(2, '0');
      return hours + ':' + minutes;
    },
    
    /**
     * Validate scheduled date/time
     */
    validateDateTime: function() {
      const dateStr = $('#nh-scheduled-date').val();
      const timeStr = $('#nh-scheduled-time').val();
      const msgEl = $('#nh-scheduling-validation-msg');
      
      if (!dateStr || !timeStr) {
        msgEl.hide();
        return true;
      }
      
      // Parse selected datetime
      const selectedDateTime = new Date(dateStr + 'T' + timeStr);
      const now = new Date();
      
      // Reset message
      msgEl.removeClass('error success').css('color', '#666');
      
      // Validation checks
      if (selectedDateTime <= now) {
        msgEl.html('<span style="color: #c62828;">⚠️ Please select a future time.</span>').show();
        return false;
      }
      
      // Max 7 days in advance
      const maxDate = new Date(now.getTime() + 7 * 24 * 60 * 60 * 1000);
      if (selectedDateTime > maxDate) {
        msgEl.html('<span style="color: #c62828;">⚠️ You can only schedule up to 7 days in advance.</span>').show();
        return false;
      }
      
      // Show confirmation
      const daysAway = Math.ceil((selectedDateTime - now) / (1000 * 60 * 60 * 24));
      let daysText = 'today';
      if (daysAway === 1) {
        daysText = 'tomorrow';
      } else if (daysAway > 1) {
        daysText = 'in ' + daysAway + ' days';
      }
      
      msgEl.html(
        '<span style="color: #388e3c;">✓ Scheduled for ' + 
        selectedDateTime.toLocaleString('en-US', { 
          month: 'short', 
          day: 'numeric', 
          hour: '2-digit', 
          minute: '2-digit',
          meridiem: 'short'
        }) + ' (' + daysText + ')</span>'
      ).show();
      
      return true;
    },
    
    /**
     * Get the scheduling preference for checkout
     */
    getSchedulingPreference: function() {
      const selectedOption = $('input[name="scheduling_preference"]:checked').val();
      
      if (selectedOption === 'asap') {
        return 'asap';
      } else {
        const dateStr = $('#nh-scheduled-date').val();
        const timeStr = $('#nh-scheduled-time').val();
        
        if (!dateStr || !timeStr) {
          return 'asap'; // Fallback to ASAP if incomplete
        }
        
        // Return ISO datetime string
        return dateStr + 'T' + timeStr + ':00';
      }
    },
    
    /**
     * Validate before checkout
     */
    validateBeforeCheckout: function() {
      const selectedOption = $('input[name="scheduling_preference"]:checked').val();
      
      if (selectedOption === 'scheduled') {
        return this.validateDateTime();
      }
      
      return true;
    }
  };

  // Keep the scheduler in sync when the header status refreshes (e.g. store opens/closes)
  document.addEventListener('nh:merchant-status', function(e) {
    const d = e.detail || {};
    if (d.stale || String(d.merchantId) !== String(NHCart.activeMerchantId)) return;
    NHCart.OrderScheduler.init(d.status !== 'open', d.canSchedule, d.reopenTime);
  });
</script>

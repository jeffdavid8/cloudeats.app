<?php
/**
 * System State Poller Test Page
 * 
 * Tests the unified system state polling mechanism
 * Shows notifications, alerts, and system status in real-time
 */

if (!defined('MB_RUNNING')) exit;

$app = App::getInstance('neighborhub');
$user = $app->user;
$merchantId = $app->request->input('merchant_id') ?? null;

// Determine mode
$mode = 'customer';
$entityId = $user->id ?? null;

if ($merchantId && $app->user->is_admin) {
  $mode = 'merchant';
  $entityId = $merchantId;
}
?>

<!DOCTYPE html>
<html>
<head>
  <title>System State Poller Test</title>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/materialize/1.0.0/materialize.min.css">
  <style>
    body {
      padding: 20px;
      background-color: #f5f5f5;
    }
    .container {
      max-width: 1200px;
    }
    .test-section {
      background: white;
      padding: 20px;
      margin: 20px 0;
      border-radius: 4px;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }
    .status-badge {
      display: inline-block;
      padding: 8px 16px;
      border-radius: 20px;
      font-weight: bold;
      margin: 10px 0;
    }
    .status-online {
      background-color: #4caf50;
      color: white;
    }
    .status-offline {
      background-color: #f44336;
      color: white;
    }
    [data-notification-list] {
      max-height: 300px;
      overflow-y: auto;
      border: 1px solid #ddd;
      border-radius: 4px;
    }
    .notification-item {
      padding: 15px;
      border-bottom: 1px solid #eee;
      transition: background-color 0.3s;
    }
    .notification-item:hover {
      background-color: #f9f9f9;
    }
    .notification-item.unread {
      background-color: #e3f2fd;
      font-weight: 500;
    }
    .notification-item.read {
      opacity: 0.7;
    }
    .notification-title {
      font-weight: bold;
      margin: 0 0 5px 0;
    }
    .notification-message {
      margin: 5px 0;
      color: #666;
    }
    .notification-time {
      color: #999;
      font-size: 0.85em;
    }
    .poll-status {
      padding: 10px;
      border-radius: 4px;
      margin: 10px 0;
      font-family: monospace;
    }
    .poll-status.active {
      background-color: #c8e6c9;
      color: #2e7d32;
    }
    .poll-status.inactive {
      background-color: #ffcccc;
      color: #c62828;
    }
  </style>
</head>
<body>
  <div class="container">
    <h1>System State Poller Test</h1>
    <p>Testing unified system state polling for <?php echo ucfirst($mode); ?> mode</p>

    <!-- Poller Status Section -->
    <div class="test-section">
      <h2>Poller Status</h2>
      <div>
        <p><strong>Mode:</strong> <?php echo ucfirst($mode); ?></p>
        <p><strong>Entity ID:</strong> <?php echo $entityId; ?></p>
        <p><strong>Poll Interval:</strong> <span id="poll-interval">Loading...</span></p>
      </div>
      <div id="order-poller-status" class="poll-status inactive">Order Poller: Stopped</div>
      <div id="system-poller-status" class="poll-status inactive">System State Poller: Stopped</div>
    </div>

    <!-- Notifications Section -->
    <div class="test-section">
      <h2>Notifications</h2>
      <div>
        <p><strong>Unread Count:</strong> <span id="notification-count" class="badge">0</span></p>
        <p><strong>Last Updated:</strong> <span id="last-update">Never</span></p>
      </div>
      <h4>Recent Notifications</h4>
      <div data-notification-list>
        <p style="color: #999; padding: 15px; text-align: center;">No notifications yet</p>
      </div>
    </div>

    <!-- System Status Section -->
    <div class="test-section">
      <h2>System Status</h2>
      <div>
        <?php if ($mode === 'merchant'): ?>
          <p><strong>Merchant Status:</strong> <span id="merchant-status" data-merchant-status>
            <span class="status-dot" style="display: inline-block; width: 12px; height: 12px; border-radius: 50%; background-color: #999; margin-right: 8px;"></span>
            <span class="status-mode">Unknown</span>
          </span></p>
        <?php else: ?>
          <p><strong>User Status:</strong> <span id="user-status" data-user-status>
            <span class="status-dot" style="display: inline-block; width: 12px; height: 12px; border-radius: 50%; background-color: #999; margin-right: 8px;"></span>
            Online
          </span></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Debug Console -->
    <div class="test-section">
      <h2>Debug Console</h2>
      <div id="debug-output" style="background-color: #f4f4f4; padding: 15px; border-radius: 4px; font-family: monospace; max-height: 300px; overflow-y: auto; font-size: 12px;">
        <p>Debug output will appear here...</p>
      </div>
    </div>
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/materialize/1.0.0/materialize.min.js"></script>
  <script>
    // Mock mb.ajax if not available
    if (typeof mb === 'undefined') {
      window.mb = {
        ajax: function(options) {
          $.ajax(options);
        }
      };
    }

    // Debug logging
    function debug(msg) {
      const output = document.getElementById('debug-output');
      const timestamp = new Date().toLocaleTimeString();
      const line = `[${timestamp}] ${msg}`;
      output.innerHTML = line + '<br>' + output.innerHTML;
      
      // Keep only last 50 lines
      const lines = output.innerHTML.split('<br>');
      if (lines.length > 50) {
        output.innerHTML = lines.slice(0, 50).join('<br>');
      }
    }

    debug('Page loaded - initializing pollers...');
  </script>

  <!-- Include polling.js -->
  <script src="<?php echo $app->app_url; ?>/js/polling.js"></script>

  <script>
    const mode = '<?php echo $mode; ?>';
    const entityId = <?php echo $entityId; ?>;

    debug(`Initializing ${mode} mode with entity ID: ${entityId}`);

    // Initialize Order Poller
    window.neighborhubPoller = new NeighborhubPoller(mode, entityId);
    debug('✓ Order Poller initialized');

    // Initialize System State Poller
    window.systemStatePoller = new SystemStatePoller(mode, entityId);
    debug('✓ System State Poller initialized');

    // Update status display
    function updatePollerStatus() {
      const orderStatus = window.neighborhubPoller?.isPolling ? 'active' : 'inactive';
      const systemStatus = window.systemStatePoller?.isPolling ? 'active' : 'inactive';
      
      document.getElementById('order-poller-status').className = `poll-status ${orderStatus}`;
      document.getElementById('order-poller-status').textContent = 
        `Order Poller: ${orderStatus === 'active' ? 'Running ✓' : 'Stopped ✗'}`;
      
      document.getElementById('system-poller-status').className = `poll-status ${systemStatus}`;
      document.getElementById('system-poller-status').textContent = 
        `System State Poller: ${systemStatus === 'active' ? 'Running ✓' : 'Stopped ✗'}`;
      
      const interval = window.systemStatePoller?.pollInterval || 'unknown';
      document.getElementById('poll-interval').textContent = `${interval}ms`;
    }

    // Update status every second
    setInterval(updatePollerStatus, 1000);
    updatePollerStatus();

    // Update timestamp when notifications change
    setInterval(() => {
      const now = new Date().toLocaleTimeString();
      document.getElementById('last-update').textContent = now;
    }, 1000);

    debug('✓ Pollers initialized and running');
  </script>
</body>
</html>

<?php if (!defined('MB_RUNNING')) exit; ?>
<?
$db = $this->db;
$merchant_name = htmlspecialchars($merchant->business_name ?? 'Merchant', ENT_QUOTES, 'UTF-8');

// Get merchant notification count (will be replaced by SystemStatePoller)
$merchantNotificationCount = 0;
if (!empty($merchant->id) && isset($db)) {
   try {
      $notificationStmt = $db->prepare(
         "SELECT COUNT(*) as unread_count
            FROM neighborhub_notifications
            WHERE recipient_type = 'merchant' AND recipient_id = ? AND status = 'unread'"
      );
      $notificationStmt->execute([(int)$merchant->id]);
      $result = $notificationStmt->fetch(PDO::FETCH_ASSOC);
      $merchantNotificationCount = $result['unread_count'] ?? 0;
   } catch (Exception $e) {
      error_log("Merchant notification count query error: " . $e->getMessage());
      $merchantNotificationCount = 0;
   }
}

?>
<li>
   <span class="header-merchant-brand" title="<?= htmlspecialchars($merchant->business_name ?? 'Merchant storefront', ENT_QUOTES, 'UTF-8') ?>" style="position: relative;">
      <?php if ($canOpenMerchantMenu): ?>
         <span class="hide-on-med-and-down"><?= $merchant_name ?></span>
         <a href="#merchant-slide-out" class="header-merchant-action merchant-sidenav-trigger" aria-controls="merchant-slide-out" aria-expanded="false" aria-label="Open merchant navigation for <?= $merchant_name ?>" data-merchant-id="<?= (int)$merchant->id ?>" style="position: relative;">
         <?php elseif ($this->get('view') === 'merchant'): ?>
            <a href="?app=neighborhub&amp;view=merchant&amp;p=dashboard&amp;merchant_id=<?= (int)$merchant->id ?>" class="header-merchant-action" aria-label="Merchant dashboard for <?= htmlspecialchars($merchant->business_name ?? 'Merchant', ENT_QUOTES, 'UTF-8') ?>" style="position: relative;">
            <?php else: ?>
               <span class="hide-on-med-and-down"><?= $merchant_name ?></span>
               <a href="?app=neighborhub&amp;view=customer&amp;p=merchant_products&amp;merchant_id=<?= (int)$merchant->id ?>" class="header-merchant-action scroll-to-top-link" aria-label="Return to top of <?= htmlspecialchars($merchant->business_name ?? 'merchant', ENT_QUOTES, 'UTF-8') ?>" style="position: relative;">
               <?php endif; ?>
               <?php if (!empty($merchant->image_url)): ?>
                  <img src="<?= htmlspecialchars($merchant->image_url, ENT_QUOTES, 'UTF-8') ?>" alt="">
               <?php else: ?>
                  <i class="fas fa-store header-merchant-fallback" aria-hidden="true"></i>
               <?php endif; ?>
               </a>
               <?php if (!empty($operationalStatus)): ?>
                  <span class="header-merchant-status-dot" data-merchant-id="<?= (int)$merchant->id ?>" aria-label="Open now" <?= $operationalStatus['status'] === 'open' ? '' : ' hidden' ?>></span>
               <?php endif; ?>
               <? if ($merchant->userIsOwner($this->user->id ?? 0)): ?>
                  <!-- Merchant Notification Badge (Updated by SystemStatePoller) -->
                  <span class="merchant-notification-badge badge red white-text" data-notification-badge data-merchant-id="<?= (int)$merchant->id ?>" style="position: absolute; top: -4px; right: -3px; font-size: 11px; font-weight: 700; min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; align-items: center; justify-content: center; <?= (int)$merchantNotificationCount > 0 ? 'display: flex;' : 'display: none;' ?>">
                     <?= min($merchantNotificationCount, 99) ?>
                  </span>
               <? endif; ?>
   </span>
</li>

<!-- Initialize SystemStatePoller for Both Notifications -->
<script>
   document.addEventListener('DOMContentLoaded', function() {
      // Only initialize poller if polling.js is loaded
      if (typeof SystemStatePoller !== 'undefined') {
         const merchantId = <?php echo (int)$merchant->id; ?>;
         const userId = <?php echo isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 0; ?>;

         if (merchantId && userId) {
            // Initialize unified poller that gets BOTH customer and merchant notifications
            // Only create one instance - reuse if already exists
            if (!window.systemStatePoller) {
               window.systemStatePoller = new SystemStatePoller('unified', userId);
               // Store merchant ID for the poller to use in API requests
               window.systemStatePoller.merchantId = merchantId;
            } else if (!window.systemStatePoller.merchantId) {
               // Update existing poller with merchant ID if not already set
               window.systemStatePoller.merchantId = merchantId;
            }
         }
      }
   });
</script>
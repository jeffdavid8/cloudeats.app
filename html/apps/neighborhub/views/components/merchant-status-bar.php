<?php
if (!defined('MB_RUNNING')) exit;
$merchant = $this->get('merchant', false);
if (
   $merchant
   && !empty($merchant->id)
) {
   $operationalStatus = Merchant::getOperationalStatus($merchant);
}

?>
<?php if ($merchant && in_array($this->get('view'), array('customer', 'merchant', 'public'))): ?>
<div
   role="status"
   data-merchant-id="<?= (int)$merchant->id ?>"
   data-status="<?= htmlspecialchars($operationalStatus['status'], ENT_QUOTES, 'UTF-8') ?>"
   data-can-schedule="<?= !empty(Merchant::canScheduleOrders($merchant)['allowed']) ? 'true' : 'false' ?>"
   class="nh-merchant-operational-status is-<?= $operationalStatus['status'] === 'open' ? 'open' : 'closed' ?><?= $operationalStatus['urgency'] ? ' is-' . htmlspecialchars($operationalStatus['urgency'], ENT_QUOTES, 'UTF-8') : '' ?>"
>
   <span class="nh-merchant-operational-dot" aria-hidden="true"></span>
   <strong data-status-label><?= htmlspecialchars($operationalStatus['label'], ENT_QUOTES, 'UTF-8') ?></strong>
   <span data-status-message><?= htmlspecialchars($operationalStatus['message'], ENT_QUOTES, 'UTF-8') ?></span>
</div>
<?php endif; ?>

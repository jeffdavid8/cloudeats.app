<?
if (!defined('MB_RUNNING')) exit;
?>
<? if (!$this->user->id):
  $dashboard_url = ($this->user) ? '/?app=neighborhub&view=customer&p=dashboard' : '/?app=neighborhub&view=public&p=dashboard';
  ?>
  <li>
    <a href="<?= $dashboard_url ?>"><i class="fas fa-receipt"></i> My CloudEats.app</a>
  </li>
<? endif; ?>
<li>
  <a href="/?app=vault"><i class="fab fa-btc"></i>My Vault</a>
</li>

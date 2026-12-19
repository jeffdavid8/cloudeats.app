<?
if (!defined('MB_RUNNING')) exit;

$app = App::getInstance('neighborhub');
$customer = $app->get('customer');
$hasCustomer = !empty($app->user->id) && is_object($customer)
  && (int)$customer->user_id === (int)$app->user->id;
$displayName = $hasCustomer ? (string)$customer->display_name : '';
$phone = $hasCustomer ? (string)$customer->phone : '';
?>

<style>
  .customer-settings-layout { display: flex; gap: 2rem; align-items: flex-start; }
  .customer-settings-nav { flex: 0 0 210px; }
  .customer-settings-nav a { display: block; padding: 0.75rem 1rem; }
  .customer-settings-content { flex: 1; min-width: 0; }
  .customer-settings-content section { padding-bottom: 2rem; scroll-margin-top: 6rem; }
  .customer-settings-content .input-field label { position: static; transform: none; display: block; }
  @media (max-width: 600px) {
    .customer-settings-layout { display: block; }
    .customer-settings-nav { margin-bottom: 2rem; }
  }
</style>

<div class="container" style="padding-top: 3rem;">
  <h4>Customer Settings</h4>
  <div class="customer-settings-layout">
    <div class="customer-settings-nav" role="navigation" aria-label="Customer settings sections">
      <a href="#customer-record">Customer record</a>
      <a href="#notification-settings">Notification settings</a>
      <a href="#data-deletion">Data deletion</a>
    </div>
    <div class="customer-settings-content">
      <section id="customer-record" aria-labelledby="customer-record-heading">
        <h5 id="customer-record-heading">Customer record</h5>
        <? if ($hasCustomer): ?>
          <p id="customer-settings-message" style="margin-bottom: 3rem;" role="status" aria-live="polite"></p>
          <form id="customer-settings-form" method="post" action="/?api=neighborhub&amp;action=update_customer_settings">
            <div class="input-field">
              <label for="customer-display-name">Display name</label>
              <input id="customer-display-name" name="display_name" type="text" maxlength="255" value="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="input-field">
              <label for="customer-phone">Phone number</label>
              <input id="customer-phone" name="phone" type="tel" maxlength="50" value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <button type="submit" class="btn waves-effect waves-light">Save customer record</button>
          </form>
          <div id="customer-delivery-locations">
            <h5>Delivery locations</h5>
            <p>The first location is used as your default at checkout.</p>
            <p id="customer-locations-message" role="status" aria-live="polite"></p>
            <div id="customer-locations-list"></div>
            <button type="button" id="customer-location-add" class="btn waves-effect waves-light" disabled>Add location</button>
            <button type="button" id="customer-locations-refresh" class="btn-flat waves-effect">Refresh locations</button>
          </div>
        <? elseif (empty($app->user->id)): ?>
          <p><a href="/?p=login&amp;return=<?= rawurlencode('?app=neighborhub&view=customer&p=settings') ?>">Sign in</a> to manage your customer record.</p>
        <? else: ?>
          <p role="alert">Your customer record is unavailable. Please try again later.</p>
        <? endif; ?>
      </section>

      <section id="notification-settings" aria-labelledby="notification-settings-heading">
        <h5 id="notification-settings-heading">Notification settings</h5>
        <p>Notification preferences are not available yet. You can view and manage your notifications in the notification center.</p>
        <a href="/?app=neighborhub&amp;view=customer&amp;p=notifications_center">Open notification center</a>
      </section>

      <section id="data-deletion" aria-labelledby="data-deletion-heading">
        <h5 id="data-deletion-heading">Data deletion</h5>
        <p>Request user data deletion</p>
        <form id="customer-data-deletion" method="post" action="">
          <input type="hidden" name="action" value="request_user_data_deletion">
          <button type="submit" class="btn waves-effect waves-light">Request User Data Deletion</button>
        </form>
      </section>
    </div>
  </div>
</div>

<? if ($hasCustomer) render('components/modals/customer_location_modal.php'); ?>

<script>
  $(document).ready(function() {
    $('#customer-settings-form').on('submit', function(e) {
      e.preventDefault();
      var $form = $(this);
      var $button = $form.find('button[type="submit"]');
      var $message = $('#customer-settings-message');
      $message.removeClass('red-text').text('');
      $button.prop('disabled', true);
      loading(4);
      mb.ajax({
        type: 'POST',
        url: $form.attr('action'),
        data: JSON.stringify({
          display_name: $form.find('[name="display_name"]').val(),
          phone: $form.find('[name="phone"]').val()
        }),
        dataType: 'json',
        statusCode: { 401: function() {} },
        success: function(response) {
          if (response.success) {
            $message.text(response.message);
            M.toast({ html: response.message, displayLength: 2500 });
          } else {
            $message.addClass('red-text').text(response.error || 'Could not save your customer record. Please try again.');
            M.toast({ html: response.error || 'Error', displayLength: 2500 });
          }
        },
        error: function(xhr) {
          var response = xhr.responseJSON;
          $message.addClass('red-text').text(response && response.error ? response.error : 'Could not save your customer record. Please try again.');
        },
        complete: function() {
          $button.prop('disabled', false);
          loading(0);
        }
      });
    });

    $('#customer-data-deletion').on('submit', function(e) {
      e.preventDefault();
      if (confirm('Are you sure you want to request user data deletion? This action cannot be undone.')) {
        loading(4);
        mb.ajax({
          type: 'GET',
          url: '/?api=neighborhub&action=delete_user_data',
          success: function(response) {
            loading(0);
            M.toast({
              html: response.success ? 'User data deletion requested!' : 'Error: ' + (response.error || 'Unable to request deletion.'),
              displayLength: 2500
            });
          },
          error: function() {
            loading(0);
            M.toast({ html: 'Error: Unable to request deletion.', displayLength: 2500 });
          }
        });
      }
    });
  });
</script>

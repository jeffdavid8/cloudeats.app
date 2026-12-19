<?php
if (!defined('MB_RUNNING')) exit;

$dashboardUrl = '/?app=neighborhub&view=customer&p=dashboard';
$checkoutOrderSaved = $this->get('checkout_order_saved', false);

if (isset($_SESSION[get_var('session_key')]) && get_var('action', false) == 'checkout_success') {
  $pendingOrder = $_SESSION[get_var('session_key')];
  $merchant_id = $pendingOrder['merchant_id'];
  $merchant = Merchant::getMerchantById($merchant_id);
  unset($_SESSION[get_var('session_key')]);
  if ($checkoutOrderSaved):
  ?>
  <script>
    $(document).ready(function() {
      if (!window.NHCart) {
        nh.merchant = <?= json_encode($merchant) ?>;
        window.NHCart = new ShoppingCart(nh.merchant);
      }
      NHCart.activeMerchantId = <?= ($merchant_id) ? $merchant_id : 'null' ?>;
      NHCart.clear();
      const url = new URL(window.location.href);
      url.searchParams.delete('action');
      url.searchParams.delete('session_key');
      window.history.replaceState(window.history.state, '', url.href);
      fireConfettiCannon();
    });
  </script>
  <?php
  endif;
}

?>

<style>
  .guest-dashboard {
    max-width: 1000px;
    padding-top: 3rem;
    padding-bottom: 4rem;
  }
  .guest-dashboard-intro {
    max-width: 700px;
    margin: 0 auto 2.5rem;
  }
  .guest-dashboard-actions {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin: 1.5rem 0;
  }
  .guest-dashboard .card-panel {
    height: 100%;
    border-radius: 8px;
  }
  .guest-dashboard .card-panel h2 {
    font-size: 1.3rem;
    margin-top: 1rem;
  }
  .guest-dashboard .card-panel i {
    font-size: 2rem;
  }
  .guest-dashboard-features {
    display: flex;
    flex-wrap: wrap;
  }
  .guest-dashboard-features .col {
    margin-bottom: 1rem;
  }
</style>

<main class="container guest-dashboard">
  <section class="guest-dashboard-intro center-align" aria-labelledby="guest-dashboard-heading">
    <h1 id="guest-dashboard-heading">Your Cloud Eats dashboard</h1>
    <p class="flow-text">Make ordering from your favorite local places even easier.</p>
    <?php if (empty($_SESSION['user'])): ?>
      <p>Sign in, or create an account and sign in, to save delivery locations and keep track of your orders.</p>
      <div class="guest-dashboard-actions">
        <a class="btn waves-effect waves-light teal darken-2 white-text" href="/?p=login&amp;return=<?= rawurlencode($dashboardUrl) ?>">Sign in</a>
        <button type="button" class="btn waves-effect waves-light teal darken-2 white-text btn-signup">Create account</button>
      </div>
    <?php else: ?>
      <p>Visit your dashboard to see your orders and manage your account.</p>
      <div class="guest-dashboard-actions">
        <a class="btn waves-effect waves-light teal darken-2 white-text" href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>">Go to my dashboard</a>
      </div>
    <?php endif; ?>
  </section>

  <section aria-label="Account benefits">
    <div class="row guest-dashboard-features">
      <div class="col s12 m4">
        <div class="card-panel white">
          <i class="fas fa-map-marker-alt teal-text" aria-hidden="true"></i>
          <h2>Save delivery locations</h2>
          <p>Keep your delivery addresses handy for future checkouts.</p>
        </div>
      </div>
      <div class="col s12 m4">
        <div class="card-panel white">
          <i class="fas fa-receipt teal-text" aria-hidden="true"></i>
          <h2>See your orders</h2>
          <p>Find orders placed while signed in and check their details and status.</p>
        </div>
      </div>
      <div class="col s12 m4">
        <div class="card-panel white">
          <i class="fas fa-redo teal-text" aria-hidden="true"></i>
          <h2>Order again</h2>
          <p>Reorder from your order history when you're ready for another favorite.</p>
        </div>
      </div>
    </div>
  </section>

  <div class="center-align">
    <p>You can still browse and order as a guest.</p>
    <a href="/?app=neighborhub&amp;view=customer&amp;p=onboarding">Explore local places</a>
  </div>
</main>
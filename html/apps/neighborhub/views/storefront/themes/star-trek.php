<?php
if (!defined('MB_RUNNING')) exit;

require __DIR__ . '/default.php';
?>
<style>
  body[data-storefront-theme="star-trek"],
  .nightMode body[data-storefront-theme="star-trek"] {
    --brand-bg: #080b14;
    --brand-card-bg: #161a29;
    --brand-text-main: #242337;
    --brand-text-muted: #4a4960;
    --brand-border: #9999ff;
    --brand-nav-bg: #080b14;
    --brand-nav-border: #ff9900;
    --brand-primary: #ffb05c;
    --brand-secondary: #9999ff;
    --brand-gold: #ffb05c;
    --brand-btn-add: #994e00;
    --brand-btn-add-hover: #b86100;
    --brand-pill-bg: #292e48;
  }

  .nightMode body[data-storefront-theme="star-trek"] {
    --brand-text-main: #f7f4ff;
    --brand-text-muted: #d3d5e8;
  }

  body[data-storefront-theme="star-trek"] .merchant-storefront-hero {
    background-color: #161a29;
    border: 0;
    border-left: 12px solid #ff9900;
    border-top: 6px solid #9999ff;
    border-radius: 48px 8px 8px 8px;
    color: #fff;
  }

  body[data-storefront-theme="star-trek"] .merchant-storefront-hero h1,
  body[data-storefront-theme="star-trek"] .merchant-storefront-hero p {
    color: #fff;
  }

  body[data-storefront-theme="star-trek"] .product-item-card,
  body[data-storefront-theme="star-trek"] .merchant-storefront-block,
  body[data-storefront-theme="star-trek"] .merchant-info-card,
  body[data-storefront-theme="star-trek"] .secondary-category-menu {
    background: #161a29 !important;
    color: #f7f4ff;
    border-top: 5px solid #cc99cc !important;
    border-radius: 24px 8px 8px 8px !important;
  }

  body[data-storefront-theme="star-trek"] .product-item-card .card-title.text-darken-4,
  body[data-storefront-theme="star-trek"] .merchant-storefront-block h3,
  body[data-storefront-theme="star-trek"] .merchant-info-card h4 {
    color: #ffb05c !important;
  }

  body[data-storefront-theme="star-trek"] .product-item-card p,
  body[data-storefront-theme="star-trek"] .merchant-storefront-block p,
  body[data-storefront-theme="star-trek"] .merchant-info-card p,
  body[data-storefront-theme="star-trek"] .merchant-info-card a,
  body[data-storefront-theme="star-trek"] .product-item-card .grey-text {
    color: #f7f4ff;
  }

  body[data-storefront-theme="star-trek"] .custom-section-title {
    color: #242337;
  }

  .nightMode body[data-storefront-theme="star-trek"] .custom-section-title {
    color: #ffb05c;
  }

  body[data-storefront-theme="star-trek"] .nh-add-standard-btn,
  body[data-storefront-theme="star-trek"] .nh-customize-trigger {
    border-radius: 999px;
  }
</style>

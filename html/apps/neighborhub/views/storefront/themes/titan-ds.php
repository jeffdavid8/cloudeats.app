<?php
if (!defined('MB_RUNNING')) exit;

require __DIR__ . '/default.php';
?>
<style>
  body[data-storefront-theme="titan-ds"] {
    --brand-bg: #e7eef0;
    --brand-card-bg: #f5f9fa;
    --brand-text-main: #142c38;
    --brand-text-muted: #405c69;
    --brand-border: #8fb2bc;
    --brand-nav-bg: #142c38;
    --brand-nav-border: #53c8d8;
    --brand-primary: #126277;
    --brand-secondary: #126277;
    --brand-gold: #b37819;
    --brand-btn-add: #126277;
    --brand-btn-add-hover: #0c495a;
    --brand-pill-bg: #d7e9ed;
  }

  .nightMode body[data-storefront-theme="titan-ds"] {
    --brand-bg: #09141b;
    --brand-card-bg: #142731;
    --brand-text-main: #e1f3f5;
    --brand-text-muted: #b1cbd2;
    --brand-border: #396773;
    --brand-nav-bg: #09141b;
    --brand-nav-border: #53c8d8;
    --brand-primary: #28728a;
    --brand-secondary: #8bdde7;
    --brand-gold: #f0bf6a;
    --brand-btn-add: #196278;
    --brand-btn-add-hover: #227c92;
    --brand-pill-bg: #1c3c49;
  }

  body[data-storefront-theme="titan-ds"] .merchant-storefront-hero {
    background-color: #122831;
    border: 1px solid #53aab7;
    border-left: 8px solid #53c8d8;
    border-radius: 4px 24px 4px 4px;
    box-shadow: inset 0 0 0 4px rgba(83, 200, 216, .08), 0 8px 24px rgba(9, 20, 27, .18);
  }

  body[data-storefront-theme="titan-ds"] .merchant-storefront-hero h1,
  body[data-storefront-theme="titan-ds"] .merchant-storefront-hero p {
    color: #f2fcff;
    text-shadow: 0 1px 3px #09141b;
  }

  body[data-storefront-theme="titan-ds"] .merchant-storefront-hero h1,
  body[data-storefront-theme="titan-ds"] .custom-section-title,
  body[data-storefront-theme="titan-ds"] .secondary-category-menu .menu-title {
    font-family: "Exo 2", "Segoe UI", sans-serif;
    letter-spacing: .04em;
  }

  body[data-storefront-theme="titan-ds"] .product-item-card,
  body[data-storefront-theme="titan-ds"] .merchant-storefront-block,
  body[data-storefront-theme="titan-ds"] .merchant-info-card,
  body[data-storefront-theme="titan-ds"] .secondary-category-menu {
    background: var(--brand-card-bg) !important;
    color: var(--brand-text-main);
    border: 1px solid var(--brand-border) !important;
    border-top: 4px solid #27899a !important;
    border-radius: 4px 16px 4px 4px !important;
  }

  body[data-storefront-theme="titan-ds"] .product-item-card .card-title.text-darken-4,
  body[data-storefront-theme="titan-ds"] .product-item-card .grey-text,
  body[data-storefront-theme="titan-ds"] .merchant-storefront-block h3,
  body[data-storefront-theme="titan-ds"] .merchant-info-card h4,
  body[data-storefront-theme="titan-ds"] .custom-section-title {
    color: var(--brand-text-main) !important;
  }

  body[data-storefront-theme="titan-ds"] .product-item-card p,
  body[data-storefront-theme="titan-ds"] .merchant-storefront-block p,
  body[data-storefront-theme="titan-ds"] .merchant-info-card p,
  body[data-storefront-theme="titan-ds"] .merchant-info-card a {
    color: var(--brand-text-main);
  }

  body[data-storefront-theme="titan-ds"] .nh-add-standard-btn,
  body[data-storefront-theme="titan-ds"] .nh-customize-trigger {
    border-radius: 4px 14px 4px 4px;
  }
</style>

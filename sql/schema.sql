
-- ============================================================================
-- CloudEats.app Database Schema
-- Generated from app install_db() functions
-- Last verified: 2026-11-23
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- MIGRATIONS TABLE (System)
-- ============================================================================
DROP TABLE IF EXISTS mb_schema_migrations;

CREATE TABLE IF NOT EXISTS mb_schema_migrations (
    app VARCHAR(64) NOT NULL,
    migration VARCHAR(190) NOT NULL,
    checksum CHAR(64) NOT NULL,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (app, migration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- ADMIN APP TABLES
-- ============================================================================

DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS permissions_registry;
DROP TABLE IF EXISTS user_permissions_map;
DROP TABLE IF EXISTS app_system_settings;

-- 👤 USER TABLE
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(180) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    picture VARCHAR(2048),
    oauth_provider VARCHAR(50),
    oauth_profile_url VARCHAR(2048),
    oauth_providers JSON NOT NULL,
    role VARCHAR(50) DEFAULT 'user',
    is_admin TINYINT DEFAULT 0,
    stripe_connect_id VARCHAR(255),
    active TINYINT DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT NULL,
    modified_at TIMESTAMP NULL DEFAULT NULL,
    last_login TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS permissions_registry (
    id INT AUTO_INCREMENT PRIMARY KEY,
    perm_key VARCHAR(180) UNIQUE NOT NULL, 
    title VARCHAR(255),
    description TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_permissions_map (
    user_id INT NOT NULL,
    perm_id INT NOT NULL,
    action VARCHAR(50) NOT NULL, 
    PRIMARY KEY (user_id, perm_id, action),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (perm_id) REFERENCES permissions_registry(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS app_system_settings (
    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_by VARCHAR(180) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- STITCH APP TABLES
-- ============================================================================

DROP TABLE IF EXISTS stitch_nexus;
DROP TABLE IF EXISTS vouches;
DROP TABLE IF EXISTS memory_anchors;
DROP TABLE IF EXISTS pasture_handshakes;

CREATE TABLE IF NOT EXISTS memory_anchors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) UNIQUE,
    content JSON NOT NULL, 
    lat DOUBLE,
    lng DOUBLE,
    projected_to DATETIME DEFAULT CURRENT_TIMESTAMP,
    architect_id INT NOT NULL,
    content_type VARCHAR(50) NOT NULL DEFAULT 'observation' CHECK (content_type IN ('stitch', 'observation', 'story', 'photo', 'ancestry_record', 'audio', 'philosophy', 'sovereign_truth', 'pure_heart', 'system_glitch')),
    status VARCHAR(20) DEFAULT 'active' CHECK (status IN ('active', 'disputed', 'verified', 'deleted')),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (architect_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vouches (
    id INT AUTO_INCREMENT PRIMARY KEY, 
    anchor_id INT NOT NULL,
    stitch_id VARCHAR(100) DEFAULT 'Architect',
    fidelity_score DECIMAL(3,2) DEFAULT 1.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (anchor_id) REFERENCES memory_anchors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stitch_nexus (
    stitch_id INT NOT NULL,
    nexus_id INT NOT NULL, 
    nexus_label VARCHAR(255) NOT NULL DEFAULT '', 
    weight FLOAT DEFAULT 1.0,
    last_accessed DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (stitch_id, nexus_id, nexus_label), 
    FOREIGN KEY (stitch_id) REFERENCES memory_anchors(id) ON DELETE CASCADE,
    FOREIGN KEY (nexus_id) REFERENCES memory_anchors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pasture_handshakes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(255) UNIQUE NOT NULL, 
    offer TEXT,
    answer TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Note: stitch_nexus already has PRIMARY KEY (stitch_id, nexus_id, nexus_label)
-- which creates indexes on those columns, so we don't create them separately

-- ============================================================================
-- NEIGHBORHUB APP TABLES
-- ============================================================================

DROP TABLE IF EXISTS neighborhub_delivery_tracking;
DROP TABLE IF EXISTS neighborhub_images;
DROP TABLE IF EXISTS neighborhub_order_items;
DROP TABLE IF EXISTS neighborhub_orders;
DROP TABLE IF EXISTS neighborhub_couriers;
DROP TABLE IF EXISTS neighborhub_products;
DROP TABLE IF EXISTS neighborhub_menus;
DROP TABLE IF EXISTS neighborhub_menu_categories;
DROP TABLE IF EXISTS neighborhub_menu_items;
DROP TABLE IF EXISTS neighborhub_merchant_users;
DROP TABLE IF EXISTS neighborhub_merchant_storefronts;
DROP TABLE IF EXISTS neighborhub_merchants;
DROP TABLE IF EXISTS neighborhub_customers;
DROP TABLE IF EXISTS neighborhub_registration_tokens;
DROP TABLE IF EXISTS neighborhub_registration_attempts;
DROP TABLE IF EXISTS neighborhub_webrtc_sessions;
DROP TABLE IF EXISTS neighborhub_usage_events;
DROP TABLE IF EXISTS neighborhub_pos_quotes;

CREATE TABLE neighborhub_merchants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    business_name VARCHAR(255) NOT NULL,
    description TEXT,
    keywords TEXT,
    store_hours TEXT,
    address TEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    zip_code VARCHAR(20),
    latitude DOUBLE,
    longitude DOUBLE,
    location POINT NOT NULL DEFAULT (ST_PointFromText('POINT(0 0)')),
    phone VARCHAR(50),
    email VARCHAR(255),
    messenger VARCHAR(255),
    website VARCHAR(255),
    facebook VARCHAR(255),
    google VARCHAR(255),
    image_url VARCHAR(2048),
    platform_flat_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    platform_fee_rate DECIMAL(10,2) NOT NULL DEFAULT 0.04,
    stripe_api_key TEXT,
    stripe_percent_fee DECIMAL(10,2),
    stripe_flat_fee DECIMAL(10,2),
    status VARCHAR(20) DEFAULT 'active' CHECK(status IN ('online', 'offline', 'active', 'paused', 'suspended', 'disabled')),
    sandbox_mode TINYINT DEFAULT 0 CHECK(sandbox_mode IN (0, 1)),
    delivery_assignment_mode VARCHAR(20) DEFAULT 'auto' CHECK(delivery_assignment_mode IN ('auto', 'manual', 'disabled')),
    delivery_max_distance DECIMAL(10,2) DEFAULT 7.00,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    display_name VARCHAR(255) NOT NULL,
    delivery_locations JSON NOT NULL,
    phone VARCHAR(50),
    terms_accepted_at DATETIME,
    order_notes TEXT,
    rating DECIMAL(3,2),
    status VARCHAR(20) DEFAULT 'active' CHECK(status IN ('active', 'paused', 'suspended', 'disabled')),
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_registration_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    token_hash CHAR(64) NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    verified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_neighborhub_registration_user (user_id),
    CONSTRAINT fk_neighborhub_registration_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_registration_attempts (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    ip_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_neighborhub_registration_attempt_ip_created (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_merchant_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    merchant_id INT NOT NULL,
    user_id INT NOT NULL,
    staff_role VARCHAR(20) DEFAULT 'clerk' CHECK(staff_role IN ('owner', 'staff', 'delivery', 'screen')),
    invited_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    joined_at DATETIME,
    status VARCHAR(20) DEFAULT 'pending' CHECK(status IN ('pending', 'active', 'inactive')),
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_merchant_user (merchant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    merchant_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    id_required TINYINT DEFAULT 0 CHECK(id_required IN (0, 1)),
    tags TEXT,
    sku VARCHAR(100) DEFAULT '',
    is_available TINYINT DEFAULT 1 CHECK(is_available IN (0, 1)),
    image_url VARCHAR(2048),
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS neighborhub_menus (
    id INT AUTO_INCREMENT PRIMARY KEY,
    merchant_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(20) DEFAULT 'inactive' CHECK(status IN ('active', 'inactive')),
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL DEFAULT (JSON_OBJECT()),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_merchant_menus (merchant_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS neighborhub_menu_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    menu_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(20) DEFAULT 'inactive' CHECK(status IN ('active', 'inactive')),
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL DEFAULT (JSON_OBJECT()),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (menu_id) REFERENCES neighborhub_menus(id) ON DELETE CASCADE,
    INDEX idx_menu_categories (menu_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS neighborhub_menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    product_id INT NOT NULL,
    override_price DECIMAL(10,2) DEFAULT NULL,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL DEFAULT (JSON_OBJECT()),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES neighborhub_menu_categories(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES neighborhub_products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_category_product (category_id, product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_couriers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    business_name VARCHAR(255),
    phone VARCHAR(50),
    vehicle_type VARCHAR(20) DEFAULT 'car' CHECK(vehicle_type IN ('bike', 'scooter', 'car', 'van', 'truck')),
    status VARCHAR(20) DEFAULT 'offline' CHECK(status IN ('available', 'on_delivery', 'offline')),
    latitude DOUBLE,
    longitude DOUBLE,
    location POINT NOT NULL DEFAULT (ST_PointFromText('POINT(0 0)')),
    last_location_update DATETIME,
    total_deliveries INT DEFAULT 0,
    rating DECIMAL(3,2),
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(100) UNIQUE NOT NULL,
    customer_id INT NOT NULL,
    merchant_id INT NOT NULL,
    courier_id INT,
    subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    processing_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    platform_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sales_tax DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tips DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(30) NOT NULL DEFAULT 'STRIPE',
    state VARCHAR(50) NOT NULL DEFAULT 'PENDING_CONFIRMATION',
    stripe_payment_intent_id VARCHAR(255),
    delivery_assignment_mode VARCHAR(20) DEFAULT 'auto' CHECK(delivery_assignment_mode IN ('auto', 'manual', 'disabled')),
    locked_by_courier_id INT,
    locked_at DATETIME,
    delivery_requested TINYINT DEFAULT 0 CHECK(delivery_requested IN (0, 1)),
    pickup_address TEXT,
    delivery_address TEXT,
    order_phone VARCHAR(50),
    order_notes TEXT,
    sandbox_mode TINYINT DEFAULT 0 CHECK(sandbox_mode IN (0, 1)),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME,
    ready_at DATETIME,
    picked_up_at DATETIME,
    delivered_at DATETIME,
    cancelled_at DATETIME,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP when merchant opens',
    scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')) COMMENT 'active=awaiting confirmation, confirmed=accepted by merchant, cancelled=customer cancelled',
    scheduled_reason VARCHAR(50) DEFAULT 'merchant_offline' CHECK(scheduled_reason IN ('merchant_offline', 'no_active_menu', 'customer_preference')) COMMENT 'Why order was scheduled',
    FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
    FOREIGN KEY (courier_id) REFERENCES neighborhub_couriers(id) ON DELETE SET NULL,
    FOREIGN KEY (locked_by_courier_id) REFERENCES neighborhub_couriers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    customer_notes VARCHAR(50),
    price_at_order DECIMAL(10,2) DEFAULT 0.00,
    subtotal DECIMAL(10,2) NOT NULL,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    FOREIGN KEY (order_id) REFERENCES neighborhub_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES neighborhub_products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_type VARCHAR(50) NOT NULL,
    parent_id INT NOT NULL,
    image_url VARCHAR(2048) NOT NULL,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    sort_order INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_delivery_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    courier_id INT NOT NULL,
    latitude DOUBLE,
    longitude DOUBLE,
    location POINT NOT NULL DEFAULT (ST_PointFromText('POINT(0 0)')),
    status_update VARCHAR(255),
    details JSON NOT NULL,
    type VARCHAR(50) DEFAULT 'default',
    meta JSON NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES neighborhub_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (courier_id) REFERENCES neighborhub_couriers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_webrtc_sessions (
    id int(11) NOT NULL AUTO_INCREMENT,
    session_id varchar(64) NOT NULL,
    initiator_role enum('admin','merchant','customer','courier') NOT NULL,
    initiator_id int(11) NOT NULL,
    target_role enum('admin','merchant','customer','courier') NOT NULL,
    target_id int(11) DEFAULT NULL,
    offer_sdp text DEFAULT NULL,
    answer_sdp text DEFAULT NULL,
    status enum('waiting','offered','answered','connected','closed') DEFAULT 'waiting',
    created_at datetime NOT NULL,
    updated_at datetime DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY idx_session_id (session_id),
    KEY idx_lookup (target_role, target_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS neighborhub_usage_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(64) NOT NULL,
    actor_role VARCHAR(16) NOT NULL DEFAULT 'guest',
    merchant_id INT DEFAULT NULL,
    properties JSON NOT NULL,
    dedupe_key CHAR(64) DEFAULT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nh_usage_created (created_at),
    INDEX idx_nh_usage_type_created (event_type, created_at),
    INDEX idx_nh_usage_merchant_created (merchant_id, created_at),
    CONSTRAINT fk_nh_usage_merchant FOREIGN KEY (merchant_id)
        REFERENCES neighborhub_merchants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_merchant_storefronts (
    id INT NOT NULL AUTO_INCREMENT,
    merchant_id INT NOT NULL,
    draft_config JSON NOT NULL,
    published_config JSON NOT NULL,
    draft_updated_at DATETIME DEFAULT NULL,
    published_at DATETIME DEFAULT NULL,
    updated_by INT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY unique_merchant_storefront (merchant_id),
    KEY idx_storefront_updated_by (updated_by),
    CONSTRAINT fk_storefront_merchant FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
    CONSTRAINT fk_storefront_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE neighborhub_pos_quotes (
    id CHAR(32) NOT NULL,
    merchant_id INT NOT NULL,
    created_by INT NOT NULL,
    request_hash CHAR(64) NOT NULL,
    quote_json JSON NOT NULL,
    payment_method VARCHAR(30) NOT NULL,
    sandbox_mode TINYINT NOT NULL,
    order_id INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pos_quote_order (order_id),
    KEY idx_pos_quotes_merchant (merchant_id, created_at),
    CONSTRAINT fk_pos_quotes_merchant FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
    CONSTRAINT fk_pos_quotes_order FOREIGN KEY (order_id) REFERENCES neighborhub_orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Additional indexes for neighborhub
DROP INDEX IF EXISTS idx_nh_merch_user ON neighborhub_merchants;
DROP INDEX IF EXISTS idx_nh_merch_status ON neighborhub_merchants;
DROP INDEX IF EXISTS idx_nh_cust_user ON neighborhub_customers;
DROP INDEX IF EXISTS idx_nh_cust_status ON neighborhub_customers;
DROP INDEX IF EXISTS idx_merchants_spatial ON neighborhub_merchants;
DROP INDEX IF EXISTS idx_tracking_spatial ON neighborhub_delivery_tracking;
DROP INDEX IF EXISTS idx_couriers_spatial ON neighborhub_couriers;
DROP INDEX IF EXISTS idx_nh_mu_user ON neighborhub_merchant_users;
DROP INDEX IF EXISTS idx_nh_mu_merch ON neighborhub_merchant_users;
DROP INDEX IF EXISTS idx_nh_prod_merch ON neighborhub_products;
DROP INDEX IF EXISTS idx_nh_orders_num ON neighborhub_orders;
DROP INDEX IF EXISTS idx_nh_orders_cust ON neighborhub_orders;
DROP INDEX IF EXISTS idx_nh_orders_merch ON neighborhub_orders;
DROP INDEX IF EXISTS idx_nh_orders_cour ON neighborhub_orders;
DROP INDEX IF EXISTS idx_nh_orders_state_time ON neighborhub_orders;
DROP INDEX IF EXISTS idx_nh_orders_scheduled ON neighborhub_orders;
DROP INDEX IF EXISTS idx_nh_cour_geo ON neighborhub_couriers;
DROP INDEX IF EXISTS idx_nh_track_order ON neighborhub_delivery_tracking;

CREATE INDEX idx_nh_merch_user ON neighborhub_merchants(user_id, status);
CREATE INDEX idx_nh_merch_status ON neighborhub_merchants(status);
CREATE INDEX idx_nh_cust_user ON neighborhub_customers(user_id, status);
CREATE INDEX idx_nh_cust_status ON neighborhub_customers(status);
CREATE SPATIAL INDEX idx_merchants_spatial ON neighborhub_merchants(location);
CREATE SPATIAL INDEX idx_tracking_spatial ON neighborhub_delivery_tracking(location);
CREATE SPATIAL INDEX idx_couriers_spatial ON neighborhub_couriers(location);
CREATE INDEX idx_nh_mu_user ON neighborhub_merchant_users(user_id, status);
CREATE INDEX idx_nh_mu_merch ON neighborhub_merchant_users(merchant_id, status);
CREATE INDEX idx_nh_prod_merch ON neighborhub_products(merchant_id, is_available);
CREATE INDEX idx_nh_orders_num ON neighborhub_orders(order_number);
CREATE INDEX idx_nh_orders_cust ON neighborhub_orders(customer_id, state);
CREATE INDEX idx_nh_orders_merch ON neighborhub_orders(merchant_id, state);
CREATE INDEX idx_nh_orders_cour ON neighborhub_orders(courier_id, state);
CREATE INDEX idx_nh_orders_state_time ON neighborhub_orders(state, created_at);
CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_status, scheduled_for);
CREATE INDEX idx_nh_cour_geo ON neighborhub_couriers(status, latitude, longitude);
CREATE INDEX idx_nh_track_order ON neighborhub_delivery_tracking(order_id, created_at);

-- ============================================================================
-- NOTIFICATIONS TABLES (Phase 2 - In-App Notifications)
-- ============================================================================

DROP TABLE IF EXISTS neighborhub_notifications;
DROP TABLE IF EXISTS neighborhub_notification_read_status;

-- 🔔 NOTIFICATIONS TABLE
-- Stores all notifications for merchants and customers
CREATE TABLE IF NOT EXISTS neighborhub_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) UNIQUE NOT NULL,
    recipient_id INT NOT NULL COMMENT 'User ID of the recipient (merchant user or customer)',
    recipient_type VARCHAR(20) NOT NULL COMMENT 'merchant or customer',
    notification_type VARCHAR(50) NOT NULL COMMENT 'scheduled_order_placed, scheduled_order_accepted, scheduled_order_rejected, order_ready, etc',
    order_id INT COMMENT 'Related order ID, if applicable',
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    action_url VARCHAR(2048) COMMENT 'URL to redirect to when clicked',
    icon VARCHAR(50) COMMENT 'icon-class or emoji',
    priority VARCHAR(20) DEFAULT 'normal' CHECK(priority IN ('low', 'normal', 'high', 'urgent')),
    status VARCHAR(20) DEFAULT 'unread' CHECK(status IN ('unread', 'read', 'dismissed', 'archived')),
    metadata JSON COMMENT 'Additional context (e.g., order_number, merchant_name, etc)',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    dismissed_at DATETIME NULL,
    expires_at DATETIME NULL COMMENT 'When notification should be auto-removed',
    FOREIGN KEY (order_id) REFERENCES neighborhub_orders(id) ON DELETE CASCADE,
    KEY idx_notif_recipient (recipient_id, recipient_type, status),
    KEY idx_notif_created (created_at DESC),
    KEY idx_notif_order (order_id),
    KEY idx_notif_unread (recipient_id, status, created_at),
    KEY idx_notif_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Additional indexes for notification queries
DROP INDEX IF EXISTS idx_notif_type ON neighborhub_notifications;
DROP INDEX IF EXISTS idx_notif_merchant_ordered ON neighborhub_notifications;
DROP INDEX IF EXISTS idx_notif_customer_ordered ON neighborhub_notifications;

CREATE INDEX idx_notif_type ON neighborhub_notifications(notification_type, created_at);
CREATE INDEX idx_notif_merchant_ordered ON neighborhub_notifications(recipient_id, created_at DESC);
CREATE INDEX idx_notif_customer_ordered ON neighborhub_notifications(recipient_id, created_at DESC);

SET FOREIGN_KEY_CHECKS = 1;


# Order Scheduling - Schema Update Guide

**Updated:** 2026-11-23  
**Applies To:** Neighborhub App Database Schema  
**File to Modify:** `/html/apps/neighborhub/neighborhub.app.php`

---

## Important: Neighborhub Uses PHP-Based Schema Installation

Unlike traditional migration files, the Neighborhub app defines its entire database schema in the **`neighborhub_install_db()` PHP function** (lines 1266-1600 in `neighborhub.app.php`).

This function is called by the `_install_db()` process and can be re-run at any time to reset/update the database schema.

---

## Schema Changes Required for Order Scheduling

### 1. Modify `CREATE TABLE neighborhub_orders` Statement

**Location:** `/html/apps/neighborhub/neighborhub.app.php` line ~1437-1486

**Current Section (Partial View):**
```php
CREATE TABLE neighborhub_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(100) UNIQUE NOT NULL,
  customer_id INT NOT NULL,
  merchant_id INT NOT NULL,
  courier_id INT,
  subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  -- ... other columns ...
  state VARCHAR(50) NOT NULL DEFAULT 'PENDING_CONFIRMATION',
  stripe_payment_intent_id VARCHAR(255),
  -- ... more columns ...
  cancelled_at DATETIME,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  type VARCHAR(50) DEFAULT 'default',
  meta JSON NOT NULL,
  FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
  -- ... other foreign keys ...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Required Changes:**

Add these two columns BEFORE the final closing `);`:

```sql
      scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP',
      scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')),
```

**Placement:** After `meta JSON NOT NULL,` and before the closing `);`

**Updated Example:**
```php
CREATE TABLE neighborhub_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  -- ... all existing columns ...
  meta JSON NOT NULL,
  scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP',
  scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')),
  FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
  -- ... other foreign keys ...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

---

### 2. Add Index for Scheduled Orders Query

**Location:** `/html/apps/neighborhub/neighborhub.app.php` line ~1573-1595 (after all CREATE TABLE statements)

**Current Section:**
```php
    CREATE INDEX idx_nh_orders_num ON neighborhub_orders(order_number);
    CREATE INDEX idx_nh_orders_cust ON neighborhub_orders(customer_id, state);
    CREATE INDEX idx_nh_orders_merch ON neighborhub_orders(merchant_id, state);
    CREATE INDEX idx_nh_orders_cour ON neighborhub_orders(courier_id, state);
    CREATE INDEX idx_nh_orders_state_time ON neighborhub_orders(state, created_at);
    CREATE INDEX idx_nh_cour_geo ON neighborhub_couriers(status, latitude, longitude);
    CREATE INDEX idx_nh_track_order ON neighborhub_delivery_tracking(order_id, created_at);
    ";
```

**Add This Line (before the closing `";`):**
```php
    CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_for, scheduled_status);
```

**Complete Updated Section:**
```php
    CREATE INDEX idx_nh_orders_num ON neighborhub_orders(order_number);
    CREATE INDEX idx_nh_orders_cust ON neighborhub_orders(customer_id, state);
    CREATE INDEX idx_nh_orders_merch ON neighborhub_orders(merchant_id, state);
    CREATE INDEX idx_nh_orders_cour ON neighborhub_orders(courier_id, state);
    CREATE INDEX idx_nh_orders_state_time ON neighborhub_orders(state, created_at);
    CREATE INDEX idx_nh_cour_geo ON neighborhub_couriers(status, latitude, longitude);
    CREATE INDEX idx_nh_track_order ON neighborhub_delivery_tracking(order_id, created_at);
    CREATE INDEX idx_nh_orders_scheduled ON neighborhub_orders(merchant_id, scheduled_for, scheduled_status);
    ";
```

---

## Applying Schema Changes

### Option 1: Fresh Installation (Development/Staging)
Simply re-run the installation:
1. Access admin panel: `/?app=admin`
2. Navigate to system tools
3. Click "Install DB" or similar
4. The `neighborhub_install_db()` function will execute with the new columns

### Option 2: Manual ALTER TABLE (Production)
If the database already exists and you're updating:

```sql
-- Connect to the database and run:

ALTER TABLE neighborhub_orders 
ADD COLUMN scheduled_for DATETIME NULL COMMENT 'When customer wants order fulfilled. NULL = ASAP' AFTER meta,
ADD COLUMN scheduled_status VARCHAR(20) DEFAULT 'active' CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed')) AFTER scheduled_for,
ADD INDEX idx_nh_orders_scheduled (merchant_id, scheduled_for, scheduled_status);
```

**Important:** Test this in staging first!

### Option 3: Safe Fallback (If ALTER Fails)
Backup and restore approach:
```sql
-- Backup existing orders
CREATE TABLE neighborhub_orders_backup AS SELECT * FROM neighborhub_orders;

-- Drop the table
DROP TABLE neighborhub_orders;

-- Call neighborhub_install_db() via PHP/admin panel to recreate with new schema
-- If using ALTER approach, restore data:
INSERT INTO neighborhub_orders SELECT * FROM neighborhub_orders_backup;
```

---

## Column Definitions

### `scheduled_for DATETIME NULL`

**Purpose:** Stores when the customer wants the order fulfilled

**Values:**
- `NULL` = Fulfill ASAP when merchant opens (default for scheduled orders)
- `2026-12-01 14:30:00` = Specific time customer selected
- Not set for immediate orders (merchant online at checkout)

**Used By:** 
- Query: `Order::getReadyToConfirm()` - Find orders where `scheduled_for <= NOW()`
- API: Schedule promotion when merchant comes online

---

### `scheduled_status VARCHAR(20)`

**Purpose:** Tracks the lifecycle of a scheduled order

**Values:**
- `'active'` = Scheduled order awaiting confirmation (default)
- `'confirmed'` = Merchant confirmed the scheduled order (promoted to PENDING_CONFIRMATION)
- `'cancelled'` = Customer or system cancelled the scheduled order

**State Machine:**
```
active → confirmed  (when merchant comes online)
active → cancelled  (when customer or system cancels)
confirmed → (follows normal order workflow)
```

---

## Index Details

**Index Name:** `idx_nh_orders_scheduled`

**Columns:** `(merchant_id, scheduled_for, scheduled_status)`

**Purpose:** Efficiently query scheduled orders ready for promotion

**Query Examples:**
```sql
-- Get all ACTIVE scheduled orders for a merchant ready to confirm (ASAP orders)
SELECT * FROM neighborhub_orders 
WHERE merchant_id = 12 
  AND scheduled_status = 'active' 
  AND (scheduled_for IS NULL OR scheduled_for <= NOW())
  AND state = 'SCHEDULED_PENDING'
ORDER BY created_at ASC;

-- Get all scheduled orders for a merchant on a specific date
SELECT * FROM neighborhub_orders 
WHERE merchant_id = 12 
  AND DATE(scheduled_for) = '2026-12-01'
  AND scheduled_status = 'active';
```

**Index Cardinality:** Medium (good for filtering by merchant + status + time range)

---

## Verification Steps

After applying schema changes, verify:

```sql
-- Check the columns exist
DESC neighborhub_orders;
-- Should show: scheduled_for DATETIME, scheduled_status VARCHAR(20)

-- Check the index exists
SHOW INDEX FROM neighborhub_orders WHERE Key_name = 'idx_nh_orders_scheduled';
-- Should show one row with columns: merchant_id, scheduled_for, scheduled_status

-- Check constraint (if supported)
SHOW CREATE TABLE neighborhub_orders;
-- Should show: CHECK(scheduled_status IN ('active', 'cancelled', 'confirmed'))
```

---

## Rollback Plan

If you need to revert these changes:

```sql
-- Remove index
ALTER TABLE neighborhub_orders DROP INDEX idx_nh_orders_scheduled;

-- Remove columns
ALTER TABLE neighborhub_orders 
DROP COLUMN scheduled_for,
DROP COLUMN scheduled_status;
```

Then update `neighborhub.app.php` to remove the lines you added.

---

## Notes

- **Backward Compatibility:** Existing orders (without `scheduled_for` values) will work fine - `NULL` values are safe
- **No Data Migration Needed:** This is a pure schema addition, no existing data affected
- **Performance:** Index is small and won't impact query performance
- **Testing:** Schema can be reset by calling `neighborhub_install_db()` multiple times during development

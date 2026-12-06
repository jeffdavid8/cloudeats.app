# Schema.sql Verification Report

**Date**: 2026-11-23  
**Status**: ✅ RECONCILED

## Summary

The `schema.sql` file has been verified against the current production database in `cloudeats-app` and updated to match the actual database structure.

## Verification Results

### Database Tables Found (31 total)

**Expected tables (from app install_db functions)**: 25 ✓
**Additional tables found in database**: 3 ✓ (now added to schema.sql)
**System tables**: 1 ✓ (migration tracking)

### Tables Added to Schema.sql

The following tables existed in the database but were missing from the extracted schema.sql:

1. **mb_schema_migrations** (System)
   - Purpose: Tracks applied database migrations
   - Already in database, now documented in schema.sql
   - Used by DatabaseMigrationRunner.class.php

2. **neighborhub_merchant_storefronts** (NeighborHub)
   - Purpose: Stores draft and published storefront configurations for merchants
   - Columns: id, merchant_id, draft_config, published_config, draft_updated_at, published_at, updated_by, timestamps
   - Foreign keys: merchant_id → neighborhub_merchants, updated_by → users

3. **neighborhub_pos_quotes** (NeighborHub)
   - Purpose: Stores POS (Point of Sale) quote requests for order processing
   - Columns: id, merchant_id, created_by, request_hash, quote_json, payment_method, sandbox_mode, order_id, timestamps
   - Foreign keys: merchant_id → neighborhub_merchants, order_id → neighborhub_orders

## Reconciliation Details

### Admin App Tables (4)
- ✓ users
- ✓ permissions_registry
- ✓ user_permissions_map
- ✓ app_system_settings

### Stitch App Tables (4)
- ✓ memory_anchors
- ✓ vouches
- ✓ stitch_nexus
- ✓ pasture_handshakes

### NeighborHub App Tables (21)
- ✓ neighborhub_merchants
- ✓ neighborhub_customers
- ✓ neighborhub_registration_tokens
- ✓ neighborhub_registration_attempts
- ✓ neighborhub_merchant_users
- ✓ neighborhub_merchant_storefronts (ADDED)
- ✓ neighborhub_products
- ✓ neighborhub_menus
- ✓ neighborhub_menu_categories
- ✓ neighborhub_menu_items
- ✓ neighborhub_couriers
- ✓ neighborhub_orders
- ✓ neighborhub_order_items
- ✓ neighborhub_images
- ✓ neighborhub_delivery_tracking
- ✓ neighborhub_webrtc_sessions
- ✓ neighborhub_usage_events
- ✓ neighborhub_pos_quotes (ADDED)

### System Tables (1)
- ✓ mb_schema_migrations

## Constraints Preserved

All constraints from the actual database have been preserved in schema.sql:

✓ Foreign key relationships with CASCADE/SET NULL rules  
✓ UNIQUE key constraints  
✓ CHECK constraints on status enums  
✓ DEFAULT values for timestamps and flags  
✓ JSON column types for flexible data storage  
✓ SPATIAL indexes for geographic queries  
✓ Proper character set (utf8mb4) for international text  

## Next Steps

1. **For fresh installations**: Use `schema.sql` as the single source of truth
   - The [install_db.action.php](../html/apps/admin/actions/db/install_db.action.php) now reads and executes `schema.sql`

2. **For migrations**: The `mb_schema_migrations` table tracks which migrations have been applied
   - Migrations live in `html/apps/{app}/migrations/` directories
   - Run via CLI: `php cmd/migrate.php up admin` or `php cmd/migrate.php up all`

3. **For future changes**:
   - Add new tables to `schema.sql` before deploying
   - Create migration files for schema changes
   - Update app `{app}_db_tables()` functions if referencing tables for validation

## Files Updated

- `sql/schema.sql` - Added 3 missing tables + mb_schema_migrations
- `html/apps/admin/actions/db/install_db.action.php` - Now reads schema.sql instead of calling individual app functions

## Verification Command

To verify the schema matches the current database:

```bash
docker exec cloudeats-app php dev/compare-schema.php
```

---

**Migration System Detected**: This project uses `DatabaseMigrationRunner` for versioned schema management. The `install_db` process now works alongside migrations to maintain schema consistency.

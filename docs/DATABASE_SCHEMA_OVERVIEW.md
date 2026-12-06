# Complete Database Schema Overview

**Last Updated**: 2026-11-23  
**Status**: Production (27 tables) + Holodeck (5 tables)

## Quick Summary

| Component | Tables | Location | Status |
|-----------|--------|----------|--------|
| **Production** | 27 | `sql/schema.sql` | ✅ Verified |
| **Holodeck** | 5 | `holodeck/migrations/` | ⚠️ In Progress |
| **Total** | 32 | Various | Documented |

---

## Production Database Schema (27 tables)

**File**: `sql/schema.sql`  
**Status**: ✅ Verified against actual database  

### Admin App (4 tables)
- `users` - User accounts
- `permissions_registry` - Permission definitions
- `user_permissions_map` - User-permission assignments
- `app_system_settings` - System configuration

### Stitch App (4 tables)
- `memory_anchors` - Core data records
- `vouches` - Confidence scoring
- `stitch_nexus` - Relationship mappings
- `pasture_handshakes` - WebRTC sessions

### NeighborHub App (18 tables)
- **Merchants**: merchants, merchant_users, merchant_storefronts
- **Customers**: customers, registration_tokens, registration_attempts
- **Products**: products, menus, menu_categories, menu_items
- **Orders**: orders, order_items, delivery_tracking
- **Delivery**: couriers, pos_quotes
- **Media**: images
- **Communication**: webrtc_sessions
- **Analytics**: usage_events

### System (1 table)
- `mb_schema_migrations` - Migration tracking

---

## Holodeck Simulation Database (5 tables)

**Files**: 
- Schema: `sql/holodeck-results-schema.sql`
- Docs: `HOLODECK_DATABASE_SCHEMA.md`
- Migrations: `holodeck/migrations/`
- Status: ⚠️ Implementation started (not production-ready)

### Core Tables
- `holodeck_runs` - Simulation run records
- `holodeck_events` - Step-by-step event log
- `holodeck_stop_requests` - Stop request tracking
- `holodeck_resource_intents` - Docker resource tracking
- `holodeck_container_receipts` - Container ID recording

### Key Characteristics
- **Isolated**: Completely separate MySQL 8.0 container
- **Safe**: Cannot affect production database
- **Purpose**: Records simulation test results
- **Deployment**: Requires separate Docker composition

---

## Installation & Deployment

### Production Database

```bash
# 1. Install via web interface
Navigate to: /?app=admin&p=install_db
Click "Install Database" button

# 2. Or use migrations CLI
php cmd/migrate.php up all

# 3. Or install directly
docker exec app_container mysql < sql/schema.sql
```

### Holodeck Database

```bash
# 1. Run preview (creates isolated containers)
php cmd/holodeck.php --run-preview

# 2. Check prerequisites
php cmd/holodeck.php --check-preview

# 3. Quick validation
php cmd/holodeck.php --quick-check
```

---

## Database Relationships

### Production (Simplified)
```
users
├─ permissions_registry (via user_permissions_map)
├─ neighborhub_merchants
├─ neighborhub_customers
├─ neighborhub_couriers
├─ memory_anchors (Stitch)
└─ app_system_settings

neighborhub_merchants
├─ products
├─ menus
├─ orders
└─ merchant_storefronts (via user_id)

neighborhub_orders
├─ order_items
├─ customers
├─ couriers
└─ delivery_tracking
```

### Holodeck (Simplified)
```
holodeck_runs
├─ holodeck_events (many)
├─ holodeck_stop_requests (optional)
└─ holodeck_resource_intents
   └─ holodeck_container_receipts
```

---

## Constraints & Features

### Production Database
✓ All CHECK constraints on enums  
✓ CASCADE/SET NULL foreign key rules  
✓ UNIQUE and composite key constraints  
✓ SPATIAL indexes for geo-queries  
✓ JSON columns for flexible data  
✓ DEFAULT values for timestamps  
✓ utf8mb4 character set  

### Holodeck Database
✓ Composite primary keys  
✓ CASCADE delete on run deletion  
✓ UNIQUE resource names  
✓ Check constraints on status enums  

---

## Migration System

### Production App Migrations
**Location**: `html/apps/{app}/migrations/`  
**Management**: `cmd/migrate.php`  
**Status**: Active (registered with system)

```bash
# View status
php cmd/migrate.php status

# Apply all
php cmd/migrate.php up all

# Apply specific app
php cmd/migrate.php up admin
```

### Holodeck Migrations
**Location**: `holodeck/migrations/`  
**Management**: Separate (not via cmd/migrate.php yet)  
**Execution**: Via `cmd/holodeck.php --run-preview`

**Migration Files**:
1. `20261116230000_baseline.php` - Runs and events tables
2. `20261117100000_stop_requests.php` - Stop request tracking
3. `20261117113000_worker_failures.php` - Failure codes column
4. `20261117140000_worker_claims.php` - Worker claim column
5. `20261117150000_resource_intents.php` - Resource tracking
6. `20261117160000_container_receipts.php` - Container receipts

---

## Verification

### Production Database
```bash
# View all tables
php dev/validate-schema.php

# Compare with actual DB
docker exec cloudeats-app php dev/compare-schema.php
```

### Holodeck Database
```bash
# Run unit tests
vendor/bin/phpunit tests/Unit/HolodeckResultsMigrationTest.php

# Run integration tests (MySQL only)
vendor/bin/phpunit tests/Integration/HolodeckResultsMySqlMigrationTest.php

# Quick validation
php cmd/holodeck.php --quick-check
```

---

## Important Notes

### Production Considerations
- schema.sql is the authoritative definition
- All 27 tables verified against actual database
- Constraints, indexes, and data types preserved exactly
- Used for fresh installations and baseline setup

### Holodeck Considerations
- **Never point migrations at production database**
- Uses completely isolated Docker containers
- Separate database sockets prevent connection conflicts
- Safe to run repeatedly without data loss
- Status: Implementation in progress (not ready for production use)

### Both Systems
- Independent database schemas
- Independent migration systems
- Independent deployment mechanisms
- No cross-contamination risk

---

## Troubleshooting

### Production
**Q: Table doesn't exist?**  
A: Run install_db.action.php to create all tables

**Q: Get FK constraint error?**  
A: Ensure parent tables exist first (drop order matters)

**Q: Need to reset database?**  
A: schema.sql includes DROP statements for clean restart

### Holodeck
**Q: Containers not cleaning up?**  
A: Check Docker manually, some resources may remain

**Q: Can't run --run-preview?**  
A: Run --check-preview first to verify prerequisites

**Q: Tests skipped?**  
A: Use --quick-check instead (doesn't require Docker)

---

## Documentation Files

| File | Purpose |
|------|---------|
| `sql/schema.sql` | Production database schema (27 tables) |
| `sql/holodeck-results-schema.sql` | Holodeck results database (5 tables) |
| `SCHEMA_CONSOLIDATION_COMPLETE.md` | Comprehensive consolidation guide |
| `SCHEMA_MANAGEMENT_QUICKREF.md` | Quick reference for schema operations |
| `SCHEMA_VERIFICATION_REPORT.md` | Verification and reconciliation report |
| `HOLODECK_DATABASE_SCHEMA.md` | Holodeck-specific documentation |
| `docs/developer/holodeck.plan.md` | Holodeck implementation plan |
| `README.md` | General project documentation |

---

**Status**: ✅ Complete, verified, and documented  
**Last Verified**: 2026-11-23  
**Next Review**: After next major feature deployment

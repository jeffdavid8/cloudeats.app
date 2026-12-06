# Quick Reference - Schema Management

## What Changed?

**Before**: Schema scattered across 3 app `install_db()` functions  
**After**: Unified in `sql/schema.sql`, executed by `install_db.action.php`

## Files Modified

1. **`sql/schema.sql`** (455 lines)
   - Now contains all 27 table definitions
   - Added: mb_schema_migrations, neighborhub_merchant_storefronts, neighborhub_pos_quotes
   - Single source of truth

2. **`html/apps/admin/actions/db/install_db.action.php`**
   - Now reads schema.sql instead of calling app functions
   - Better logging and error handling

## Database Tables (27 total)

```
Admin (4):        users, permissions_registry, user_permissions_map, app_system_settings
Stitch (4):       memory_anchors, vouches, stitch_nexus, pasture_handshakes
NeighborHub (18): merchants, customers, products, orders, couriers, delivery_tracking, 
                  menus, images, webrtc_sessions, usage_events, pos_quotes, storefronts, ...
System (1):       mb_schema_migrations
```

## Installing Database

```
1. Go to: https://cloudeats.app.local/?app=admin&p=install_db
2. Click "Install Database" button
3. Schema.sql is executed
4. All tables created
5. See execution log with results
```

## Adding New Tables

**Step 1**: Add to `sql/schema.sql`
```sql
CREATE TABLE IF NOT EXISTS new_table (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Step 2**: Create migration file (if needed for versioning)
```
html/apps/{app}/migrations/{timestamp}_{description}.php
```

**Step 3**: Update app's `{app}_db_tables()` function (if it lists tables)

## Verification

Check that schema.sql is correct:
```bash
php dev/validate-schema.php
```

## Troubleshooting

**Q: Got error about missing table?**  
A: Run install_db.action.php to create all tables from schema.sql

**Q: schema.sql not found?**  
A: File should be at: `C:/docker-dev/cloudeats.app/sql/schema.sql`

**Q: Need to drop and recreate tables?**  
A: schema.sql includes DROP statements for clean installs

**Q: Using migrations?**  
A: Migrations go in `html/apps/{app}/migrations/`  
   Run: `php cmd/migrate.php up {app}`

## Key Points

✓ schema.sql is authoritative schema definition  
✓ All constraints preserved (CHECK, FK, UNIQUE, indexes)  
✓ 27 tables documented and verified  
✓ 3 missing tables were found and added  
✓ Works with DatabaseMigrationRunner for versioning  
✓ Single execution point for clean installations  

---

**More Info**: See SCHEMA_CONSOLIDATION_COMPLETE.md

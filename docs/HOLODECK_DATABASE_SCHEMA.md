# Holodeck Database Schema

**Status**: Implementation started, not yet production-ready  
**Database**: Results database (separate from production)  
**Location**: `holodeck/migrations/` (not in app migrations)

## Overview

Holodeck is a simulation framework for testing NeighborHub workflows before production launch. It uses **two isolated MySQL 8.0 databases**:

1. **IMITATION Database** - Runs with production schema (clone of production DB)
2. **RESULTS Database** - Records test runs and outcomes (this schema)

## Results Database Tables

### Central Table: `holodeck_runs`

Tracks individual simulation runs.

```
Columns:
  • id (CHAR 32) - UUID primary key
  • scenario_id - Which scenario was run
  • scenario_version - Version of the scenario
  • seed - Random seed for reproducibility
  • parameters - JSON simulation parameters
  • environment_id - Target environment identifier
  • initiated_by - User/system that started the run
  • status - Enum: queued, running, passed, failed, cancelled, infrastructure_error
  • failure_codes - Comma-separated failure codes (nullable)
  • worker_claim - Worker ID that claimed the run (nullable)
  • created_at - When the run was created
  • started_at - When execution started (nullable)
  • finished_at - When execution finished (nullable)

Indexes:
  • PRIMARY KEY (id)
  • idx_holodeck_runs_created (on created_at)

Constraints:
  • CHECK (status IN ('queued', 'running', 'passed', 'failed', 'cancelled', 'infrastructure_error'))
```

### Event Log: `holodeck_events`

Records each step/assertion that occurred during a run.

```
Columns:
  • id (CHAR 32) - Event UUID
  • run_id (CHAR 32) - Foreign key to holodeck_runs
  • sequence_number - Sequential order within run
  • step_id - Scenario step identifier
  • event_type - Type of event (request, assertion, state_change, etc.)
  • status - Event result (pass, fail, error, skipped)
  • occurred_at - Timestamp of the event
  • message - Description of what happened
  • expected - What was expected (nullable)
  • actual - What actually occurred (nullable)

Indexes:
  • PRIMARY KEY (id)
  • UNIQUE KEY (run_id, sequence_number)

Constraints:
  • FOREIGN KEY (run_id) REFERENCES holodeck_runs(id) ON DELETE CASCADE
```

### Stop Requests: `holodeck_stop_requests`

Records when a user requested a run to stop (optional).

```
Columns:
  • run_id (CHAR 32) - Foreign key to holodeck_runs (also PRIMARY KEY)
  • requested_by - User who requested the stop
  • requested_at - When the stop was requested

Constraints:
  • PRIMARY KEY (run_id)
  • FOREIGN KEY (run_id) REFERENCES holodeck_runs(id) ON DELETE CASCADE
```

### Resource Tracking: `holodeck_resource_intents`

Records what Docker resources the run intended to create.

```
Columns:
  • run_id (CHAR 32) - Foreign key to holodeck_runs
  • slot - Resource slot identifier (e.g., 'worker-1', 'db-1')
  • resource_name - Name of the Docker resource
  • created_at - When the intent was recorded

Indexes:
  • PRIMARY KEY (run_id, slot)
  • UNIQUE KEY (resource_name)

Constraints:
  • FOREIGN KEY (run_id) REFERENCES holodeck_runs(id)
```

### Container Receipts: `holodeck_container_receipts`

Records what Docker containers were actually created for a run.

```
Columns:
  • run_id (CHAR 32) - Foreign key to holodeck_runs
  • slot - Resource slot identifier
  • container_id - Docker container ID
  • recorded_at - When the container was recorded

Constraints:
  • PRIMARY KEY (run_id, slot)
  • FOREIGN KEY (run_id, slot) REFERENCES holodeck_resource_intents(run_id, slot)
```

## Database Relationships

```
holodeck_runs (central hub)
│
├─→ holodeck_events (many)
│   └─ Each run has many events
│      Deleted with run (CASCADE)
│
├─→ holodeck_stop_requests (zero or one)
│   └─ Optional stop request
│      Deleted with run (CASCADE)
│
└─→ holodeck_resource_intents (many)
    └─ Each resource intention
       └─→ holodeck_container_receipts (one)
           └─ Each resource has one actual container
```

## Migrations

Holodeck migrations are stored in `holodeck/migrations/`:

| File | Description | Tables |
|------|-------------|--------|
| `20261116230000_baseline.php` | Creates core run and event tables | holodeck_runs, holodeck_events |
| `20261117100000_stop_requests.php` | Adds stop request tracking | holodeck_stop_requests |
| `20261117113000_worker_failures.php` | Adds failure_codes column | (alters holodeck_runs) |
| `20261117140000_worker_claims.php` | Adds worker_claim column | (alters holodeck_runs) |
| `20261117150000_resource_intents.php` | Adds resource tracking | holodeck_resource_intents |
| `20261117160000_container_receipts.php` | Adds container receipts | holodeck_container_receipts |

## Important Differences from Production Schema

### Not in Application Migrations
- Located in `holodeck/migrations/` NOT `html/apps/*/migrations/`
- Not registered with `cmd/migrate.php`
- Safe: Cannot accidentally be applied to production database

### Completely Isolated
- Uses separate MySQL 8.0 Docker container
- Own dedicated database socket: `/var/run/holodeck-results/mysqld.sock`
- No shared data volumes with production

### Two Databases in Docker
When running holodeck via `php cmd/holodeck.php --run-preview`:

1. **Imitation database** (`holodeck-imitation`)
   - Has production schema (imitation-schema-initializer.php)
   - Gets populated with test fixture data
   - Application under test reads/writes to this

2. **Results database** (`holodeck-results`)
   - Has holodeck results schema (this file)
   - Records what happened during the test
   - Used for reporting and analysis

## Usage

### Running Tests
```bash
php cmd/holodeck.php --run-preview
```

This:
1. Creates isolated Docker containers with both databases
2. Initializes imitation database with test fixtures
3. Runs scenario against imitation database
4. Records results in results database
5. Reports pass/fail with detailed events
6. Cleans up containers

### Checking Prerequisites
```bash
php cmd/holodeck.php --check-preview
```

Verifies Docker, MySQL, and PHP are available.

### Admin Preview
Navigate to: `/?app=admin&p=holodeck`

Shows preview page with:
- Copy buttons for test commands
- Does NOT actually run tests
- Does NOT connect to results database

## Schema File

A complete SQL schema definition is provided at: `sql/holodeck-results-schema.sql`

This contains all CREATE TABLE statements for the results database.

## Verification

The schema is verified by tests:
- `tests/Unit/HolodeckResultsMigrationTest.php` - SQLite verification
- `tests/Integration/HolodeckResultsMySqlMigrationTest.php` - MySQL verification against isolated test database

**Important**: Never point these tests at a production database.

## Status

**NOT Production Ready**
- ✓ Schema migration infrastructure
- ✓ Results database structure
- ✓ Docker isolation
- ✗ Scenario runner (in progress)
- ✗ Full admin interface (not started)
- ✗ Production workflow (not started)

## Next Steps

1. Implement scenario runner
2. Create admin dashboard for viewing runs
3. Add scenario management interface
4. Integrate with CI/CD pipeline
5. Add payment simulation
6. Add notification testing

---

**See Also**:
- `docs/developer/holodeck.plan.md` - Full implementation plan
- `holodeck/compose.yaml` - Docker configuration
- `holodeck/migrations/` - Migration files
- `holodeck/fixtures/` - Test fixture data

-- ============================================================================
-- Holodeck Results Database Schema
-- Location: holodeck/migrations/
-- Purpose: Records simulation runs and test results
-- Database: Separate isolated MySQL 8.0 (not shared with production)
-- ============================================================================

-- Migration: 20261116230000_baseline.php
CREATE TABLE IF NOT EXISTS holodeck_runs (
    id CHAR(32) NOT NULL PRIMARY KEY,
    scenario_id VARCHAR(128) NOT NULL,
    scenario_version VARCHAR(64) NOT NULL,
    seed VARCHAR(128) NOT NULL,
    parameters TEXT NOT NULL,
    environment_id VARCHAR(128) NOT NULL,
    initiated_by VARCHAR(128) NOT NULL,
    status VARCHAR(32) NOT NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    CHECK (status IN ('queued', 'running', 'passed', 'failed', 'cancelled', 'infrastructure_error'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS holodeck_events (
    id CHAR(32) NOT NULL PRIMARY KEY,
    run_id CHAR(32) NOT NULL,
    sequence_number INTEGER NOT NULL,
    occurred_at DATETIME NOT NULL,
    step_id VARCHAR(128) NOT NULL,
    event_type VARCHAR(64) NOT NULL,
    status VARCHAR(32) NOT NULL,
    message TEXT NOT NULL,
    expected TEXT NULL,
    actual TEXT NULL,
    UNIQUE (run_id, sequence_number),
    FOREIGN KEY (run_id) REFERENCES holodeck_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_holodeck_runs_created ON holodeck_runs (created_at);

-- Migration: 20261117100000_stop_requests.php
CREATE TABLE IF NOT EXISTS holodeck_stop_requests (
    run_id CHAR(32) NOT NULL PRIMARY KEY,
    requested_by VARCHAR(128) NOT NULL,
    requested_at DATETIME NOT NULL,
    FOREIGN KEY (run_id) REFERENCES holodeck_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migration: 20261117113000_worker_failures.php
-- ALTER TABLE holodeck_runs ADD COLUMN failure_codes VARCHAR(255) NULL;

-- Migration: 20261117140000_worker_claims.php
-- ALTER TABLE holodeck_runs ADD COLUMN worker_claim CHAR(32) NULL;

-- Migration: 20261117150000_resource_intents.php
CREATE TABLE IF NOT EXISTS holodeck_resource_intents (
    run_id CHAR(32) NOT NULL,
    slot VARCHAR(32) NOT NULL,
    resource_name VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (run_id, slot),
    UNIQUE (resource_name),
    FOREIGN KEY (run_id) REFERENCES holodeck_runs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migration: 20261117160000_container_receipts.php
CREATE TABLE IF NOT EXISTS holodeck_container_receipts (
    run_id CHAR(32) NOT NULL,
    slot VARCHAR(32) NOT NULL,
    container_id CHAR(64) NOT NULL,
    recorded_at DATETIME NOT NULL,
    PRIMARY KEY (run_id, slot),
    FOREIGN KEY (run_id, slot) REFERENCES holodeck_resource_intents(run_id, slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- TABLE RELATIONSHIPS
-- ============================================================================
-- holodeck_runs
--   ├─ holodeck_events (many-to-one, CASCADE delete)
--   ├─ holodeck_stop_requests (one-to-one optional, CASCADE delete)
--   └─ holodeck_resource_intents (one-to-many)
--      └─ holodeck_container_receipts (one-to-one composite FK)

-- ============================================================================
-- NOTES
-- ============================================================================
-- • This schema is for the RESULTS database only
-- • A separate IMITATION database uses the production schema
-- • Both databases are created with isolated Docker containers
-- • Never applies to production database (separate migrations/ location)
-- • Use: php cmd/holodeck.php --run-preview to execute scenarios
-- ============================================================================

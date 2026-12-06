<?php

return [
    'tables' => ['holodeck_runs', 'holodeck_events'],
    'up' => static function (PDO $db): void {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Holodeck results schema does not support PDO driver '{$driver}'.");
        }

        $db->exec(
            "CREATE TABLE holodeck_runs (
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
            )"
        );
        $db->exec(
            "CREATE TABLE holodeck_events (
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
            )"
        );
        $db->exec('CREATE INDEX idx_holodeck_runs_created ON holodeck_runs (created_at)');
    },
    'verify' => static function (PDO $db): void {
        DatabaseMigrationRunner::assertSchema($db, [
            'holodeck_runs' => [
                'id', 'scenario_id', 'scenario_version', 'seed', 'parameters', 'environment_id',
                'initiated_by', 'status', 'created_at', 'started_at', 'finished_at',
            ],
            'holodeck_events' => [
                'id', 'run_id', 'sequence_number', 'occurred_at', 'step_id',
                'event_type', 'status', 'message', 'expected', 'actual',
            ],
        ], [
            'holodeck_events' => [['run_id', 'holodeck_runs', 'id']],
        ]);
    },
];

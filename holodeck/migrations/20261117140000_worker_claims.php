<?php

return [
    'up' => static function (PDO $db): void {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Holodeck results schema does not support PDO driver '{$driver}'.");
        }
        $db->exec('ALTER TABLE holodeck_runs ADD COLUMN worker_claim CHAR(32) NULL');
    },
    'verify' => static function (PDO $db): void {
        DatabaseMigrationRunner::assertSchema($db, [
            'holodeck_runs' => [
                'id', 'scenario_id', 'scenario_version', 'seed', 'parameters', 'environment_id',
                'initiated_by', 'status', 'created_at', 'started_at', 'finished_at', 'failure_codes', 'worker_claim',
            ],
        ]);
    },
];

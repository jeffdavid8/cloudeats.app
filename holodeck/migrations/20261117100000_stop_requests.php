<?php

return [
    'tables' => ['holodeck_stop_requests'],
    'up' => static function (PDO $db): void {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Holodeck results schema does not support PDO driver '{$driver}'.");
        }
        $db->exec(
            "CREATE TABLE holodeck_stop_requests (
                run_id CHAR(32) NOT NULL PRIMARY KEY,
                requested_by VARCHAR(128) NOT NULL,
                requested_at DATETIME NOT NULL,
                FOREIGN KEY (run_id) REFERENCES holodeck_runs(id) ON DELETE CASCADE
            )"
        );
    },
    'verify' => static function (PDO $db): void {
        DatabaseMigrationRunner::assertSchema($db, [
            'holodeck_stop_requests' => ['run_id', 'requested_by', 'requested_at'],
        ], [
            'holodeck_stop_requests' => [['run_id', 'holodeck_runs', 'id']],
        ]);
    },
];

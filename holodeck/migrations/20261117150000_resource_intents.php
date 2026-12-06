<?php

return [
    'tables' => ['holodeck_resource_intents'],
    'up' => static function (PDO $db): void {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Holodeck results schema does not support PDO driver '{$driver}'.");
        }
        $db->exec(
            "CREATE TABLE holodeck_resource_intents (
                run_id CHAR(32) NOT NULL,
                slot VARCHAR(32) NOT NULL,
                resource_name VARCHAR(80) NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (run_id, slot),
                UNIQUE (resource_name),
                FOREIGN KEY (run_id) REFERENCES holodeck_runs(id)
            )"
        );
    },
    'verify' => static function (PDO $db): void {
        DatabaseMigrationRunner::assertSchema($db, [
            'holodeck_resource_intents' => ['run_id', 'slot', 'resource_name', 'created_at'],
        ], [
            'holodeck_resource_intents' => [['run_id', 'holodeck_runs', 'id']],
        ]);
    },
];

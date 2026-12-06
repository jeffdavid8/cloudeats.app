<?php

return [
    'tables' => ['holodeck_container_receipts'],
    'up' => static function (PDO $db): void {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Holodeck results schema does not support PDO driver '{$driver}'.");
        }
        $db->exec(
            "CREATE TABLE holodeck_container_receipts (
                run_id CHAR(32) NOT NULL,
                slot VARCHAR(32) NOT NULL,
                container_id CHAR(64) NOT NULL,
                recorded_at DATETIME NOT NULL,
                PRIMARY KEY (run_id, slot),
                FOREIGN KEY (run_id, slot) REFERENCES holodeck_resource_intents(run_id, slot)
            )"
        );
    },
    'verify' => static function (PDO $db): void {
        DatabaseMigrationRunner::assertSchema($db, [
            'holodeck_container_receipts' => ['run_id', 'slot', 'container_id', 'recorded_at'],
        ], [
            'holodeck_container_receipts' => [
                ['run_id', 'holodeck_resource_intents', 'run_id'],
                ['slot', 'holodeck_resource_intents', 'slot'],
            ],
        ]);
    },
];

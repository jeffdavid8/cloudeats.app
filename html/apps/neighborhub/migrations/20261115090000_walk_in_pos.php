<?php

return [
    'up' => static function (PDO $db): void {
        $columns = $db->query('SHOW COLUMNS FROM neighborhub_orders')->fetchAll(PDO::FETCH_ASSOC);
        $byName = [];
        foreach ($columns as $column) {
            $byName[$column['Field']] = $column;
        }
        if (!isset($byName['customer_id'], $byName['payment_method'])) {
            throw new RuntimeException('The expected Neighborhub order schema is missing.');
        }
        if ($byName['customer_id']['Null'] !== 'YES') {
            if (strtolower($byName['customer_id']['Type']) !== 'int') {
                throw new RuntimeException('Unexpected customer_id type; review the migration manually.');
            }
            $db->exec('ALTER TABLE neighborhub_orders MODIFY customer_id INT NULL');
        }
        foreach ([
            'order_type' => "VARCHAR(30) NOT NULL DEFAULT 'ONLINE'",
            'payment_status' => "VARCHAR(30) NOT NULL DEFAULT 'UNTRACKED'",
            'payment_recorded_by' => 'INT NULL',
        ] as $name => $definition) {
            if (!isset($byName[$name])) {
                $db->exec("ALTER TABLE neighborhub_orders ADD COLUMN $name $definition");
            }
        }
        $db->exec(
            "CREATE TABLE IF NOT EXISTS neighborhub_pos_quotes (
                id CHAR(32) NOT NULL PRIMARY KEY,
                merchant_id INT NOT NULL,
                created_by INT NOT NULL,
                request_hash CHAR(64) NOT NULL,
                quote_json JSON NOT NULL,
                payment_method VARCHAR(30) NOT NULL,
                sandbox_mode TINYINT NOT NULL,
                order_id INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_pos_quotes_merchant (merchant_id, created_at),
                UNIQUE KEY uq_pos_quote_order (order_id),
                FOREIGN KEY (merchant_id) REFERENCES neighborhub_merchants(id) ON DELETE CASCADE,
                FOREIGN KEY (order_id) REFERENCES neighborhub_orders(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    },
    'verify' => static function (PDO $db): void {
        $columns = $db->query('SHOW COLUMNS FROM neighborhub_orders')->fetchAll(PDO::FETCH_ASSOC);
        $byName = [];
        foreach ($columns as $column) {
            $byName[$column['Field']] = $column;
        }
        foreach (['customer_id', 'order_type', 'payment_method', 'payment_status', 'payment_recorded_by'] as $name) {
            if (!isset($byName[$name])) {
                throw new RuntimeException("Required order column $name is missing.");
            }
        }
        if ($byName['customer_id']['Null'] !== 'YES') {
            throw new RuntimeException('Walk-in orders require a nullable customer_id.');
        }
        DatabaseMigrationRunner::assertSchema($db, [
            'neighborhub_pos_quotes' => [
                'id', 'merchant_id', 'created_by', 'request_hash', 'quote_json',
                'payment_method', 'sandbox_mode', 'order_id', 'created_at',
            ],
        ], [
            'neighborhub_pos_quotes' => [
                ['merchant_id', 'neighborhub_merchants', 'id'],
                ['order_id', 'neighborhub_orders', 'id'],
            ],
        ]);
    },
];

<?php

return [
    'tables' => ['neighborhub_orders'],
    'up' => static function (PDO $db): void {
        $columns = $db->query('SHOW COLUMNS FROM neighborhub_orders')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $column) {
            if ($column['Field'] === 'delivery_method') {
                return;
            }
        }
        $db->exec('ALTER TABLE neighborhub_orders ADD COLUMN delivery_method VARCHAR(30) NULL');
    },
    'verify' => static function (PDO $db): void {
        $columns = $db->query('SHOW COLUMNS FROM neighborhub_orders')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $column) {
            if ($column['Field'] === 'delivery_method') {
                return;
            }
        }
        throw new RuntimeException('The delivery_method order column is missing.');
    },
];

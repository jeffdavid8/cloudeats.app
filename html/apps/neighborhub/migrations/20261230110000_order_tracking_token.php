<?php

$hasColumn = static function (PDO $db): bool {
    $columns = $db->query('SHOW COLUMNS FROM neighborhub_orders')->fetchAll(PDO::FETCH_ASSOC);
    return in_array('tracking_token', array_column($columns, 'Field'), true);
};

return [
    'up' => static function (PDO $db) use ($hasColumn): void {
        if (!$hasColumn($db)) {
            $db->exec('ALTER TABLE neighborhub_orders ADD COLUMN tracking_token VARCHAR(32) NULL');
        }
    },
    'verify' => static function (PDO $db) use ($hasColumn): void {
        if (!$hasColumn($db)) {
            throw new RuntimeException('The tracking_token order column is missing.');
        }
    },
];

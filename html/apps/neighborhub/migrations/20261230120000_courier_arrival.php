<?php

$columns = [
    'arrived_at' => 'DATETIME NULL',
    'arrival_method' => 'VARCHAR(20) NULL',
    'arrival_candidate_at' => 'DATETIME NULL',
];

$missing = static function (PDO $db) use ($columns): array {
    $existing = $db->query('SHOW COLUMNS FROM neighborhub_orders')->fetchAll(PDO::FETCH_ASSOC);
    return array_diff_key($columns, array_flip(array_column($existing, 'Field')));
};

return [
    'up' => static function (PDO $db) use ($missing): void {
        foreach ($missing($db) as $name => $definition) {
            $db->exec("ALTER TABLE neighborhub_orders ADD COLUMN {$name} {$definition}");
        }
    },
    'verify' => static function (PDO $db) use ($missing): void {
        if ($missing($db) !== []) {
            throw new RuntimeException('Courier arrival order columns are missing.');
        }
    },
];

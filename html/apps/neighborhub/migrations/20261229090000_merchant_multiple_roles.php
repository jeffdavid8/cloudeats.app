<?php

return [
    'up' => static function (PDO $db): void {
        $indexes = $db->query('SHOW INDEX FROM neighborhub_merchant_users')->fetchAll(PDO::FETCH_ASSOC);
        $keys = [];
        foreach ($indexes as $index) {
            if ($index['Key_name'] === 'unique_merchant_user' && (int) $index['Non_unique'] !== 0) {
                throw new RuntimeException('The merchant user index must be unique.');
            }
            $keys[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
        }
        if (isset($keys['unique_merchant_user'])) {
            ksort($keys['unique_merchant_user']);
            if (array_values($keys['unique_merchant_user']) === ['merchant_id', 'user_id', 'staff_role']) {
                return;
            }
            if (array_values($keys['unique_merchant_user']) !== ['merchant_id', 'user_id']) {
                throw new RuntimeException('Unexpected merchant user unique index; review the schema before migrating.');
            }
            $db->exec('ALTER TABLE neighborhub_merchant_users DROP INDEX unique_merchant_user, ADD UNIQUE KEY unique_merchant_user (merchant_id, user_id, staff_role)');
        } else {
            throw new RuntimeException('The expected merchant user unique index is missing.');
        }
    },
    'verify' => static function (PDO $db): void {
        $indexes = $db->query("SHOW INDEX FROM neighborhub_merchant_users WHERE Key_name = 'unique_merchant_user'")->fetchAll(PDO::FETCH_ASSOC);
        $columns = [];
        foreach ($indexes as $index) {
            if ((int) $index['Non_unique'] !== 0) {
                throw new RuntimeException('Merchant role index must be unique.');
            }
            $columns[(int) $index['Seq_in_index']] = $index['Column_name'];
        }
        ksort($columns);
        if (array_values($columns) !== ['merchant_id', 'user_id', 'staff_role']) {
            throw new RuntimeException('Merchant role unique index is missing or has unexpected columns.');
        }
    },
];

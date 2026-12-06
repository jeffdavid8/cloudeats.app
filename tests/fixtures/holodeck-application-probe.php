<?php

define('MB_RUNNING', true);
$_SERVER['HTTP_HOST'] = 'simulation.invalid';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';

try {
    if (getenv('HOLODECK_INSTANCE') !== '1') {
        throw new RuntimeException('Holodeck mode is required.');
    }
    require '/probe/html/includes/mb.bootstrap.php';
    $app = App::getInstance();
    if ($app->db->query('SELECT DATABASE()')->fetchColumn() !== 'holodeck_imitation') {
        throw new RuntimeException('Unexpected application database.');
    }
    $product = $app->db->query('SELECT name, price FROM neighborhub_products WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    if (!$product || $product['name'] !== 'Simulated Sandwich' || $product['price'] !== '10.00') {
        throw new RuntimeException('Unexpected synthetic product.');
    }
    $provider = (new FileStorageManager())->getProvider();
    if (STORAGE_PATH !== '/run/holodeck/storage' || $provider->getConfig()['base_path'] !== STORAGE_PATH) {
        throw new RuntimeException('Unexpected application storage.');
    }
    $result = $provider->uploadFileData('synthetic', 'system_data/application-probe.txt');
    if (empty($result['success']) || file_get_contents(STORAGE_PATH . '/system_data/application-probe.txt') !== 'synthetic') {
        throw new RuntimeException('Unable to verify application storage write.');
    }
    echo "application bootstrap verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}

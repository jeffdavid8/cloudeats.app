<?php

if (getenv('HOLODECK_INSTANCE') !== '1') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    error_log('Holodeck loopback router requires Holodeck mode.');
    exit("Holodeck mode required.\n");
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!in_array($path, ['/', '/index.php', '/healthz'], true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    error_log('Holodeck loopback router rejected a direct path.');
    exit("Not found.\n");
}

require __DIR__ . '/../html/index.php';

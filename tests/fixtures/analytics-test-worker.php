<?php

define('STORAGE_PATH', $argv[1]);
require_once __DIR__ . '/../../html/includes/Services/AnalyticsStorage.php';
require_once __DIR__ . '/../../html/includes/Services/AnalyticsService.php';

$_SESSION = ['user' => ['username' => 'synthetic']];
$_SERVER['REQUEST_URI'] = '/synthetic';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_GET['app'] = 'synthetic';
$analytics = MediaBrain\Services\AnalyticsService::getInstance();
if ($argv[2] === 'read') {
    echo json_encode([
        'overview' => $analytics->getOverviewStats(),
        'recent' => $analytics->getRecentVisits(100),
        'searches' => $analytics->getTopSearches(),
        'errors' => $analytics->getErrorStats(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
for ($i = 0; $i < (int) $argv[2]; $i++) {
    $analytics->trackPageView();
    $analytics->trackSearchQuery('synthetic');
    $analytics->trackError(['message' => 'synthetic']);
}

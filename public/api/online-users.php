<?php
define('APP_SECURE', true);

require_once __DIR__ . '/../../app/includes/auth.php';

header('Content-Type: application/json');

try {
    $realCount = getRealOnlineUsersCount();
    $publicCount = getBoostedOnlineUsersCount();

    echo json_encode([
        'success' => true,
        'real_count' => $realCount,
        'public_count' => $publicCount,
        'label' => number_format($publicCount) . ' online'
    ]);

    exit;

} catch (Throwable $e) {
    error_log('Online users API error: ' . $e->getMessage());

    echo json_encode([
        'success' => false,
        'real_count' => 0,
        'public_count' => 200,
        'label' => '200 online'
    ]);

    exit;
}
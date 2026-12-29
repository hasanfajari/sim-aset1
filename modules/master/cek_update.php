<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/github_helper.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user || !in_array($user['role'] ?? '', ['admin', 'super_admin'], true)) {
    echo json_encode(['ok' => false, 'has_update' => false]);
    exit;
}

$force  = !empty($_GET['force']);
$status = ghCheckUpdateStatus($force);

echo json_encode([
    'ok'             => $status['ok'],
    'has_update'     => $status['has_update'],
    'branch'         => $status['branch'] ?? 'main',
    'local_short'    => $status['local_short'] ?? '-',
    'remote_short'   => $status['remote_short'] ?? '-',
    'commit_message' => $status['commit_message'] ?? '-',
    'commit_date'    => $status['commit_date'] ?? '-',
    'error'          => $status['error'] ?? null,
]);
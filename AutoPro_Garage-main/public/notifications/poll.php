<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$cfg = $GLOBALS['config']['session'];
$now = time();

if (empty($_SESSION['uid'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthenticated']);
    exit;
}

$idle = $now - (int) ($_SESSION['last_activity'] ?? 0);
$life = $now - (int) ($_SESSION['started_at'] ?? 0);
$uaOk = hash_equals((string) ($_SESSION['ua'] ?? ''), hash('sha256', user_agent()));
if ($idle > $cfg['idle_timeout'] || $life > $cfg['absolute_life'] || !$uaOk) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'session_expired']);
    exit;
}

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthenticated']);
    exit;
}

// Note: Intentionally do NOT extend $_SESSION['last_activity'] on background polling,
// so idle session timeouts continue to enforce real user inactivity.
$unreadCount = NotificationService::unreadCount();
$recent = NotificationService::unreadForCurrentUser();

$items = [];
$latestId = 0;
foreach ($recent as $nt) {
    $id = (int) ($nt['id'] ?? 0);
    if ($id > $latestId) {
        $latestId = $id;
    }
    $items[] = [
        'id'         => $id,
        'title'      => (string) ($nt['title'] ?? ''),
        'message'    => (string) ($nt['message'] ?? ''),
        'link'       => url((string) ($nt['link'] ?: 'notifications/')),
        'created_at' => (string) ($nt['created_at'] ?? ''),
    ];
}

echo json_encode([
    'ok'           => true,
    'unread_count' => $unreadCount,
    'latest_id'    => $latestId,
    'items'        => $items,
], JSON_UNESCAPED_UNICODE);

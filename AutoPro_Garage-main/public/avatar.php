<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require_login(true);

$targetId = get_int('id');
if ($targetId <= 0) {
    http_response_code(404);
    exit;
}

$avatarFile = '';
if (user_avatar_supported()) {
    $row = Database::one('SELECT avatar_path FROM users WHERE id = ? AND is_active = 1', [$targetId]);
    $avatarFile = (string) ($row['avatar_path'] ?? '');
}
if ($avatarFile === '') {
    $avatarFile = (string) (user_avatar_find_file($targetId) ?? '');
}
if ($avatarFile === '') {
    http_response_code(404);
    exit;
}

$avatarDir = storage_path('uploads/avatars');
$realDir = realpath($avatarDir);
$realFile = $realDir !== false ? realpath($realDir . DIRECTORY_SEPARATOR . basename($avatarFile)) : false;

if ($realDir === false || $realFile === false || !str_starts_with($realFile, $realDir) || !is_file($realFile) || !is_readable($realFile)) {
    http_response_code(404);
    exit;
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = $finfo ? (string) finfo_file($finfo, $realFile) : '';
if ($finfo) {
    finfo_close($finfo);
}

$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($realFile));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
readfile($realFile);
exit;

<?php
declare(strict_types=1);

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/ethiopian_calendar.php';

/** Check whether users.avatar_path column exists (safe on pre-migration databases). */
function user_avatar_supported(): bool
{
    static $supported = null;
    if ($supported !== null) {
        return $supported;
    }
    try {
        $cnt = (int) Database::value(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_path'"
        );
        return $supported = ($cnt > 0);
    } catch (Throwable $e) {
        return $supported = false;
    }
}

/** Locate an uploaded avatar filename for $userId in storage/uploads/avatars (fallback when DB column is not yet migrated). */
function user_avatar_find_file(int $userId): ?string
{
    if ($userId <= 0) {
        return null;
    }
    $dir = storage_path('uploads/avatars');
    if (!is_dir($dir)) {
        return null;
    }
    $matches = glob($dir . '/avatar_' . $userId . '_*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
    if (!$matches) {
        $matches = glob($dir . '/avatar_' . $userId . '.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
    }
    if (!$matches) {
        return null;
    }
    return basename((string) end($matches));
}

/** Return the safe avatar image URL for a user, or null if no avatar is uploaded. */
function user_avatar_url(?array $user): ?string
{
    if (!$user || empty($user['id'])) {
        return null;
    }
    $file = !empty($user['avatar_path']) ? (string) $user['avatar_path'] : user_avatar_find_file((int) $user['id']);
    if ($file === null || $file === '') {
        return null;
    }
    $ver = substr(md5($file), 0, 8);
    return url('avatar.php?id=' . (int) $user['id'] . '&v=' . $ver);
}

/** Render a user's avatar (uploaded image or initials fallback). */
function user_avatar_html(?array $user, string $extraClass = ''): string
{
    $cls = trim('avatar ' . $extraClass);
    $imgUrl = user_avatar_url($user);
    if ($imgUrl !== null) {
        return '<span class="' . e($cls) . ' has-img"><img src="' . e($imgUrl) . '" alt="' . e($user['full_name'] ?? 'Profile') . '" class="avatar-img"></span>';
    }
    $initial = mb_strtoupper(mb_substr((string) ($user['full_name'] ?? 'U'), 0, 1));
    return '<span class="' . e($cls) . '">' . e($initial) . '</span>';
}

/** Render the logged-in user dropdown (profile image + click-to-open menu with Sign Out) for public pages. */
function public_user_menu_html(?array $user): string
{
    if (!$user) {
        return '';
    }
    $dashUrl = ($user['role_name'] ?? '') === 'customer' ? url('customer.php') : (can('dashboard.view') ? url('dashboard.php') : url('profile.php'));
    $firstName = explode(' ', trim((string) ($user['full_name'] ?? $user['username'] ?? 'User')))[0];
    $html = '<details class="dropdown public-user-dropdown" id="public-user-menu">';
    $html .= '<summary aria-label="' . e(t('Account menu', 'Account menu')) . '">';
    $html .= user_avatar_html($user);
    $html .= '<span class="public-user-name">' . e($firstName) . '</span>';
    $html .= '<svg class="caret" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M5.5 7.5l4.5 4.5 4.5-4.5" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $html .= '</summary>';
    $html .= '<div class="dropdown-menu public-user-menu">';
    $html .= '<div class="dropdown-head"><strong>' . e($user['full_name']) . '</strong><small>' . e(t($user['role_label'] ?? '', $user['role_label'] ?? '')) . '</small></div>';
    $html .= '<a href="' . e($dashUrl) . '">' . e(t('Dashboard', 'Dashboard')) . '</a>';
    $html .= '<a href="' . e(url('profile.php')) . '">' . e(t('My profile & photo', 'My profile & photo')) . '</a>';
    $html .= '<form method="post" action="' . e(url('logout.php')) . '">' . csrf_field() . '<button type="submit">' . e(t('Sign out', 'Sign out')) . '</button></form>';
    $html .= '</div></details>';
    return $html;
}

/**
 * Renders the public navbar auth controls: logged-in profile avatar dropdown,
 * or Sign In / Get Started buttons plus a compact mobile profile icon for guests.
 */
function public_nav_auth_html(): string
{
    $u = current_user();
    if ($u) {
        return public_user_menu_html($u);
    }
    $loginUrl = e(url('login.php'));
    $regUrl   = e(url('register.php'));
    $signIn   = e(t('Sign In', 'Sign In'));
    $getStart = e(t('Get Started', 'Get Started'));
    $svg = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';

    return '<a href="' . $loginUrl . '" class="btn-nav-login">' . $signIn . '</a>'
         . '<a href="' . $regUrl . '" class="btn-nav-cta">' . $getStart . '</a>'
         . '<a href="' . $loginUrl . '" class="btn-nav-profile-icon" aria-label="' . $signIn . '" title="' . $signIn . '">' . $svg . '</a>';
}

/* ---------------------------------------------------------------- output / urls */
function e(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $public = realpath(APP_ROOT . '/public');
        $doc    = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $base   = '';
        if ($public && $doc && str_starts_with($public, $doc) && $public !== $doc) {
            $base = str_replace('\\', '/', substr($public, strlen($doc)));
        }
    }
    return $base;
}

function url(string $path = ''): string
{
    $base = rtrim(base_url(), '/');
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? $base : $base . '/' . $cleanPath;
}

/**
 * Absolute application URL for links that leave the browser session (e-mail).
 * GMS_APP_URL (or local.php 'app_url') should be the public base URL, e.g.
 * https://garage.example.com or https://garage.example.com/public.
 * When unset, only a loopback request host is used (local development); any other
 * Host header is ignored so spoofed hosts cannot receive e-mailed security tokens.
 */
function app_url(string $path = ''): string
{
    static $base = null;
    static $loggedHostFallback = false;

    if ($base === null) {
        $configured = getenv('GMS_APP_URL');
        if ($configured === false) {
            $configured = (string) ($GLOBALS['config']['app_url'] ?? '');
        }
        $configured = trim((string) $configured);
        $parts = $configured !== '' ? parse_url($configured) : false;

        $valid = is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host'])
            && empty($parts['user'])
            && empty($parts['pass'])
            && empty($parts['query'])
            && empty($parts['fragment']);

        if ($valid) {
            $base = rtrim($configured, '/');
            if (strtolower((string) $parts['scheme']) === 'http'
                && !in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '::1'], true)) {
                app_log('GMS_APP_URL uses http on a non-local host; outbound links will not be HTTPS.');
            }
        } else {
            if ($configured !== '') {
                app_log('Ignoring invalid GMS_APP_URL configuration.');
            }
            $https  = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
            $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
                $host = 'localhost';
            }
            // PHASE3-F03: without a configured base URL, an attacker-controlled Host header
            // must never choose the domain embedded in e-mailed reset / linking links.
            // Only loopback hosts are trusted; anything else requires GMS_APP_URL (or app_url).
            $hostName = trim(preg_replace('/:\d+$/', '', strtolower($host)) ?? $host, '[]');
            if (!in_array($hostName, ['localhost', '127.0.0.1', '::1'], true)) {
                if (!$loggedHostFallback) {
                    app_log('app_url(): untrusted request Host was ignored for outbound links; configure GMS_APP_URL (or app_url).');
                    $loggedHostFallback = true;
                }
                $host = 'localhost';
            }
            $base = ($https ? 'https' : 'http') . '://' . $host . base_url();
        }
    }

    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): never
{
    header('Location: ' . (preg_match('~^https?://~i', $path) ? url('dashboard.php') : url($path)));
    exit;
}

/**
 * Validates and sanitizes a destination path to ensure it is a safe local relative redirect.
 * Rejects protocol-relative URLs (//), schemes (http:, javascript:), Windows UNC paths (\\), and control characters.
 */
function safe_local_redirect(string $url, string $default = 'dashboard.php'): string
{
    $url = trim($url);
    if ($url === '') {
        return $default;
    }
    if (str_starts_with($url, '//') || str_starts_with($url, '\\\\') || str_contains($url, '\\') || str_contains($url, ':')) {
        return $default;
    }
    if (!preg_match('/^[a-zA-Z0-9_\-\.\/\?=&]+$/', $url)) {
        return $default;
    }
    return $url;
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';   // never trust X-Forwarded-For without a trusted proxy
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function user_agent(): string
{
    return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

/** Mask an e-mail address for operational logs while retaining enough context to debug delivery. */
function mask_email(string $email): string
{
    $email = trim($email);
    $at = strpos($email, '@');
    if ($at === false || $at < 1) {
        return '[redacted-email]';
    }
    $visible = max(1, min(2, $at));
    return substr($email, 0, $visible) . str_repeat('*', max(2, $at - $visible)) . substr($email, $at);
}

/** Mask all but the last four digits of a phone number for spool and application logs. */
function mask_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') {
        return '[redacted-phone]';
    }
    return str_repeat('*', max(0, strlen($digits) - 4)) . substr($digits, -4);
}

/* ---------------------------------------------------------------- flash / csrf */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    $createdAt = (int) ($_SESSION['csrf_created_at'] ?? 0);
    if (empty($_SESSION['csrf']) || $createdAt < 1 || time() - $createdAt > 7200) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_created_at'] = time();
    }
    return $_SESSION['csrf'];
}

function csrf_token_is_valid(mixed $submitted, mixed $token, int $createdAt, int $now): bool
{
    return is_string($submitted)
        && is_string($token)
        && $token !== ''
        && $createdAt > 0
        && $now >= $createdAt
        && $now - $createdAt <= 7200
        && hash_equals($token, $submitted);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!csrf_token_is_valid(
        $sent,
        $_SESSION['csrf'] ?? null,
        (int) ($_SESSION['csrf_created_at'] ?? 0),
        time()
    )) {
        AuditLogger::logSafe('csrf_validation_failed', 'security', null, null, ['uri' => $_SERVER['REQUEST_URI'] ?? ''], 'denied');
        abort(419, 'Your session form token is invalid or has expired. Go back, reload the page and try again.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function require_post(): void
{
    if (!is_post()) {
        abort(405, 'This action only accepts POST requests.');
    }
}

/* ---------------------------------------------------------------- errors */
function abort(int $code, string $message = ''): never
{
    http_response_code($code);
    $titles = [403 => 'Access denied', 404 => 'Not found', 405 => 'Method not allowed', 419 => 'Session expired', 429 => 'Too many requests', 500 => 'Something went wrong'];
    $title = $titles[$code] ?? 'Error';
    $message = $message ?: 'The request could not be completed.';
    if (!headers_sent() && function_exists('current_user') && current_user()) {
        $pageTitle = $title; $active = '';
        require_once APP_ROOT . '/app/views/layout.php';
        ui_header($title, '');
        echo '<div class="card empty-state"><div class="empty-code">' . (int) $code . '</div><h2>' . e($title) . '</h2><p>' . e($message) . '</p><a class="btn btn-primary" href="' . e(url('dashboard.php')) . '">Back to dashboard</a></div>';
        ui_footer();
    } else {
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>'
           . css_links() . '<body class="auth-body"><div class="card empty-state"><div class="empty-code">' . (int) $code . '</div><h2>' . e($title) . '</h2><p>' . e($message) . '</p><a class="btn btn-primary" href="' . e(url('login.php')) . '">Go to sign in</a></div></body>';
    }
    exit;
}

/**
 * Resolves an absolute path within the application storage directory.
 *
 *  - Uses GMS_STORAGE_PATH when explicitly configured in the environment.
 *  - Otherwise defaults to APP_ROOT . '/storage'.
 *  - Normalizes slashes and validates against path traversal (rejects '..' segments).
 *  - Forbids placing storage inside the public web root.
 *  - Automatically creates required directories safely with 0770 permissions.
 *
 * @param string $subpath Relative subpath within storage (e.g. 'logs/app.log', 'rate_limits').
 * @return string Absolute normalized filesystem path with forward slashes.
 * @throws InvalidArgumentException If path traversal or an unsafe path is detected.
 * @throws RuntimeException If test mode attempts to use the production storage directory.
 */
function storage_path(string $subpath = ''): string
{
    $envPath = getenv('GMS_STORAGE_PATH');
    if ($envPath !== false && trim($envPath) !== '') {
        $root = str_replace('\\', '/', trim($envPath));
    } else {
        $root = str_replace('\\', '/', APP_ROOT) . '/storage';
    }
    $root = rtrim($root, '/');

    // Test mode safety guard: test mode must never point to production storage
    $isTestMode = getenv('GMS_TEST_MODE') === '1' || getenv('GMS_ALLOW_DESTRUCTIVE_TESTS') === '1';
    $prodDefault = rtrim(str_replace('\\', '/', APP_ROOT), '/') . '/storage';
    if ($isTestMode && strcasecmp($root, $prodDefault) === 0) {
        throw new RuntimeException('Test mode is enabled but storage points to production storage. Set GMS_STORAGE_PATH to an isolated directory.');
    }

    // Web root safety guard: storage must NEVER reside inside public web root
    $publicDir = rtrim(str_replace('\\', '/', APP_ROOT), '/') . '/public';
    if (str_starts_with(strtolower($root), strtolower($publicDir))) {
        throw new InvalidArgumentException('Storage directory cannot reside within the public web root.');
    }

    if ($subpath === '') {
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException("Cannot create storage root directory: $root");
        }
        return $root;
    }

    if (str_contains($subpath, "\0")) {
        throw new InvalidArgumentException('Null byte detected in storage path.');
    }

    $normalized = str_replace('\\', '/', trim($subpath));

    // Reject absolute paths or Windows drive letters in subpath (e.g. 'C:', '/', '\')
    if (preg_match('~^[a-zA-Z]:|^/|^\\\\~', $normalized)) {
        throw new InvalidArgumentException('Subpath must be relative to storage root.');
    }

    $segments = explode('/', $normalized);
    $cleanSegments = [];
    foreach ($segments as $seg) {
        $seg = trim($seg);
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            throw new InvalidArgumentException('Path traversal detected in storage path.');
        }
        $cleanSegments[] = $seg;
    }

    $relative = implode('/', $cleanSegments);
    $target = $root . '/' . $relative;

    $lastSegment = end($cleanSegments);
    if (str_contains($lastSegment, '.')) {
        $targetDir = dirname($target);
    } else {
        $targetDir = $target;
    }

    if (!is_dir($targetDir) && !@mkdir($targetDir, 0770, true) && !is_dir($targetDir)) {
        // Fallback if unwritable
    }

    return $target;
}

function app_log(string $message): void
{
    $dir = storage_path('logs');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    @chmod($dir, 0700);
    $file = $dir . '/app.log';
    @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
    @chmod($file, 0600);
}

/* ---------------------------------------------------------------- input / validation */
function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function get(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function get_int(string $key): int
{
    return max(0, (int) ($_GET[$key] ?? 0));
}

function post_int(string $key): int
{
    return max(0, (int) ($_POST[$key] ?? 0));
}

/**
 * Tiny server-side validator.
 * Rules: required, max:N, min:N, email, int, numeric, date, in:a,b, min_val:N, max_val:N, phone, plate
 * @return array<string,string> field => error message
 */
function validate(array $data, array $rules): array
{
    $errors = [];
    foreach ($rules as $field => $ruleString) {
        $value = trim((string) ($data[$field] ?? ''));
        $label = ucfirst(str_replace('_', ' ', $field));
        foreach (explode('|', $ruleString) as $rule) {
            if ($rule === '' || isset($errors[$field])) { continue; }
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            if ($name === 'required' && $value === '') { $errors[$field] = "$label is required."; continue; }
            if ($value === '' && $name !== 'required') { continue; }
            switch ($name) {
                case 'max':     if (mb_strlen($value) > (int) $arg) { $errors[$field] = "$label must be at most $arg characters."; } break;
                case 'min':     if (mb_strlen($value) < (int) $arg) { $errors[$field] = "$label must be at least $arg characters."; } break;
                case 'email':   if (!filter_var($value, FILTER_VALIDATE_EMAIL)) { $errors[$field] = "$label must be a valid email address."; } break;
                case 'int':     if (!preg_match('/^-?\d+$/', $value)) { $errors[$field] = "$label must be a whole number."; } break;
                case 'numeric': if (!preg_match('/^\d+(\.\d{1,2})?$/', $value)) { $errors[$field] = "$label must be a positive amount (max 2 decimals)."; } break;
                case 'date':    $d = DateTime::createFromFormat('Y-m-d', $value); if (!$d || $d->format('Y-m-d') !== $value) { $errors[$field] = "$label must be a valid date."; } break;
                case 'in':      if (!in_array($value, explode(',', (string) $arg), true)) { $errors[$field] = "$label has an invalid value."; } break;
                case 'min_val': if ((float) $value < (float) $arg) { $errors[$field] = "$label must be at least $arg."; } break;
                case 'max_val': if ((float) $value > (float) $arg) { $errors[$field] = "$label must be at most $arg."; } break;
                case 'phone':   if (!preg_match('/^\+?[0-9 ()\-]{7,20}$/', $value)) { $errors[$field] = "$label must be a valid phone number."; } break;
                case 'plate':   if (!preg_match('/^[A-Za-z0-9 \-]{2,20}$/', $value)) { $errors[$field] = "$label may contain letters, digits, spaces and dashes only."; } break;
                case 'vin':     if (!preg_match('/^[A-HJ-NPR-Za-hj-npr-z0-9]{11,17}$/', $value)) { $errors[$field] = "$label must be 11-17 letters/digits (no I, O, Q)."; } break;
            }
        }
    }
    return $errors;
}

function like_escape(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

/* ---------------------------------------------------------------- money (integer cents, no float drift) */
function to_cents(mixed $amount): int
{
    $s = trim((string) $amount);
    if (!preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) {
        return 0;
    }
    $cents = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');
    return $m[1] === '-' ? -$cents : $cents;
}

function from_cents(int $cents): string
{
    $sign = $cents < 0 ? '-' : '';
    $cents = abs($cents);
    return $sign . intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function money(mixed $amount, bool $withCurrency = true): string
{
    $n = number_format((float) $amount, 2, '.', ',');
    return $withCurrency ? Setting::get('currency', 'ETB') . ' ' . $n : $n;
}

function fmt_date(?string $d, string $format = 'd M Y'): string
{
    if (!$d || str_starts_with($d, '0000')) { return '—'; }
    $t = strtotime($d);
    if (!$t) { return '—'; }
    if (function_exists('is_amharic') && is_amharic()) {
        return ethiopian_format($t, 'date', 'am');
    }
    return date($format, $t);
}

function fmt_datetime(?string $d): string
{
    if (!$d || str_starts_with($d, '0000')) { return '—'; }
    $t = strtotime($d);
    if (!$t) { return '—'; }
    if (function_exists('is_amharic') && is_amharic()) {
        return ethiopian_format($t, 'datetime', 'am');
    }
    return date('d M Y, H:i', $t);
}

/* ---------------------------------------------------------------- pagination */
function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'per_page' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => $total];
}

function status_class(string $s): string
{
    return 'badge-' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', $s));
}

/** Ordered list of stylesheet <link> tags (design system). Used by the layout and the anonymous error page. */
function css_links(array $extra = []): string
{
    $files = array_merge(['variables', 'reset', 'typography', 'layout', 'components', 'forms', 'tables', 'dashboard', 'scroll-animations'], $extra, ['responsive', 'theme']);
    $out = '';
    foreach ($files as $f) {
        $out .= '<link rel="stylesheet" href="' . e(asset('css/' . $f . '.css')) . '">' . "\n";
    }
    return $out;
}

function badge(string $text, ?string $class = null): string
{
    $cls = $class ?? status_class($text);
    $label = function_exists('t') ? t($text, $text) : $text;
    return '<span class="badge ' . e($cls) . '">' . e($label) . '</span>';
}

/** Spreadsheet-formula injection guard for CSV exports. */
function csv_safe(mixed $v): string
{
    $s = (string) ($v ?? '');
    return ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) ? "'" . $s : $s;
}

function send_csv(string $filename, array $columns, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('csv_safe', $columns));
    foreach ($rows as $r) {
        fputcsv($out, array_map('csv_safe', array_values($r)));
    }
    fclose($out);
    exit;
}

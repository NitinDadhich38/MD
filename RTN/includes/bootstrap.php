<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

function pran_config(): array
{
    static $cfg = null;

    if ($cfg !== null) {
        return $cfg;
    }

    $path = dirname(__DIR__, 2) . '/config.php';

    if (!is_file($path)) {
        $path = dirname(__DIR__, 2) . '/config.example.php';
    }

    $loaded = require $path;
    if (!is_array($loaded)) {
        throw new RuntimeException('Invalid PRAN config file.');
    }

    $cfg = $loaded;
    return $cfg;
}

function pran_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $cfg = pran_config();
    session_name((string)($cfg['session_name'] ?? 'PRANSESSID'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function pran_db(): mysqli
{
    $cfg = pran_config();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $conn = new mysqli(
        (string)$cfg['db_host'],
        (string)$cfg['db_user'],
        (string)$cfg['db_pass'],
        (string)$cfg['db_name']
    );
    $conn->set_charset('utf8mb4');

    return $conn;
}

function pran_post_string(string $key, int $maxLen = 5000): ?string
{
    $value = $_POST[$key] ?? null;

    if (!is_string($value)) {
        return null;
    }

    $value = trim($value);

    if ($value === '') {
        return null;
    }

    if (mb_strlen($value) > $maxLen) {
        $value = mb_substr($value, 0, $maxLen);
    }

    return $value;
}

function pran_redirect(string $path): void
{
    header('Location: ' . $path);
    exit();
}

function pran_fail(string $path, string $message): void
{
    pran_redirect($path . (strpos($path, '?') !== false ? '&' : '?') . 'error=' . urlencode($message));
}

function pran_generate_ledger_id(string $entityType, ?string $stateOrSector = null): string
{
    $typeMap = [
        'NGO' => 'N',
        'CORPORATE_BUYER' => 'CB',
        'COMMUNITY' => 'CM',
        'INSTITUTE' => 'IN',
        'MUNICIPAL' => 'M',
        'COMPLIANCE_ENTITY' => 'CE',
        'ADMIN' => 'AD',
    ];

    $type = $typeMap[$entityType] ?? 'U';
    $region = strtoupper((string)($stateOrSector ?: 'IN'));
    $region = preg_replace('/[^A-Z0-9]/', '', $region) ?: 'IN';
    $region = substr($region, 0, 3);
    $random = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));

    return "BCX-{$type}-{$region}-{$random}";
}

function pran_dashboard_for(array $user): string
{
    switch ((string)($user['entity_type'] ?? '')) {
        case 'CORPORATE_BUYER':
            return 'DashB/CBR1.html';
        case 'NGO':
        case 'COMMUNITY':
        case 'INSTITUTE':
        case 'MUNICIPAL':
        case 'COMPLIANCE_ENTITY':
            return 'DashB/dashngo.html';
        case 'ADMIN':
            return 'DashB/Admin.html';
        default:
            return '../MainPage.html';
    }
}

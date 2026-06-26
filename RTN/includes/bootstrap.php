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
        throw new RuntimeException('Missing PRAN config.php. Copy config.example.php to config.php on the server and set the real database credentials.');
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

function pran_current_user(): ?array
{
    pran_start_session();

    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        return $_SESSION['user'];
    }

    return null;
}

function pran_require_login(string $redirect = '../Login.html'): array
{
    $user = pran_current_user();

    if ($user === null) {
        pran_redirect($redirect . '?login_required=1');
    }

    return $user;
}

function pran_require_admin(string $redirect = '../Login.html'): array
{
    $user = pran_require_login($redirect);

    if (($user['entity_type'] ?? '') !== 'ADMIN') {
        http_response_code(403);
        exit('Forbidden');
    }

    return $user;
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

function pran_bind_params(mysqli_stmt $stmt, string $types, array &$params): void
{
    if ($types === '' || count($params) === 0) {
        return;
    }

    $refs = [];
    foreach ($params as $key => &$value) {
        $refs[$key] = &$value;
    }

    array_unshift($refs, $types);
    call_user_func_array([$stmt, 'bind_param'], $refs);
}

function pran_fetch_all(mysqli_stmt $stmt): array
{
    $metadata = $stmt->result_metadata();
    if ($metadata === false) {
        return [];
    }

    $row = [];
    $bind = [];
    $fields = $metadata->fetch_fields();

    foreach ($fields as $field) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }

    call_user_func_array([$stmt, 'bind_result'], $bind);

    $rows = [];
    while ($stmt->fetch()) {
        $copy = [];
        foreach ($row as $key => $value) {
            $copy[$key] = $value;
        }
        $rows[] = $copy;
    }

    $metadata->free();
    return $rows;
}

function pran_select(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    pran_bind_params($stmt, $types, $params);
    $stmt->execute();
    $rows = pran_fetch_all($stmt);
    $stmt->close();

    return $rows;
}

function pran_email_exists(mysqli $conn, string $email): bool
{
    $rows = pran_select($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1', 's', [$email]);
    return count($rows) > 0;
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

    if (strlen($value) > $maxLen) {
        $value = substr($value, 0, $maxLen);
    }

    return $value;
}

function pran_post_int(string $key): ?int
{
    $value = $_POST[$key] ?? null;

    if ($value === null || $value === '') {
        return null;
    }

    return (int)$value;
}

function pran_post_decimal(string $key): ?float
{
    $value = $_POST[$key] ?? null;

    if ($value === null || $value === '') {
        return null;
    }

    return (float)$value;
}

function pran_checkbox(string $key): int
{
    return isset($_POST[$key]) ? 1 : 0;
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

function pran_clean_folder_name(string $name): string
{
    $name = strtolower(trim($name));
    $name = preg_replace('/[^a-z0-9]+/', '_', $name);
    $name = trim((string)$name, '_');

    return $name !== '' ? $name : 'entity';
}

function pran_upload_file(array $possibleKeys, string $folder, string $baseFolder): ?string
{
    $file = null;
    $usedKey = null;

    foreach ($possibleKeys as $key) {
        if (isset($_FILES[$key]) && is_array($_FILES[$key]) && !is_array($_FILES[$key]['name'])) {
            $file = $_FILES[$key];
            $usedKey = $key;
            break;
        }
    }

    if ($file === null || !isset($file['error'], $file['name'], $file['tmp_name'])) {
        return null;
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        error_log('Upload failed for ' . (string)$usedKey . ': ' . (string)($file['error'] ?? 'unknown'));
        return null;
    }

    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    $extension = $extension !== '' ? $extension : 'bin';

    $uploadBaseAbsolute = dirname(__DIR__, 2) . '/uploads';
    $targetDir = rtrim($uploadBaseAbsolute, '/\\') . DIRECTORY_SEPARATOR
        . $baseFolder . DIRECTORY_SEPARATOR
        . $folder . DIRECTORY_SEPARATOR;

    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        error_log('Failed to create upload directory: ' . $targetDir);
        return null;
    }

    $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
    $targetFile = $targetDir . $safeName;

    if (!move_uploaded_file($file['tmp_name'], $targetFile)) {
        error_log('move_uploaded_file failed for ' . (string)$usedKey);
        return null;
    }

    @chmod($targetFile, 0644);

    return 'uploads/' . $baseFolder . '/' . $folder . '/' . $safeName;
}

function pran_upload_first_from_multiple(string $key, string $folder, string $baseFolder): ?string
{
    if (!isset($_FILES[$key]) || !is_array($_FILES[$key]) || !is_array($_FILES[$key]['name'])) {
        return null;
    }

    if (($_FILES[$key]['error'][0] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $_FILES['_pran_first_upload'] = [
        'name' => $_FILES[$key]['name'][0],
        'type' => $_FILES[$key]['type'][0] ?? '',
        'tmp_name' => $_FILES[$key]['tmp_name'][0],
        'error' => $_FILES[$key]['error'][0],
        'size' => $_FILES[$key]['size'][0] ?? 0,
    ];

    $path = pran_upload_file(['_pran_first_upload'], $folder, $baseFolder);
    unset($_FILES['_pran_first_upload']);

    return $path;
}

function pran_generate_reference(string $prefix): string
{
    return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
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

function pran_notify_team(mysqli $conn, string $type, string $subject, string $body, ?string $relatedTable = null, ?int $relatedId = null): void
{
    $cfg = pran_config();
    $to = (string)($cfg['ops_email'] ?? '');
    $success = true;

    if ($to !== '') {
        $headers = "From: PRAN <no-reply@pranapp.in>\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $success = @mail($to, $subject, $body, $headers);
    }

    try {
        $stmt = $conn->prepare(
            'INSERT INTO notification_log (notification_type, related_table, related_id, sent_to, success)
             VALUES (?, ?, ?, ?, ?)'
        );
        $successInt = $success ? 1 : 0;
        $stmt->bind_param('ssisi', $type, $relatedTable, $relatedId, $to, $successInt);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('Notification log failed: ' . $e->getMessage());
    }
}

function pran_dashboard_for(array $user): string
{
    switch ((string)($user['entity_type'] ?? '')) {
        case 'CORPORATE_BUYER':
            return 'DashB/CBR1.php';
        case 'NGO':
        case 'COMMUNITY':
        case 'INSTITUTE':
        case 'MUNICIPAL':
            return 'DashB/dashngo.php';
        case 'COMPLIANCE_ENTITY':
            return 'DashB/ComplianceDashboard.php';
        case 'ADMIN':
            return 'DashB/Admin.php';
        default:
            return '../MainPage.html';
    }
}

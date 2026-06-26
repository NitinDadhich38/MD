<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

$email = pran_post_string('email', 255);
$password = pran_post_string('password', 255);

if ($email === null || $password === null) {
    pran_fail('Login.html', 'Please enter your email and password.');
}

try {
    $conn = pran_db();

    $stmt = $conn->prepare(
        'SELECT id, email, password_hash, display_name, entity_type, entity_ref_id, status, ledger_id
         FROM users
         WHERE email = ?
         LIMIT 1'
    );
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->bind_result($id, $userEmail, $passwordHash, $displayName, $entityType, $entityRefId, $status, $ledgerId);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found || !password_verify($password, (string)$passwordHash)) {
        pran_fail('Login.html', 'Invalid email or password.');
    }

    if ($status !== 'ACTIVE') {
        pran_fail('Login.html', 'This account is not active.');
    }

    pran_start_session();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => $id,
        'email' => $userEmail,
        'display_name' => $displayName,
        'entity_type' => $entityType,
        'entity_ref_id' => $entityRefId,
        'status' => $status,
        'ledger_id' => $ledgerId,
    ];

    pran_redirect('dashboard.php');
} catch (Throwable $e) {
    error_log('Login failed: ' . $e->getMessage());
    pran_fail('Login.html', 'Login failed. Please try again.');
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

$displayName = pran_post_string('display_name', 255);
$email = pran_post_string('email', 255);
$password = pran_post_string('password', 255);
$entityType = pran_post_string('entity_type', 40) ?: 'CORPORATE_BUYER';

$allowedTypes = ['NGO', 'CORPORATE_BUYER', 'COMMUNITY', 'INSTITUTE', 'MUNICIPAL', 'COMPLIANCE_ENTITY'];

if ($displayName === null || $email === null || $password === null) {
    pran_fail('User1.html', 'Please fill every required field.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    pran_fail('User1.html', 'Please enter a valid email address.');
}

if (strlen($password) < 8) {
    pran_fail('User1.html', 'Password must be at least 8 characters.');
}

if (!in_array($entityType, $allowedTypes, true)) {
    pran_fail('User1.html', 'Please choose a valid account type.');
}

try {
    $conn = pran_db();

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $ledgerId = pran_generate_ledger_id($entityType);

    $stmt = $conn->prepare(
        'INSERT INTO users (email, password_hash, display_name, entity_type, ledger_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $email, $passwordHash, $displayName, $entityType, $ledgerId);
    $stmt->execute();
    $userId = $conn->insert_id;
    $stmt->close();

    pran_start_session();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => $userId,
        'email' => $email,
        'display_name' => $displayName,
        'entity_type' => $entityType,
        'entity_ref_id' => null,
        'ledger_id' => $ledgerId,
    ];

    pran_redirect('dashboard.php');
} catch (mysqli_sql_exception $e) {
    error_log('Signup failed: ' . $e->getMessage());

    if ((int)$e->getCode() === 1062) {
        pran_fail('User1.html', 'An account already exists for this email.');
    }

    pran_fail('User1.html', 'Account creation failed. Please try again.');
} catch (Throwable $e) {
    error_log('Signup failed: ' . $e->getMessage());
    pran_fail('User1.html', 'Account creation failed. Please try again.');
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

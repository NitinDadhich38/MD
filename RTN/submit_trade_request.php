<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

try {
    $user = pran_require_login('Login.html');
    if (($user['entity_type'] ?? '') !== 'COMPLIANCE_ENTITY') {
        throw new RuntimeException('Only compliance entities can request trade facilitation.');
    }

    $entityId = (int)($user['entity_ref_id'] ?? 0);
    if ($entityId <= 0) {
        throw new RuntimeException('Compliance profile is not linked to this account.');
    }

    $exchange = (string)(pran_post_string('exchange', 10) ?: '');
    $direction = (string)(pran_post_string('direction', 30) ?: '');
    $volume = pran_post_int('volume_cccs') ?? 0;
    $deadline = pran_post_string('deadline', 20);

    if (!in_array($exchange, ['IEX','PXIL','HPX'], true)) {
        throw new RuntimeException('Please choose a valid exchange.');
    }

    if (!in_array($direction, ['BUY_TO_COVER_DEFICIT','SELL_SURPLUS'], true)) {
        throw new RuntimeException('Please choose a valid direction.');
    }

    if ($volume <= 0) {
        throw new RuntimeException('Please enter a valid CCC volume.');
    }

    $reference = pran_generate_reference('PRAN-TRADE');
    $conn = pran_db();
    $stmt = $conn->prepare(
        "INSERT INTO compliance_trade_requests
         (request_reference, entity_id, exchange, direction, volume_cccs, deadline)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('sissis', $reference, $entityId, $exchange, $direction, $volume, $deadline);
    $stmt->execute();
    $requestId = $conn->insert_id;
    $stmt->close();

    pran_notify_team(
        $conn,
        'COMPLIANCE_TRADE_REQUEST',
        '[Trade Facilitation Request] ' . $reference,
        "REQUEST DETAILS\nType: Trade Facilitation Request\nReference: {$reference}\nExchange: {$exchange}\nDirection: {$direction}\nVolume: {$volume}\nDeadline: " . (string)$deadline . "\n\nUSER DETAILS\nEntity ID: {$entityId}\nEmail: " . (string)($user['email'] ?? ''),
        'compliance_trade_requests',
        $requestId
    );

    $conn->close();
    pran_redirect('DashB/ComplianceDashboard.php?trade=1');
} catch (Throwable $e) {
    error_log('Compliance trade request failed: ' . $e->getMessage());
    pran_fail('DashB/ComplianceDashboard.php', 'Trade facilitation request failed. ' . $e->getMessage());
}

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
        throw new RuntimeException('Only compliance entities can submit service requests.');
    }

    $entityId = (int)($user['entity_ref_id'] ?? 0);
    if ($entityId <= 0) {
        throw new RuntimeException('Compliance profile is not linked to this account.');
    }

    $services = $_POST['services_requested'] ?? [];
    if (!is_array($services)) {
        $services = [$services];
    }
    $allowed = ['ESG_REPORTING','BRSR_REPORTING','CBAM_ALIGNMENT','OTHER'];
    $services = array_values(array_intersect($allowed, array_map('strval', $services)));
    if (count($services) === 0) {
        throw new RuntimeException('Please choose at least one service.');
    }

    $servicesSet = implode(',', $services);
    $urgency = (string)(pran_post_string('urgency', 10) ?: 'NORMAL');
    if (!in_array($urgency, ['HIGH','NORMAL','LOW'], true)) {
        $urgency = 'NORMAL';
    }

    $conn = pran_db();
    $stmt = $conn->prepare(
        "INSERT INTO compliance_service_requests
         (entity_id, services_requested, other_service_notes, reporting_year, urgency, notes)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $otherNotes = pran_post_string('other_service_notes', 2000);
    $reportingYear = pran_post_string('reporting_year', 7);
    $notes = pran_post_string('notes', 2000);
    $stmt->bind_param('isssss', $entityId, $servicesSet, $otherNotes, $reportingYear, $urgency, $notes);
    $stmt->execute();
    $requestId = $conn->insert_id;
    $stmt->close();

    pran_notify_team(
        $conn,
        'COMPLIANCE_SERVICE_REQUEST',
        '[Compliance Service Request] Entity #' . $entityId,
        "REQUEST DETAILS\nType: Compliance Service Request\nServices: {$servicesSet}\nUrgency: {$urgency}\nReporting Year: " . (string)$reportingYear . "\n\nUSER DETAILS\nEntity ID: {$entityId}\nEmail: " . (string)($user['email'] ?? ''),
        'compliance_service_requests',
        $requestId
    );

    $conn->close();
    pran_redirect('DashB/ComplianceDashboard.php?service=1');
} catch (Throwable $e) {
    error_log('Compliance service request failed: ' . $e->getMessage());
    pran_fail('DashB/ComplianceDashboard.php', 'Service request failed. ' . $e->getMessage());
}

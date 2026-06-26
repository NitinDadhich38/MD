<?php
declare(strict_types=1);

require_once __DIR__ . '/RTN/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

try {
    $user = pran_require_login('RTN/Login.html');
    $buyerUserId = (int)$user['id'];

    $projectId = (int)($_POST['project_id'] ?? 0);
    $projectSlug = strtoupper((string)(pran_post_string('project_slug', 80) ?: ''));
    $projectName = pran_post_string('project_name', 255);
    $requestedVolume = (int)($_POST['requested_volume'] ?? 0);
    $purchasePurpose = pran_post_string('purchase_purpose', 60);
    $reportingYear = pran_post_string('reporting_year', 7);
    $additionalNotes = pran_post_string('additional_notes', 2000);

    if ($requestedVolume <= 0 || $purchasePurpose === null || $projectSlug === '') {
        throw new RuntimeException('Please provide a project, requested volume, and purchase purpose.');
    }

    $staticProjectSlugs = ['PRAN-1525', 'PRAN-981', 'PRAN-929', 'PRAN-1650', 'PRAN-1190', 'PRAN-985'];
    $conn = pran_db();

    if ($projectId > 0) {
        $rows = pran_select($conn, "SELECT id, name FROM projects WHERE id = ? AND status = 'APPROVED' LIMIT 1", 'i', [$projectId]);
        if (count($rows) === 0) {
            throw new RuntimeException('This project is not available for buy requests.');
        }
        $projectName = (string)$rows[0]['name'];
    } elseif (!in_array($projectSlug, $staticProjectSlugs, true)) {
        throw new RuntimeException('This project is not available for buy requests.');
    }

    $requestReference = pran_generate_reference('PRAN-BUY');
    $notes = trim(
        "Project slug: {$projectSlug}\nProject name: " . (string)$projectName . "\n\n" . (string)$additionalNotes
    );

    $stmt = $conn->prepare(
        "INSERT INTO buy_requests (
            request_reference, buyer_user_id, project_id, requested_volume,
            purchase_purpose, reporting_year, additional_notes, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'RECEIVED')"
    );
    $stmt->bind_param(
        'siiisss',
        $requestReference,
        $buyerUserId,
        $projectId,
        $requestedVolume,
        $purchasePurpose,
        $reportingYear,
        $notes
    );
    $stmt->execute();
    $requestId = $conn->insert_id;
    $stmt->close();

    pran_notify_team(
        $conn,
        'BUY_REQUEST',
        '[Buy Request] ' . $projectSlug . ' - ' . $requestReference,
        "REQUEST DETAILS\nType: Buy Request\nReference: {$requestReference}\nProject: {$projectSlug} - " . (string)$projectName . "\nVolume: {$requestedVolume}\nPurpose: {$purchasePurpose}\n\nUSER DETAILS\nBuyer User ID: {$buyerUserId}\nEmail: " . (string)($user['email'] ?? '') . "\nLedger ID: " . (string)($user['ledger_id'] ?? ''),
        'buy_requests',
        $requestId
    );

    $conn->close();
    pran_redirect('BuyRequest.php?success=1');
} catch (Throwable $e) {
    error_log('Buy request failed: ' . $e->getMessage());
    $project = urlencode((string)($_POST['project_slug'] ?? ''));
    pran_fail('BuyRequest.php?project=' . $project, 'Request failed. ' . $e->getMessage());
}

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
        throw new RuntimeException('Only compliance entities can upload compliance documents.');
    }

    $entityId = (int)($user['entity_ref_id'] ?? 0);
    if ($entityId <= 0) {
        throw new RuntimeException('Compliance profile is not linked to this account.');
    }

    $documentType = (string)(pran_post_string('document_type', 40) ?: '');
    $allowed = ['BRSR_REPORT','ESG_REPORT','EMISSIONS_DATA','ENERGY_AUDIT_REPORT','PRIOR_CCTS_FILING','OTHER'];
    if (!in_array($documentType, $allowed, true)) {
        throw new RuntimeException('Invalid document type.');
    }

    $baseFolder = 'ce_' . $entityId . '_documents';
    $path = pran_upload_file(['document_file'], strtolower($documentType), $baseFolder);
    if ($path === null) {
        throw new RuntimeException('Please choose a file to upload.');
    }

    $fileName = isset($_FILES['document_file']['name']) ? (string)$_FILES['document_file']['name'] : null;
    $conn = pran_db();
    $stmt = $conn->prepare(
        'INSERT INTO compliance_documents (entity_id, document_type, file_name, file_path, uploaded_by)
         VALUES (?, ?, ?, ?, ?)'
    );
    $userId = (int)$user['id'];
    $stmt->bind_param('isssi', $entityId, $documentType, $fileName, $path, $userId);
    $stmt->execute();
    $documentId = $conn->insert_id;
    $stmt->close();

    pran_notify_team(
        $conn,
        'COMPLIANCE_DOCUMENT',
        '[Compliance Document] Entity #' . $entityId . ' - ' . $documentType,
        "REQUEST DETAILS\nType: Compliance Document Upload\nDocument: {$documentType}\nPath: {$path}\n\nUSER DETAILS\nEntity ID: {$entityId}\nEmail: " . (string)($user['email'] ?? ''),
        'compliance_documents',
        $documentId
    );

    $conn->close();
    pran_redirect('DashB/ComplianceDashboard.php?uploaded=1');
} catch (Throwable $e) {
    error_log('Compliance document upload failed: ' . $e->getMessage());
    pran_fail('DashB/ComplianceDashboard.php', 'Upload failed. ' . $e->getMessage());
}

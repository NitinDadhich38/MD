<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

set_time_limit(300);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

try {
    $conn = pran_db();
    $conn->begin_transaction();

    $legalName = pran_post_string('legal_name', 255);
    $pan = strtoupper((string)(pran_post_string('pan', 10) ?: ''));
    $contactEmail = pran_post_string('contact_email', 255);
    $password = pran_post_string('password', 255);

    if ($legalName === null || $pan === '' || $contactEmail === null || $password === null) {
        throw new RuntimeException('Legal name, PAN, contact email, and password are required.');
    }

    if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Please enter a valid email address.');
    }

    if (strlen($password) < 8) {
        throw new RuntimeException('Password must be at least 8 characters.');
    }

    if (pran_email_exists($conn, $contactEmail)) {
        throw new RuntimeException('This email address is already registered. Please log in instead.');
    }

    $sector = pran_post_string('ccts_sector', 40);
    $plantState = pran_post_string('plant_state', 100);
    $entityType = 'COMPLIANCE_ENTITY';
    $ledgerId = pran_generate_ledger_id($entityType, $sector ?: $plantState);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO users (email, password_hash, display_name, entity_type, ledger_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $contactEmail, $passwordHash, $legalName, $entityType, $ledgerId);
    $stmt->execute();
    $userId = $conn->insert_id;
    $stmt->close();

    $isCctsObligated = (int)($_POST['is_ccts_obligated'] ?? 0);
    $stmt = $conn->prepare(
        "INSERT INTO compliance_entities (
            user_id, legal_name, cin, pan, gstin, bee_entity_id, ccts_sector,
            is_ccts_obligated, annual_production_capacity, contact_person_name,
            contact_person_designation, contact_email, contact_phone, plant_state,
            plant_district, registered_address
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $cin = pran_post_string('cin', 21);
    $gstin = strtoupper((string)(pran_post_string('gstin', 15) ?: ''));
    $beeEntityId = pran_post_string('bee_entity_id', 50);
    $capacity = pran_post_string('annual_production_capacity', 1000);
    $contactName = pran_post_string('contact_person_name', 255);
    $contactDesignation = pran_post_string('contact_person_designation', 100);
    $contactPhone = pran_post_string('contact_phone', 15);
    $plantDistrict = pran_post_string('plant_district', 150);
    $registeredAddress = pran_post_string('registered_address', 2000);

    $stmt->bind_param(
        'issssssissssssss',
        $userId,
        $legalName,
        $cin,
        $pan,
        $gstin,
        $beeEntityId,
        $sector,
        $isCctsObligated,
        $capacity,
        $contactName,
        $contactDesignation,
        $contactEmail,
        $contactPhone,
        $plantState,
        $plantDistrict,
        $registeredAddress
    );
    $stmt->execute();
    $entityId = $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE users SET entity_ref_id = ? WHERE id = ?');
    $stmt->bind_param('ii', $entityId, $userId);
    $stmt->execute();
    $stmt->close();

    $baseFolder = 'ce_' . $entityId . '_' . pran_clean_folder_name($legalName);
    $documentMap = [
        'pan_card' => 'PAN_CARD',
        'gst_certificate' => 'GST_CERTIFICATE',
        'incorporation_certificate' => 'INCORPORATION_CERT',
        'authorised_signatory_id' => 'AUTHORISED_SIGNATORY_ID',
        'board_resolution' => 'BOARD_RESOLUTION',
    ];

    foreach ($documentMap as $field => $docType) {
        $path = pran_upload_file([$field], 'kyc', $baseFolder);
        if ($path !== null) {
            $originalName = isset($_FILES[$field]['name']) ? (string)$_FILES[$field]['name'] : null;
            $stmt = $conn->prepare(
                'INSERT INTO compliance_documents (entity_id, document_type, file_name, file_path, uploaded_by)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('isssi', $entityId, $docType, $originalName, $path, $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    pran_notify_team(
        $conn,
        'REGISTRATION_KYC',
        '[Registration KYC] Compliance Entity - ' . $legalName,
        "REQUEST DETAILS\nType: Compliance Entity Registration\nLedger ID: {$ledgerId}\nSector: {$sector}\n\nUSER DETAILS\nEntity: {$legalName}\nEmail: {$contactEmail}\nPhone: " . (string)$contactPhone,
        'compliance_entities',
        $entityId
    );

    $conn->commit();
    pran_redirect('ComplianceEntity.html?success=1');
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    error_log('Compliance entity registration failed: ' . $e->getMessage());
    pran_fail('ComplianceEntity.html', 'Registration failed. ' . $e->getMessage());
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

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

    $officialName = pran_post_string('officialName', 255);
    $officialEmail = pran_post_string('contactEmail', 255);
    $officerEmail = pran_post_string('officerEmail', 255) ?: $officialEmail;
    $password = pran_post_string('password', 255);

    if ($officialName === null || $officerEmail === null || $password === null) {
        throw new RuntimeException('Official name, officer email, and password are required.');
    }

    if (!filter_var($officerEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Please enter a valid officer email address.');
    }

    if (strlen($password) < 8) {
        throw new RuntimeException('Password must be at least 8 characters.');
    }

    if (pran_email_exists($conn, $officerEmail)) {
        throw new RuntimeException('This email address is already registered. Please log in instead.');
    }

    if (pran_checkbox('termsConsent') !== 1) {
        throw new RuntimeException('Please accept the terms.');
    }

    $localBodyType = pran_post_string('localBodyType', 100);
    if ($localBodyType === 'other') {
        $localBodyType = pran_post_string('otherLocalBodyType', 100);
    }

    $state = pran_post_string('state', 100);
    $entityType = 'MUNICIPAL';
    $ledgerId = pran_generate_ledger_id($entityType, $state);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO users (email, password_hash, display_name, entity_type, ledger_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $officerEmail, $passwordHash, $officialName, $entityType, $ledgerId);
    $stmt->execute();
    $userId = $conn->insert_id;
    $stmt->close();

    $data = [
        $userId,
        $localBodyType,
        $officialName,
        pran_post_string('ulbCode', 100),
        pran_post_string('establishmentDate', 20),
        $state,
        pran_post_string('district', 150),
        pran_post_string('block', 150),
        pran_post_string('cityVillage', 150),
        pran_post_string('pincode', 10),
        pran_post_string('website', 255),
        pran_post_string('registeredAddress', 2000),
        $officialEmail,
        pran_post_string('contactPhone', 20),
        pran_post_string('officerName', 255),
        pran_post_string('designation', 150),
        $officerEmail,
        pran_post_string('officerPhone', 20),
        pran_post_string('idType', 60),
        pran_post_string('idNumber', 100),
        pran_post_int('population'),
        pran_post_int('wards'),
        pran_post_decimal('area'),
        pran_post_string('adminZone', 150),
    ];

    $sql = "INSERT INTO municipal_bodies (
        user_id, local_body_type, official_name, ulb_rural_code, establishment_date,
        state, district, block_tehsil, city_village, pincode, website,
        registered_address, official_email, office_contact, officer_name,
        officer_designation, officer_email, officer_mobile, officer_id_type,
        officer_id_number, population_served, total_wards_villages,
        total_area_sqkm, administrative_zone
    ) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")";

    $stmt = $conn->prepare($sql);
    $types = '';
    foreach ($data as $value) {
        $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
    }
    pran_bind_params($stmt, $types, $data);
    $stmt->execute();
    $municipalId = $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE users SET entity_ref_id = ? WHERE id = ?');
    $stmt->bind_param('ii', $municipalId, $userId);
    $stmt->execute();
    $stmt->close();

    $baseFolder = 'mb_' . $municipalId . '_' . pran_clean_folder_name($officialName);
    $officerIdProof = pran_upload_file(['idProof'], 'id_proof', $baseFolder);
    $govtNotification = pran_upload_file(['notificationCopy'], 'documents', $baseFolder);
    pran_upload_file(['logo'], 'logo', $baseFolder);
    pran_upload_file(['addressProof'], 'documents', $baseFolder);
    pran_upload_file(['panGst'], 'documents', $baseFolder);
    pran_upload_file(['authorizationLetter'], 'documents', $baseFolder);
    pran_upload_file(['additionalDoc'], 'documents', $baseFolder);
    pran_upload_file(['bankProof'], 'financial', $baseFolder);

    if ($officerIdProof !== null || $govtNotification !== null) {
        $stmt = $conn->prepare(
            'UPDATE municipal_bodies
             SET officer_id_proof = COALESCE(?, officer_id_proof),
                 govt_notification = COALESCE(?, govt_notification)
             WHERE id = ?'
        );
        $stmt->bind_param('ssi', $officerIdProof, $govtNotification, $municipalId);
        $stmt->execute();
        $stmt->close();
    }

    pran_notify_team(
        $conn,
        'REGISTRATION_KYC',
        '[Registration KYC] Municipal Body - ' . $officialName,
        "REQUEST DETAILS\nType: Municipal/Panchayat Registration\nLedger ID: {$ledgerId}\n\nUSER DETAILS\nEntity: {$officialName}\nEmail: {$officerEmail}\nPhone: " . (string)pran_post_string('officerPhone', 20),
        'municipal_bodies',
        $municipalId
    );

    $conn->commit();
    pran_redirect('MCP.html?success=1');
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    error_log('Municipal registration failed: ' . $e->getMessage());
    pran_fail('MCP.html', 'Registration failed. ' . $e->getMessage());
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

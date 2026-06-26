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
    $contactEmail = pran_post_string('headEmail', 255);
    $password = pran_post_string('password', 255);

    if ($officialName === null || $contactEmail === null || $password === null) {
        throw new RuntimeException('Official name, email, and password are required.');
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

    if (pran_checkbox('termsConsent') !== 1) {
        throw new RuntimeException('Please accept the terms.');
    }

    $state = pran_post_string('state', 100);
    $entityType = 'INSTITUTE';
    $ledgerId = pran_generate_ledger_id($entityType, $state);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO users (email, password_hash, display_name, entity_type, ledger_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $contactEmail, $passwordHash, $officialName, $entityType, $ledgerId);
    $stmt->execute();
    $userId = $conn->insert_id;
    $stmt->close();

    $data = [
        $userId,
        pran_post_string('entityType', 100),
        $officialName,
        pran_post_string('shortName', 100),
        pran_post_string('establishmentDate', 20),
        pran_post_string('instituteCode', 100),
        pran_post_string('website', 255),
        pran_post_string('registeredAddress', 2000),
        $state,
        pran_post_string('district', 150),
        pran_post_string('city', 150),
        pran_post_string('pincode', 10),
        pran_post_string('officialEmail', 255),
        pran_post_string('officePhone', 20),
        pran_post_string('headName', 255),
        pran_post_string('headDesignation', 150),
        $contactEmail,
        pran_post_string('headPhone', 20),
        pran_post_string('schoolBoard', 150),
        pran_post_string('udiseCode', 50),
        pran_post_string('schoolLevel', 100),
        pran_post_string('mgmtType', 100),
        pran_post_int('schoolStudents') ?? pran_post_int('collegeStudents') ?? pran_post_int('uniStudents'),
        pran_post_int('schoolTeachers') ?? pran_post_int('collegeFaculty') ?? pran_post_int('uniFaculty') ?? pran_post_int('resResearchers'),
        pran_post_string('affilUniversity', 255),
        pran_post_string('approvalBody', 255),
    ];

    $sql = "INSERT INTO institutes (
        user_id, entity_type, official_name, short_name, establishment_date,
        institute_code, website_url, registered_address, state, district,
        city_town, pincode, official_email, office_phone, contact_full_name,
        contact_designation, contact_email, contact_mobile, board_affiliation,
        udise_code, school_level, management_type, total_students, total_teachers,
        affiliated_university, approval_body
    ) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")";

    $stmt = $conn->prepare($sql);
    $types = '';
    foreach ($data as $value) {
        $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
    }
    pran_bind_params($stmt, $types, $data);
    $stmt->execute();
    $instituteId = $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE users SET entity_ref_id = ? WHERE id = ?');
    $stmt->bind_param('ii', $instituteId, $userId);
    $stmt->execute();
    $stmt->close();

    $baseFolder = 'in_' . $instituteId . '_' . pran_clean_folder_name($officialName);
    pran_upload_file(['estabCert'], 'certificates', $baseFolder);
    pran_upload_file(['headIdProof'], 'id_proof', $baseFolder);
    pran_upload_file(['addressProof'], 'documents', $baseFolder);
    pran_upload_file(['panGst'], 'documents', $baseFolder);
    pran_upload_file(['accredDocs'], 'certificates', $baseFolder);
    pran_upload_file(['catalogDoc'], 'documents', $baseFolder);
    pran_upload_file(['bankProof'], 'financial', $baseFolder);

    pran_notify_team(
        $conn,
        'REGISTRATION_KYC',
        '[Registration KYC] Institute - ' . $officialName,
        "REQUEST DETAILS\nType: Educational Institute Registration\nLedger ID: {$ledgerId}\n\nUSER DETAILS\nEntity: {$officialName}\nEmail: {$contactEmail}\nPhone: " . (string)pran_post_string('headPhone', 20),
        'institutes',
        $instituteId
    );

    $conn->commit();
    pran_redirect('EduI.html?success=1');
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    error_log('Institute registration failed: ' . $e->getMessage());
    pran_fail('EduI.html', 'Registration failed. ' . $e->getMessage());
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

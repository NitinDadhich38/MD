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

    $communityName = pran_post_string('communityName', 255);
    $contactEmail = pran_post_string('email', 255);
    $password = pran_post_string('password', 255);

    if ($communityName === null || $contactEmail === null || $password === null) {
        throw new RuntimeException('Community name, email, and password are required.');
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

    if (pran_checkbox('declaration') !== 1 || pran_checkbox('termsConsent') !== 1) {
        throw new RuntimeException('Please accept the declaration and terms.');
    }

    $communityType = pran_post_string('communityType', 100);
    if ($communityType === 'other') {
        $communityType = pran_post_string('otherCommunityType', 100);
    }

    $state = pran_post_string('state', 100);
    $entityType = 'COMMUNITY';
    $ledgerId = pran_generate_ledger_id($entityType, $state);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO users (email, password_hash, display_name, entity_type, ledger_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $contactEmail, $passwordHash, $communityName, $entityType, $ledgerId);
    $stmt->execute();
    $userId = $conn->insert_id;
    $stmt->close();

    $data = [
        $userId,
        $communityName,
        $communityType,
        pran_post_int('yearOfEstablishment'),
        pran_post_string('legalStatus', 100),
        pran_post_string('authPersonName', 255),
        pran_post_string('designation', 150),
        pran_post_string('contactNumber', 20),
        $contactEmail,
        pran_post_string('authGender', 50),
        pran_post_string('authAgeGroup', 50),
        pran_post_string('authRole', 100),
        pran_post_int('authExperience'),
        pran_post_string('authBio', 2000),
        pran_post_string('address', 2000),
        pran_post_string('cityVillage', 150),
        pran_post_string('district', 150),
        $state,
        pran_post_string('pincode', 10),
        pran_post_string('naturalFeature', 255),
        pran_post_string('mapLocation', 500),
        pran_post_string('mainWorkInput', 1000),
        pran_post_int('projectCount'),
        pran_post_string('areaCovered', 100),
        pran_post_string('co2Estimate', 100),
    ];

    $sql = "INSERT INTO communities (
        user_id, community_name, community_type, year_established, legal_status,
        contact_name, contact_designation, contact_number, contact_email,
        gender, age_group, role, years_experience, short_bio,
        address, city_village, district, state, pincode,
        nearest_natural_feature, google_map_link, main_areas_of_work,
        total_projects, area_covered, co2_reduction_estimate
    ) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")";

    $stmt = $conn->prepare($sql);
    $types = '';
    foreach ($data as $value) {
        $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
    }
    pran_bind_params($stmt, $types, $data);
    $stmt->execute();
    $communityId = $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE users SET entity_ref_id = ? WHERE id = ?');
    $stmt->bind_param('ii', $communityId, $userId);
    $stmt->execute();
    $stmt->close();

    $baseFolder = 'cm_' . $communityId . '_' . pran_clean_folder_name($communityName);
    $authIdProof = pran_upload_file(['authIdProof'], 'id_proof', $baseFolder);
    pran_upload_file(['regCertificate'], 'certificates', $baseFolder);
    pran_upload_file(['groupPhoto'], 'logo', $baseFolder);
    pran_upload_first_from_multiple('activityPhotos', 'photos', $baseFolder);

    if ($authIdProof !== null) {
        $stmt = $conn->prepare('UPDATE communities SET auth_person_id_proof = ? WHERE id = ?');
        $stmt->bind_param('si', $authIdProof, $communityId);
        $stmt->execute();
        $stmt->close();
    }

    pran_notify_team(
        $conn,
        'REGISTRATION_KYC',
        '[Registration KYC] Community - ' . $communityName,
        "REQUEST DETAILS\nType: Community Registration\nLedger ID: {$ledgerId}\n\nUSER DETAILS\nEntity: {$communityName}\nEmail: {$contactEmail}\nPhone: " . (string)pran_post_string('contactNumber', 20),
        'communities',
        $communityId
    );

    $conn->commit();
    pran_redirect('CommunitiesR.html?success=1');
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    error_log('Community registration failed: ' . $e->getMessage());
    pran_fail('CommunitiesR.html', 'Registration failed. ' . $e->getMessage());
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

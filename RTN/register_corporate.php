<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

set_time_limit(300);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

function corporate_quantity_to_int(?string $value): ?int
{
    if ($value === null) {
        return null;
    }

    switch ($value) {
        case '<1000':
            return 999;
        case '1000-5000':
            return 5000;
        case '5000-10000':
        case '10000+':
            return 10000;
        default:
            return (int)$value;
    }
}

try {
    $conn = pran_db();
    $conn->begin_transaction();

    $companyName = pran_post_string('companyName', 255);
    $corporateEmail = pran_post_string('corporateEmail', 255);
    $contactEmail = pran_post_string('contactEmail', 255) ?: $corporateEmail;
    $password = pran_post_string('password', 255);

    if ($companyName === null || $corporateEmail === null || $contactEmail === null || $password === null) {
        throw new RuntimeException('Company name, email, and password are required.');
    }

    if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Please enter a valid contact email address.');
    }

    if (strlen($password) < 8) {
        throw new RuntimeException('Password must be at least 8 characters.');
    }

    if (pran_email_exists($conn, $contactEmail)) {
        throw new RuntimeException('This contact email is already registered. Please log in instead.');
    }

    if (pran_checkbox('termsConsent') !== 1 || pran_checkbox('declaration') !== 1) {
        throw new RuntimeException('Please accept the declaration and terms.');
    }

    $companyType = pran_post_string('companyType', 60);
    if ($companyType === 'other') {
        $companyType = pran_post_string('otherCompanyType', 60);
    }

    $industrySector = pran_post_string('industrySector', 100);
    if ($industrySector === 'other') {
        $industrySector = pran_post_string('otherIndustry', 100);
    }

    $country = pran_post_string('country', 100);
    if ($country === 'other') {
        $country = pran_post_string('otherCountry', 100);
    }

    $city = null;
    $state = null;
    $cityState = pran_post_string('cityState', 200);
    if ($cityState !== null) {
        $parts = array_map('trim', explode(',', $cityState, 2));
        $city = $parts[0] ?? null;
        $state = $parts[1] ?? null;
    }

    $purposeMap = [
        'neutrality' => 'NEUTRALITY',
        'netzero' => 'NETZERO',
        'voluntary' => 'VOLUNTARY',
        'compliance' => 'COMPLIANCE',
    ];
    $purchasePurposeRaw = pran_post_string('purchasePurpose', 50);
    $purchasePurpose = $purposeMap[$purchasePurposeRaw] ?? 'VOLUNTARY';

    $entityType = 'CORPORATE_BUYER';
    $ledgerId = pran_generate_ledger_id($entityType, $state);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare(
        'INSERT INTO users (email, password_hash, display_name, entity_type, ledger_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssss', $contactEmail, $passwordHash, $companyName, $entityType, $ledgerId);
    $stmt->execute();
    $userId = $conn->insert_id;
    $stmt->close();

    $data = [
        $userId,
        $companyName,
        $companyType,
        $industrySector,
        pran_post_int('yearOfIncorporation'),
        pran_post_string('companyWebsite', 255),
        pran_post_string('address', 2000),
        $country ?: 'India',
        $city,
        $state,
        $corporateEmail,
        pran_post_string('companyContactNumber', 20),
        pran_post_string('authPersonName', 255),
        pran_post_string('designation', 150),
        $contactEmail,
        pran_post_string('contactPhone', 20),
        pran_post_string('linkedinProfile', 255),
        $purchasePurpose,
        corporate_quantity_to_int(pran_post_string('purchaseQuantity', 50)),
        pran_post_string('preferred_credit_categories', 1000),
        pran_post_string('existingSuppliers', 10) === 'yes' ? 1 : 0,
        pran_post_string('projectGeography', 255) === 'other' ? pran_post_string('otherRegion', 255) : pran_post_string('projectGeography', 255),
        pran_post_string('purchaseFrequency', 60),
        pran_post_decimal('annualBudget'),
        pran_post_string('cinNumber', 21),
        pran_post_string('gstNumber', 15),
    ];

    $sql = "INSERT INTO corporate_buyers (
        user_id, company_name, company_type, industry_sector, incorporation_year,
        website, registered_address, country, city, state,
        corporate_email, contact_number, contact_full_name, contact_designation,
        contact_email, contact_number_person, linkedin_profile,
        purchase_purpose, expected_quantity, preferred_credit_categories,
        has_existing_suppliers, preferred_geography, purchase_frequency,
        est_annual_budget_usd, cin, gstin
    ) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")";

    $stmt = $conn->prepare($sql);
    $types = '';
    foreach ($data as $value) {
        $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
    }
    pran_bind_params($stmt, $types, $data);
    $stmt->execute();
    $corporateId = $conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare('UPDATE users SET entity_ref_id = ? WHERE id = ?');
    $stmt->bind_param('ii', $corporateId, $userId);
    $stmt->execute();
    $stmt->close();

    $baseFolder = 'cbr_' . $corporateId . '_' . pran_clean_folder_name($companyName);
    $authIdProof = pran_upload_file(['authIdProof'], 'id_proof', $baseFolder);
    pran_upload_file(['panDocument'], 'documents', $baseFolder);
    pran_upload_file(['regCertificate'], 'certificates', $baseFolder);
    pran_upload_file(['sustainabilityReport'], 'reports', $baseFolder);
    pran_upload_file(['companyLogo'], 'logo', $baseFolder);

    if ($authIdProof !== null) {
        $stmt = $conn->prepare('UPDATE corporate_buyers SET authorized_person_id_proof = ? WHERE id = ?');
        $stmt->bind_param('si', $authIdProof, $corporateId);
        $stmt->execute();
        $stmt->close();
    }

    pran_notify_team(
        $conn,
        'REGISTRATION_KYC',
        '[Registration KYC] Corporate Buyer - ' . $companyName,
        "REQUEST DETAILS\nType: Corporate Buyer Registration\nLedger ID: {$ledgerId}\n\nUSER DETAILS\nEntity: {$companyName}\nEmail: {$contactEmail}\nPhone: " . (string)pran_post_string('contactPhone', 20),
        'corporate_buyers',
        $corporateId
    );

    $conn->commit();

    $redirect = $purchasePurpose === 'COMPLIANCE'
        ? 'CBR.html?success=1&compliance=1'
        : 'CBR.html?success=1';
    pran_redirect($redirect);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    error_log('Corporate Buyer registration failed: ' . $e->getMessage());
    pran_fail('CBR.html', 'Registration failed. ' . $e->getMessage());
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

try {
    $user = pran_require_login('../Login.html');
    $sellerUserId = (int)$user['id'];
    $sellerEntityType = (string)($user['entity_type'] ?? '');

    $allowedSellerTypes = ['NGO', 'CORPORATE_BUYER', 'COMMUNITY', 'INSTITUTE', 'MUNICIPAL'];
    if (!in_array($sellerEntityType, $allowedSellerTypes, true)) {
        throw new RuntimeException('This account type cannot submit voluntary marketplace projects.');
    }

    $protocolType = strtoupper((string)(pran_post_string('protocol_type', 20) ?: ''));
    if (!in_array($protocolType, ['SOLAR', 'TREE'], true)) {
        throw new RuntimeException('Invalid project protocol.');
    }

    $protocolDataJson = $_POST['protocol_data'] ?? '{}';
    if (!is_string($protocolDataJson)) {
        throw new RuntimeException('Invalid project data.');
    }

    $protocolData = json_decode($protocolDataJson, true);
    if (!is_array($protocolData)) {
        throw new RuntimeException('Invalid project data JSON.');
    }

    $identity = is_array($protocolData['identity'] ?? null) ? $protocolData['identity'] : [];
    $location = is_array($protocolData['location'] ?? null) ? $protocolData['location'] : [];
    $technical = is_array($protocolData['technical'] ?? null) ? $protocolData['technical'] : [];
    $summary = is_array($protocolData['summary'] ?? null) ? $protocolData['summary'] : [];

    $name = trim((string)($identity['projectName'] ?? ''));
    if ($name === '') {
        throw new RuntimeException('Project name is required.');
    }

    $locationState = (string)($location['state'] ?? '');
    $locationDistrict = (string)($location['district'] ?? '');
    $shortDescription = (string)($identity['objective'] ?? $identity['description'] ?? '');

    $estimatedTco2e = 0.0;
    if (isset($summary['estimatedAnnualTco2e'])) {
        $estimatedTco2e = (float)$summary['estimatedAnnualTco2e'];
    } elseif (isset($summary['annualCredits'])) {
        $estimatedTco2e = (float)$summary['annualCredits'];
    } elseif ($protocolType === 'SOLAR') {
        $estimatedTco2e = ((float)($technical['capacityKW'] ?? 0)) * 1.2;
    } else {
        $estimatedTco2e = ((float)($location['areaHectares'] ?? 0)) * 15;
    }
    $estimatedCredits = (int)floor(max(0, $estimatedTco2e));

    $baseFolder = 'project_' . strtolower($protocolType) . '_' . pran_clean_folder_name($name);
    $coverImagePath = pran_upload_first_from_multiple('galleryInput', 'cover', $baseFolder);

    $conn = pran_db();

    do {
        $slug = 'PRAN-' . random_int(1000, 9999);
        $existing = pran_select($conn, 'SELECT id FROM projects WHERE slug = ? LIMIT 1', 's', [$slug]);
    } while (count($existing) > 0);

    $stmt = $conn->prepare(
        "INSERT INTO projects (
            seller_user_id, seller_entity_type, protocol_type, name, slug,
            short_description, full_description, location_state, location_district,
            estimated_tco2e_per_year, estimated_credits, protocol_data, cover_image_path, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'SUBMITTED')"
    );

    $fullDescription = $shortDescription;
    $stmt->bind_param(
        'issssssssdiss',
        $sellerUserId,
        $sellerEntityType,
        $protocolType,
        $name,
        $slug,
        $shortDescription,
        $fullDescription,
        $locationState,
        $locationDistrict,
        $estimatedTco2e,
        $estimatedCredits,
        $protocolDataJson,
        $coverImagePath
    );
    $stmt->execute();
    $projectId = $conn->insert_id;
    $stmt->close();

    pran_notify_team(
        $conn,
        'PROJECT_SUBMISSION',
        '[Project Submission] ' . $protocolType . ' - ' . $name,
        "REQUEST DETAILS\nType: Project Submission\nProtocol: {$protocolType}\nProject: {$name}\nSlug: {$slug}\n\nUSER DETAILS\nUser ID: {$sellerUserId}\nEntity Type: {$sellerEntityType}\nLedger ID: " . (string)($user['ledger_id'] ?? ''),
        'projects',
        $projectId
    );

    $conn->close();
    pran_redirect(($protocolType === 'SOLAR' ? 'SP.html' : 'TP.html') . '?success=1');
} catch (Throwable $e) {
    error_log('Project submission failed: ' . $e->getMessage());
    $target = (strtoupper((string)($_POST['protocol_type'] ?? '')) === 'TREE') ? 'TP.html' : 'SP.html';
    pran_fail($target, 'Project submission failed. ' . $e->getMessage());
}

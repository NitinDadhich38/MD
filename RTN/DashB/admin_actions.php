<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

try {
    $admin = pran_require_admin('../Login.html');
    $adminId = (int)$admin['id'];
    $conn = pran_db();

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    $entityTables = [
        'ngos' => true,
        'corporate_buyers' => true,
        'communities' => true,
        'institutes' => true,
        'municipal_bodies' => true,
        'compliance_entities' => true,
    ];

    if (($action === 'approve_entity' || $action === 'reject_entity') && $id > 0) {
        $table = (string)($_POST['table'] ?? '');
        if (!isset($entityTables[$table])) {
            throw new RuntimeException('Invalid entity table.');
        }

        $status = $action === 'approve_entity' ? 'APPROVED' : 'REJECTED';
        $sql = "UPDATE {$table} SET kyc_status = ?";
        if ($table === 'ngos' || $table === 'corporate_buyers' || $table === 'compliance_entities') {
            $sql .= ', kyc_reviewed_by = ?, kyc_reviewed_at = NOW()';
        }
        $sql .= ' WHERE id = ?';

        if ($table === 'ngos' || $table === 'corporate_buyers' || $table === 'compliance_entities') {
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('sii', $status, $adminId, $id);
        } else {
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('si', $status, $id);
        }
        $stmt->execute();
        $stmt->close();

        pran_redirect('Admin.php?msg=entity_updated');
    }

    if (($action === 'approve_project' || $action === 'reject_project') && $id > 0) {
        $status = $action === 'approve_project' ? 'APPROVED' : 'REJECTED';
        $reason = pran_post_string('rejection_reason', 1000);
        $stmt = $conn->prepare(
            'UPDATE projects
             SET status = ?, rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW()
             WHERE id = ?'
        );
        $stmt->bind_param('ssii', $status, $reason, $adminId, $id);
        $stmt->execute();
        $stmt->close();

        pran_redirect('Admin.php?msg=project_updated');
    }

    if ($action === 'update_buy_request' && $id > 0) {
        $allowed = ['RECEIVED','TEAM_REVIEWING','CONNECTING_PARTIES','QUOTE_SHARED','BUYER_CONFIRMED','COMPLETED','DECLINED','CANCELLED'];
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, $allowed, true)) {
            throw new RuntimeException('Invalid buy request status.');
        }
        $internalNotes = pran_post_string('internal_notes', 2000);
        $assignedTo = pran_post_string('assigned_to', 255);
        $stmt = $conn->prepare('UPDATE buy_requests SET status = ?, internal_notes = ?, assigned_to = ? WHERE id = ?');
        $stmt->bind_param('sssi', $status, $internalNotes, $assignedTo, $id);
        $stmt->execute();
        $stmt->close();

        pran_redirect('Admin.php?msg=buy_request_updated');
    }

    if ($action === 'update_service_request' && $id > 0) {
        $allowed = ['RECEIVED','IN_PROGRESS','COMPLETED','DECLINED'];
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, $allowed, true)) {
            throw new RuntimeException('Invalid service request status.');
        }
        $stmt = $conn->prepare('UPDATE compliance_service_requests SET status = ? WHERE id = ?');
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        $stmt->close();

        pran_redirect('Admin.php?msg=service_request_updated');
    }

    if ($action === 'update_trade_request' && $id > 0) {
        $allowed = ['RECEIVED','TEAM_REVIEWING','FACILITATING','COMPLETED','DECLINED'];
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, $allowed, true)) {
            throw new RuntimeException('Invalid trade request status.');
        }
        $internalNotes = pran_post_string('internal_notes', 2000);
        $assignedTo = pran_post_string('assigned_to', 255);
        $stmt = $conn->prepare('UPDATE compliance_trade_requests SET status = ?, internal_notes = ?, assigned_to = ? WHERE id = ?');
        $stmt->bind_param('sssi', $status, $internalNotes, $assignedTo, $id);
        $stmt->execute();
        $stmt->close();

        pran_redirect('Admin.php?msg=trade_request_updated');
    }

    if ($action === 'create_assessment' && $id > 0) {
        $result = (string)($_POST['result'] ?? '');
        if (!in_array($result, ['SURPLUS','DEFICIT','BALANCED'], true)) {
            throw new RuntimeException('Invalid assessment result.');
        }

        $amount = pran_post_int('amount_cccs');
        if ($amount === null || $amount < 0) {
            throw new RuntimeException('Please enter a valid CCC amount.');
        }

        $reportingYear = pran_post_string('reporting_year', 7);
        $notes = pran_post_string('methodology_notes', 4000);

        $stmt = $conn->prepare(
            'INSERT INTO compliance_assessments
             (entity_id, result, amount_cccs, methodology_notes, reporting_year, calculated_by)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('isissi', $id, $result, $amount, $notes, $reportingYear, $adminId);
        $stmt->execute();
        $stmt->close();

        pran_redirect('Admin.php?msg=assessment_created');
    }

    throw new RuntimeException('Invalid action.');
} catch (Throwable $e) {
    error_log('Admin action failed: ' . $e->getMessage());
    pran_fail('Admin.php', $e->getMessage());
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

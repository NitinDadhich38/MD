<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$admin = pran_require_admin('../Login.html');
$error = null;

function admin_rows(mysqli $conn, string $sql): array
{
    try {
        return pran_select($conn, $sql);
    } catch (Throwable $e) {
        error_log('Admin query failed: ' . $e->getMessage());
        return [];
    }
}

try {
    $db = pran_db();

    $entities = array_merge(
        admin_rows($db, "SELECT 'ngos' AS source_table, 'NGO' AS type_label, id, ngo_name AS name, COALESCE(person_email, org_email) AS email, kyc_status FROM ngos WHERE kyc_status IN ('PENDING','UNDER_REVIEW') ORDER BY id DESC"),
        admin_rows($db, "SELECT 'corporate_buyers' AS source_table, 'Corporate Buyer' AS type_label, id, company_name AS name, contact_email AS email, kyc_status FROM corporate_buyers WHERE kyc_status IN ('PENDING','UNDER_REVIEW') ORDER BY created_at DESC"),
        admin_rows($db, "SELECT 'communities' AS source_table, 'Community' AS type_label, id, community_name AS name, contact_email AS email, kyc_status FROM communities WHERE kyc_status IN ('PENDING','UNDER_REVIEW') ORDER BY created_at DESC"),
        admin_rows($db, "SELECT 'institutes' AS source_table, 'Institute' AS type_label, id, official_name AS name, contact_email AS email, kyc_status FROM institutes WHERE kyc_status IN ('PENDING','UNDER_REVIEW') ORDER BY created_at DESC"),
        admin_rows($db, "SELECT 'municipal_bodies' AS source_table, 'Municipal/Panchayat' AS type_label, id, official_name AS name, officer_email AS email, kyc_status FROM municipal_bodies WHERE kyc_status IN ('PENDING','UNDER_REVIEW') ORDER BY created_at DESC"),
        admin_rows($db, "SELECT 'compliance_entities' AS source_table, 'Compliance Entity' AS type_label, id, legal_name AS name, contact_email AS email, kyc_status FROM compliance_entities WHERE kyc_status IN ('PENDING','UNDER_REVIEW') ORDER BY created_at DESC")
    );

    $projects = admin_rows($db, "SELECT id, slug, name, protocol_type, seller_entity_type, estimated_credits, status, created_at FROM projects WHERE status IN ('SUBMITTED','UNDER_REVIEW') ORDER BY created_at DESC");
    $buyRequests = admin_rows($db, "SELECT id, request_reference, buyer_user_id, project_id, requested_volume, purchase_purpose, status, assigned_to, internal_notes, created_at FROM buy_requests ORDER BY created_at DESC LIMIT 50");
    $serviceRequests = admin_rows($db, "SELECT id, entity_id, services_requested, reporting_year, urgency, status, created_at FROM compliance_service_requests ORDER BY created_at DESC LIMIT 50");
    $tradeRequests = admin_rows($db, "SELECT id, request_reference, entity_id, exchange, direction, volume_cccs, deadline, status, assigned_to, internal_notes, created_at FROM compliance_trade_requests ORDER BY created_at DESC LIMIT 50");
    $complianceEntities = admin_rows($db, "SELECT id, legal_name, ccts_sector, kyc_status FROM compliance_entities ORDER BY created_at DESC LIMIT 50");

    $db->close();
} catch (Throwable $e) {
    $error = $e->getMessage();
    $entities = $projects = $buyRequests = $serviceRequests = $tradeRequests = $complianceEntities = [];
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>PRΛN | Admin Control Center</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --col-primary: #14532D;
            --col-accent: #16A34A;
            --text-main: #022C22;
            --text-body: #374151;
            --text-muted: #64748B;
            --border: #E2E8F0;
            --bg: #F8FAFC;
            --font-display: "Space Grotesk", sans-serif;
            --font-body: "Manrope", sans-serif;
            --nav-height: 80px;
        }
        * { box-sizing: border-box; }
        body { margin: 0; padding-top: var(--nav-height); min-height: 100vh; background: var(--bg); color: var(--text-main); font-family: var(--font-body); }
        .glass-nav { position: fixed; top: 0; left: 0; width: 100%; height: var(--nav-height); background: rgba(255,255,255,0.72); backdrop-filter: blur(24px); border-bottom: 1px solid rgba(22,163,74,0.15); z-index: 10; display:flex; align-items:center; justify-content:space-between; padding:0 48px; }
        .nav-logo { font-family: var(--font-display); font-size: 1.75rem; font-weight: 700; color: var(--col-primary); text-decoration:none; }
        .nav-logo span { color: var(--col-accent); }
        .nav-actions { display:flex; gap:18px; align-items:center; }
        .nav-actions a { color: var(--text-body); text-decoration:none; font-weight:700; }
        .container { width: min(1280px, calc(100% - 40px)); margin: 0 auto; padding: 44px 0 80px; }
        .dash-header { display:flex; justify-content:space-between; gap:20px; align-items:flex-end; margin-bottom: 28px; }
        h1, h2 { font-family: var(--font-display); color: var(--col-primary); margin: 0; }
        h1 { font-size: 2.25rem; }
        .muted { color: var(--text-muted); }
        .panel { background:#fff; border:1px solid rgba(22,163,74,0.1); border-radius:16px; padding:24px; box-shadow:0 1px 2px rgba(0,0,0,0.04); margin-bottom:28px; }
        .panel-head { display:flex; justify-content:space-between; align-items:center; gap:16px; margin-bottom:18px; }
        .pill { display:inline-flex; align-items:center; border-radius:999px; padding:5px 10px; font-size:0.75rem; font-weight:800; text-transform:uppercase; background:#F0FDF4; color:#15803D; border:1px solid #BBF7D0; }
        table { width:100%; border-collapse:collapse; font-size:0.92rem; }
        th { text-align:left; color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:0.06em; border-bottom:2px solid #F1F5F9; padding:12px; }
        td { border-bottom:1px solid #F1F5F9; padding:12px; vertical-align:top; }
        tr:last-child td { border-bottom:none; }
        .actions { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
        button, select, input, textarea { font: inherit; }
        button { border:0; border-radius:8px; padding:8px 12px; font-weight:800; cursor:pointer; }
        .approve { background:#16A34A; color:#fff; }
        .reject { background:#FEE2E2; color:#991B1B; }
        .update { background:#14532D; color:#fff; }
        select, input, textarea { border:1px solid var(--border); border-radius:8px; padding:8px 10px; background:#fff; color:var(--text-main); }
        textarea { min-width: 220px; min-height: 38px; resize: vertical; }
        .empty { padding:18px; background:#F8FAFC; border-radius:10px; color:var(--text-muted); }
        .error { padding:14px 16px; background:#FEE2E2; color:#991B1B; border-radius:10px; margin-bottom:20px; }
        @media (max-width: 820px) {
            .glass-nav { padding:0 20px; }
            .dash-header { display:block; }
            table, thead, tbody, tr, th, td { display:block; }
            thead { display:none; }
            td { padding:10px 0; }
        }
    </style>
</head>
<body>
    <nav class="glass-nav">
        <a href="../../index.html" class="nav-logo"><span>PRΛN</span></a>
        <div class="nav-actions">
            <a href="../logout.php">Logout</a>
        </div>
    </nav>

    <main class="container">
        <div class="dash-header">
            <div>
                <h1>Admin Control Center</h1>
                <p class="muted">KYC review, project review, and request management queues.</p>
            </div>
            <span class="pill"><?= h($admin['email'] ?? '') ?></span>
        </div>

        <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
        <?php if (isset($_GET['msg'])): ?><div class="panel"><strong>Updated.</strong> Queue state has been saved.</div><?php endif; ?>
        <?php if (isset($_GET['error'])): ?><div class="error"><?= h($_GET['error']) ?></div><?php endif; ?>

        <section class="panel">
            <div class="panel-head">
                <h2>Pending KYC Entities</h2>
                <span class="pill"><?= count($entities) ?> pending</span>
            </div>
            <?php if (count($entities) === 0): ?>
                <div class="empty">No pending entity KYC rows.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Entity</th><th>Type</th><th>Email</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($entities as $row): ?>
                        <tr>
                            <td><strong><?= h($row['name']) ?></strong><br><span class="muted">#<?= (int)$row['id'] ?></span></td>
                            <td><?= h($row['type_label']) ?></td>
                            <td><?= h($row['email']) ?></td>
                            <td><span class="pill"><?= h($row['kyc_status']) ?></span></td>
                            <td>
                                <div class="actions">
                                    <form action="admin_actions.php" method="POST">
                                        <input type="hidden" name="action" value="approve_entity">
                                        <input type="hidden" name="table" value="<?= h($row['source_table']) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="approve">Approve</button>
                                    </form>
                                    <form action="admin_actions.php" method="POST">
                                        <input type="hidden" name="action" value="reject_entity">
                                        <input type="hidden" name="table" value="<?= h($row['source_table']) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="reject">Reject</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Pending Projects</h2>
                <span class="pill"><?= count($projects) ?> pending</span>
            </div>
            <?php if (count($projects) === 0): ?>
                <div class="empty">No pending projects.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Project</th><th>Protocol</th><th>Credits</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($projects as $row): ?>
                        <tr>
	                            <td><strong><?= h($row['name']) ?></strong><br><span class="muted"><?= h($row['slug']) ?></span><br><a href="RP.php?id=<?= (int)$row['id'] ?>">Open project detail</a></td>
                            <td><?= h($row['protocol_type']) ?></td>
                            <td><?= number_format((int)$row['estimated_credits']) ?></td>
                            <td><span class="pill"><?= h($row['status']) ?></span></td>
                            <td>
                                <div class="actions">
                                    <form action="admin_actions.php" method="POST">
                                        <input type="hidden" name="action" value="approve_project">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="approve">Approve</button>
                                    </form>
                                    <form action="admin_actions.php" method="POST">
                                        <input type="hidden" name="action" value="reject_project">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <input type="text" name="rejection_reason" placeholder="Reason">
                                        <button type="submit" class="reject">Reject</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Buy Requests</h2><span class="pill"><?= count($buyRequests) ?> recent</span></div>
            <?php if (count($buyRequests) === 0): ?>
                <div class="empty">No buy requests yet.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Reference</th><th>Volume</th><th>Purpose</th><th>Status</th><th>Update</th></tr></thead>
                    <tbody>
                    <?php foreach ($buyRequests as $row): ?>
                        <tr>
                            <td><strong><?= h($row['request_reference']) ?></strong><br><span class="muted">Buyer #<?= (int)$row['buyer_user_id'] ?> · Project #<?= (int)$row['project_id'] ?></span></td>
                            <td><?= number_format((int)$row['requested_volume']) ?></td>
                            <td><?= h($row['purchase_purpose']) ?></td>
                            <td><span class="pill"><?= h($row['status']) ?></span></td>
                            <td>
                                <form class="actions" action="admin_actions.php" method="POST">
                                    <input type="hidden" name="action" value="update_buy_request">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <select name="status">
                                        <?php foreach (['RECEIVED','TEAM_REVIEWING','CONNECTING_PARTIES','QUOTE_SHARED','BUYER_CONFIRMED','COMPLETED','DECLINED','CANCELLED'] as $status): ?>
                                            <option value="<?= $status ?>" <?= $row['status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="assigned_to" value="<?= h($row['assigned_to']) ?>" placeholder="Assigned to">
                                    <textarea name="internal_notes" placeholder="Internal notes"><?= h($row['internal_notes']) ?></textarea>
                                    <button type="submit" class="update">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Compliance Service Requests</h2><span class="pill"><?= count($serviceRequests) ?> recent</span></div>
            <?php if (count($serviceRequests) === 0): ?>
                <div class="empty">No compliance service requests yet.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Entity</th><th>Services</th><th>Urgency</th><th>Status</th><th>Update</th></tr></thead>
                    <tbody>
                    <?php foreach ($serviceRequests as $row): ?>
                        <tr>
                            <td>#<?= (int)$row['entity_id'] ?></td>
                            <td><?= h($row['services_requested']) ?><br><span class="muted"><?= h($row['reporting_year']) ?></span></td>
                            <td><?= h($row['urgency']) ?></td>
                            <td><span class="pill"><?= h($row['status']) ?></span></td>
                            <td>
                                <form class="actions" action="admin_actions.php" method="POST">
                                    <input type="hidden" name="action" value="update_service_request">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <select name="status">
                                        <?php foreach (['RECEIVED','IN_PROGRESS','COMPLETED','DECLINED'] as $status): ?>
                                            <option value="<?= $status ?>" <?= $row['status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="update">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Manual Compliance Assessment</h2><span class="pill"><?= count($complianceEntities) ?> entities</span></div>
            <?php if (count($complianceEntities) === 0): ?>
                <div class="empty">No compliance entities available.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Entity</th><th>Sector</th><th>KYC</th><th>Assessment Entry</th></tr></thead>
                    <tbody>
                    <?php foreach ($complianceEntities as $row): ?>
                        <tr>
                            <td><strong><?= h($row['legal_name']) ?></strong><br><span class="muted">#<?= (int)$row['id'] ?></span></td>
                            <td><?= h($row['ccts_sector']) ?></td>
                            <td><span class="pill"><?= h($row['kyc_status']) ?></span></td>
                            <td>
                                <form class="actions" action="admin_actions.php" method="POST">
                                    <input type="hidden" name="action" value="create_assessment">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <select name="result">
                                        <option value="SURPLUS">SURPLUS</option>
                                        <option value="DEFICIT">DEFICIT</option>
                                        <option value="BALANCED">BALANCED</option>
                                    </select>
                                    <input type="number" name="amount_cccs" min="0" placeholder="CCCs" required>
                                    <input type="text" name="reporting_year" placeholder="2024-25">
                                    <textarea name="methodology_notes" placeholder="Methodology notes"></textarea>
                                    <button type="submit" class="update">Save Assessment</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Trade Facilitation Requests</h2><span class="pill"><?= count($tradeRequests) ?> recent</span></div>
            <?php if (count($tradeRequests) === 0): ?>
                <div class="empty">No trade facilitation requests yet.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Reference</th><th>Direction</th><th>Exchange</th><th>Status</th><th>Update</th></tr></thead>
                    <tbody>
                    <?php foreach ($tradeRequests as $row): ?>
                        <tr>
                            <td><strong><?= h($row['request_reference']) ?></strong><br><span class="muted">Entity #<?= (int)$row['entity_id'] ?> · <?= number_format((int)$row['volume_cccs']) ?> CCCs</span></td>
                            <td><?= h($row['direction']) ?></td>
                            <td><?= h($row['exchange']) ?></td>
                            <td><span class="pill"><?= h($row['status']) ?></span></td>
                            <td>
                                <form class="actions" action="admin_actions.php" method="POST">
                                    <input type="hidden" name="action" value="update_trade_request">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <select name="status">
                                        <?php foreach (['RECEIVED','TEAM_REVIEWING','FACILITATING','COMPLETED','DECLINED'] as $status): ?>
                                            <option value="<?= $status ?>" <?= $row['status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="assigned_to" value="<?= h($row['assigned_to']) ?>" placeholder="Assigned to">
                                    <textarea name="internal_notes" placeholder="Internal notes"><?= h($row['internal_notes']) ?></textarea>
                                    <button type="submit" class="update">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = pran_require_login('../Login.html');
if (($user['entity_type'] ?? '') !== 'COMPLIANCE_ENTITY') {
    http_response_code(403);
    exit('Forbidden');
}

$entityId = (int)($user['entity_ref_id'] ?? 0);
$profile = null;
$documents = $assessments = $serviceRequests = $tradeRequests = [];
$error = null;

try {
    $db = pran_db();
    if ($entityId > 0) {
        $rows = pran_select($db, 'SELECT * FROM compliance_entities WHERE id = ? LIMIT 1', 'i', [$entityId]);
        $profile = $rows[0] ?? null;
        $documents = pran_select($db, 'SELECT document_type, file_name, file_path, created_at FROM compliance_documents WHERE entity_id = ? ORDER BY created_at DESC LIMIT 20', 'i', [$entityId]);
        $assessments = pran_select($db, 'SELECT result, amount_cccs, methodology_notes, reporting_year, calculated_at, pdf_summary_path FROM compliance_assessments WHERE entity_id = ? ORDER BY calculated_at DESC LIMIT 5', 'i', [$entityId]);
        $serviceRequests = pran_select($db, 'SELECT services_requested, reporting_year, urgency, status, created_at FROM compliance_service_requests WHERE entity_id = ? ORDER BY created_at DESC LIMIT 10', 'i', [$entityId]);
        $tradeRequests = pran_select($db, 'SELECT request_reference, exchange, direction, volume_cccs, deadline, status, created_at FROM compliance_trade_requests WHERE entity_id = ? ORDER BY created_at DESC LIMIT 10', 'i', [$entityId]);
    }
    $db->close();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$latestAssessment = $assessments[0] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Compliance Dashboard | PRΛN</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --col-primary:#14532D;
            --col-accent:#16A34A;
            --text-main:#022C22;
            --text-muted:#64748B;
            --bg:#F8FAFC;
            --border:#E2E8F0;
            --font-display:"Space Grotesk", sans-serif;
            --font-body:"Manrope", sans-serif;
            --nav-height:80px;
        }
        * { box-sizing:border-box; }
        body { margin:0; padding-top:var(--nav-height); font-family:var(--font-body); background:var(--bg); color:var(--text-main); }
        .glass-nav { position:fixed; top:0; left:0; width:100%; height:var(--nav-height); background:rgba(255,255,255,0.68); backdrop-filter:blur(24px); border-bottom:1px solid rgba(22,163,74,0.15); display:flex; align-items:center; justify-content:space-between; padding:0 48px; z-index:10; }
        .nav-logo { font-family:var(--font-display); color:var(--col-primary); text-decoration:none; font-weight:700; font-size:1.75rem; }
        .nav-logo span { color:var(--col-accent); }
        .nav-links { display:flex; gap:20px; align-items:center; }
        .nav-links a { text-decoration:none; color:var(--text-muted); font-weight:800; }
        .container { width:min(1180px, calc(100% - 40px)); margin:0 auto; padding:44px 0 80px; }
        .header { display:flex; justify-content:space-between; align-items:flex-end; gap:20px; margin-bottom:28px; }
        h1, h2, h3 { font-family:var(--font-display); color:var(--col-primary); margin:0; }
        h1 { font-size:2.5rem; line-height:1; }
        .muted { color:var(--text-muted); }
        .grid { display:grid; grid-template-columns:1.1fr 0.9fr; gap:22px; }
        .panel { background:#fff; border:1px solid rgba(22,163,74,0.1); border-radius:16px; padding:24px; box-shadow:0 1px 2px rgba(0,0,0,0.04); margin-bottom:22px; }
        .panel h2 { margin-bottom:16px; font-size:1.35rem; }
        .status { display:inline-flex; padding:6px 11px; border-radius:999px; background:#F0FDF4; color:#15803D; border:1px solid #BBF7D0; font-weight:900; font-size:0.78rem; text-transform:uppercase; }
        .status.pending { background:#FEF3C7; color:#92400E; border-color:#FCD34D; }
        .status.info { background:#DBEAFE; color:#1D4ED8; border-color:#93C5FD; }
        .metric { font-family:var(--font-display); font-size:2.6rem; color:var(--col-primary); line-height:1; margin:8px 0; }
        label { display:block; font-weight:900; margin-bottom:8px; }
        input, select, textarea { width:100%; border:1px solid var(--border); border-radius:10px; padding:12px; font:inherit; color:var(--text-main); background:#fff; }
        input[type="checkbox"] { width:auto; margin-right:8px; }
        textarea { min-height:92px; resize:vertical; }
        .form-grid { display:grid; grid-template-columns:repeat(2, 1fr); gap:14px; }
        .full { grid-column:1 / -1; }
        .btn { border:0; border-radius:999px; background:var(--col-primary); color:#fff; padding:12px 20px; font-weight:900; cursor:pointer; text-decoration:none; display:inline-flex; justify-content:center; }
        .list { display:grid; gap:10px; }
        .item { border:1px solid var(--border); border-radius:12px; padding:14px; background:#F8FAFC; }
        .item strong { color:var(--col-primary); }
        .notice { background:#fff; border:1px solid rgba(22,163,74,0.14); border-radius:12px; padding:14px 16px; margin-bottom:18px; }
        .error { background:#FEF2F2; border-color:#FCA5A5; color:#991B1B; }
        @media (max-width:900px) {
            .glass-nav { padding:0 22px; }
            .header, .grid { display:block; }
            .form-grid { grid-template-columns:1fr; }
        }
    </style>
</head>
<body>
    <nav class="glass-nav">
        <a href="../../index.html" class="nav-logo"><span>PRΛN</span></a>
        <div class="nav-links">
            <a href="../../Compliance.html">Compliance</a>
            <a href="../logout.php">Logout</a>
        </div>
    </nav>

    <main class="container">
        <div class="header">
            <div>
                <h1>Compliance Dashboard</h1>
                <p class="muted"><?= h($profile['legal_name'] ?? $user['display_name'] ?? 'Compliance Entity') ?> · <?= h($user['ledger_id'] ?? '') ?></p>
            </div>
            <span class="status <?= (($profile['kyc_status'] ?? '') === 'PENDING') ? 'pending' : '' ?>"><?= h($profile['kyc_status'] ?? 'PENDING') ?></span>
        </div>

        <?php if ($error): ?><div class="notice error"><?= h($error) ?></div><?php endif; ?>
        <?php if (isset($_GET['uploaded'])): ?><div class="notice">Document uploaded for PRΛN review.</div><?php endif; ?>
        <?php if (isset($_GET['service'])): ?><div class="notice">Service request received. Our team will review it.</div><?php endif; ?>
        <?php if (isset($_GET['trade'])): ?><div class="notice">Trade facilitation request received. Our team will review it.</div><?php endif; ?>
        <?php if (isset($_GET['error'])): ?><div class="notice error"><?= h($_GET['error']) ?></div><?php endif; ?>

        <div class="grid">
            <div>
                <section class="panel">
                    <h2>Your Compliance Position</h2>
                    <?php if ($latestAssessment): ?>
                        <span class="status info"><?= h($latestAssessment['result']) ?></span>
                        <div class="metric"><?= number_format((int)$latestAssessment['amount_cccs']) ?> CCCs</div>
                        <p class="muted">Reporting year: <?= h($latestAssessment['reporting_year']) ?> · Updated <?= h($latestAssessment['calculated_at']) ?></p>
                        <?php if ($latestAssessment['methodology_notes']): ?><p><?= h($latestAssessment['methodology_notes']) ?></p><?php endif; ?>
                    <?php else: ?>
                        <span class="status pending">Pending Review</span>
                        <p class="muted" style="margin-top:12px;">PRΛN will calculate and update this after reviewing your uploaded documents.</p>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <h2>Upload Documents</h2>
                    <form action="../submit_compliance_document.php" method="POST" enctype="multipart/form-data" class="form-grid">
                        <div>
                            <label>Document Type</label>
                            <select name="document_type" required>
                                <option value="BRSR_REPORT">BRSR Report</option>
                                <option value="ESG_REPORT">ESG Report</option>
                                <option value="EMISSIONS_DATA">Emissions Data</option>
                                <option value="ENERGY_AUDIT_REPORT">Energy Audit Report</option>
                                <option value="PRIOR_CCTS_FILING">Prior CCTS Filing</option>
                                <option value="OTHER">Other</option>
                            </select>
                        </div>
                        <div>
                            <label>File</label>
                            <input type="file" name="document_file" required>
                        </div>
                        <div class="full"><button class="btn" type="submit">Upload Document</button></div>
                    </form>
                </section>

                <section class="panel">
                    <h2>Documents on File</h2>
                    <?php if (count($documents) === 0): ?>
                        <p class="muted">No compliance documents uploaded yet.</p>
                    <?php else: ?>
                        <div class="list">
                            <?php foreach ($documents as $doc): ?>
                                <div class="item">
                                    <strong><?= h($doc['document_type']) ?></strong><br>
                                    <span class="muted"><?= h($doc['file_name']) ?> · <?= h($doc['created_at']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <div>
                <section class="panel">
                    <h2>Services Request</h2>
                    <form action="../submit_service_request.php" method="POST" class="form-grid">
                        <label><input type="checkbox" name="services_requested[]" value="ESG_REPORTING"> ESG Reporting</label>
                        <label><input type="checkbox" name="services_requested[]" value="BRSR_REPORTING"> BRSR Reporting</label>
                        <label><input type="checkbox" name="services_requested[]" value="CBAM_ALIGNMENT"> CBAM Alignment</label>
                        <label><input type="checkbox" name="services_requested[]" value="OTHER"> Other</label>
                        <div>
                            <label>Reporting Year</label>
                            <input name="reporting_year" placeholder="2024-25">
                        </div>
                        <div>
                            <label>Urgency</label>
                            <select name="urgency">
                                <option value="NORMAL">Normal</option>
                                <option value="HIGH">High</option>
                                <option value="LOW">Low</option>
                            </select>
                        </div>
                        <div class="full">
                            <label>Notes</label>
                            <textarea name="notes" placeholder="Describe what support you need."></textarea>
                        </div>
                        <div class="full"><button class="btn" type="submit">Submit Service Request</button></div>
                    </form>
                </section>

                <section class="panel">
                    <h2>Request Exchange Access</h2>
                    <form action="../submit_trade_request.php" method="POST" class="form-grid">
                        <div>
                            <label>Exchange</label>
                            <select name="exchange" required>
                                <option value="IEX">IEX</option>
                                <option value="PXIL">PXIL</option>
                                <option value="HPX">HPX</option>
                            </select>
                        </div>
                        <div>
                            <label>Direction</label>
                            <select name="direction" required>
                                <option value="BUY_TO_COVER_DEFICIT">Buy CCCs to cover deficit</option>
                                <option value="SELL_SURPLUS">Sell surplus CCCs</option>
                            </select>
                        </div>
                        <div>
                            <label>Volume (CCCs)</label>
                            <input type="number" name="volume_cccs" min="1" required>
                        </div>
                        <div>
                            <label>Deadline</label>
                            <input type="date" name="deadline">
                        </div>
                        <div class="full">
                            <p class="muted">PRΛN will facilitate access and coordination. This request does not execute a trade.</p>
                            <button class="btn" type="submit">Submit Facilitation Request</button>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <h2>Recent Requests</h2>
                    <div class="list">
                        <?php foreach ($serviceRequests as $req): ?>
                            <div class="item"><strong>Services: <?= h($req['services_requested']) ?></strong><br><span class="muted"><?= h($req['status']) ?> · <?= h($req['created_at']) ?></span></div>
                        <?php endforeach; ?>
                        <?php foreach ($tradeRequests as $req): ?>
                            <div class="item"><strong><?= h($req['request_reference']) ?></strong><br><span class="muted"><?= h($req['direction']) ?> · <?= h($req['status']) ?></span></div>
                        <?php endforeach; ?>
                        <?php if (count($serviceRequests) + count($tradeRequests) === 0): ?>
                            <p class="muted">No requests submitted yet.</p>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>
    </main>
</body>
</html>

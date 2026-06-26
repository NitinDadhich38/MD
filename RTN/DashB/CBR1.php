<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = pran_require_login('../Login.html');
if (($user['entity_type'] ?? '') !== 'CORPORATE_BUYER') {
    http_response_code(403);
    exit('Forbidden');
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money(?string $value): string
{
    if ($value === null || $value === '') {
        return 'Not set';
    }

    return '$' . number_format((float)$value, 2);
}

$profile = [];
$buyRequests = [];
$projects = [];
$error = null;

try {
    $db = pran_db();
    $userId = (int)$user['id'];
    $entityRefId = (int)($user['entity_ref_id'] ?? 0);

    $profileRows = pran_select(
        $db,
        'SELECT * FROM corporate_buyers WHERE id = ? OR user_id = ? ORDER BY id DESC LIMIT 1',
        'ii',
        [$entityRefId, $userId]
    );
    $profile = $profileRows[0] ?? [];

    $buyRequests = pran_select(
        $db,
        'SELECT br.*, p.name AS project_name, p.slug AS project_slug
         FROM buy_requests br
         LEFT JOIN projects p ON p.id = br.project_id
         WHERE br.buyer_user_id = ?
         ORDER BY br.created_at DESC
         LIMIT 50',
        'i',
        [$userId]
    );

    $projects = pran_select(
        $db,
        'SELECT id, slug, name, protocol_type, estimated_credits, status, created_at
         FROM projects
         WHERE seller_user_id = ?
         ORDER BY created_at DESC
         LIMIT 20',
        'i',
        [$userId]
    );

    $db->close();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$totalRequests = count($buyRequests);
$activeRequests = 0;
$completedRequests = 0;
$requestedVolume = 0;
foreach ($buyRequests as $request) {
    $status = (string)($request['status'] ?? '');
    if ($status === 'COMPLETED') {
        $completedRequests++;
    } elseif (!in_array($status, ['DECLINED', 'CANCELLED'], true)) {
        $activeRequests++;
    }
    $requestedVolume += (int)($request['requested_volume'] ?? 0);
}

$companyName = (string)($profile['company_name'] ?? $user['display_name'] ?? 'Corporate Buyer');
$kycStatus = (string)($profile['kyc_status'] ?? 'PENDING');
$ledgerId = (string)($user['ledger_id'] ?? 'Pending');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Corporate Buyer Dashboard | PRAN</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root { --primary:#0F392B; --accent:#16A34A; --muted:#64748B; --body:#334155; --bg:#F8FAFC; --border:#E2E8F0; --soft:#F0FDF4; --warn:#FEF3C7; --bad:#FEE2E2; --font-display:"Space Grotesk",sans-serif; --font-body:"Manrope",sans-serif; --nav:80px; }
        * { box-sizing:border-box; }
        body { margin:0; padding-top:var(--nav); min-height:100vh; background:var(--bg); color:var(--body); font-family:var(--font-body); }
        .nav { position:fixed; inset:0 0 auto 0; height:var(--nav); z-index:10; background:rgba(255,255,255,.92); border-bottom:1px solid rgba(0,0,0,.05); backdrop-filter:blur(20px); display:flex; align-items:center; justify-content:space-between; padding:0 48px; }
        .logo { color:var(--primary); font-family:var(--font-display); font-size:1.55rem; font-weight:800; text-decoration:none; }
        .nav-actions { display:flex; gap:14px; align-items:center; flex-wrap:wrap; }
        .nav-actions a { color:var(--body); text-decoration:none; font-weight:700; font-size:.92rem; }
        .shell { max-width:1280px; margin:0 auto; padding:42px 24px 72px; }
        .header { display:flex; justify-content:space-between; gap:24px; align-items:flex-end; margin-bottom:30px; }
        h1, h2, h3 { font-family:var(--font-display); color:var(--primary); margin:0; }
        h1 { font-size:2.25rem; letter-spacing:-.02em; }
        .muted { color:var(--muted); }
        .grid { display:grid; gap:22px; }
        .stats { grid-template-columns:repeat(4,minmax(0,1fr)); margin-bottom:28px; }
        .two { grid-template-columns:1.15fr .85fr; align-items:start; }
        .card { background:white; border:1px solid var(--border); border-radius:16px; padding:24px; box-shadow:0 6px 16px rgba(15,57,43,.04); }
        .stat .value { display:block; color:var(--primary); font-family:var(--font-display); font-size:2rem; font-weight:800; line-height:1; margin-bottom:8px; }
        .stat .label { color:var(--muted); font-size:.78rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
        .pill { display:inline-flex; align-items:center; border-radius:999px; padding:7px 12px; font-size:.78rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; background:#E0F2FE; color:#0369A1; }
        .pill.APPROVED, .pill.COMPLETED, .pill.BUYER_CONFIRMED { background:#DCFCE7; color:#15803D; }
        .pill.REJECTED, .pill.DECLINED, .pill.CANCELLED { background:var(--bad); color:#B91C1C; }
        .pill.PENDING, .pill.SUBMITTED, .pill.RECEIVED, .pill.TEAM_REVIEWING { background:var(--warn); color:#B45309; }
        .table { width:100%; border-collapse:collapse; }
        .table th, .table td { padding:14px 10px; border-bottom:1px solid #EEF2F7; text-align:left; vertical-align:top; font-size:.92rem; }
        .table th { color:var(--muted); text-transform:uppercase; font-size:.72rem; letter-spacing:.08em; }
        .profile-list { display:grid; gap:14px; }
        .profile-item span { display:block; color:var(--muted); font-size:.75rem; text-transform:uppercase; letter-spacing:.08em; font-weight:800; margin-bottom:4px; }
        .profile-item strong { color:var(--primary); }
        .btn { display:inline-flex; align-items:center; justify-content:center; min-height:42px; padding:0 18px; border-radius:999px; background:var(--primary); color:white !important; text-decoration:none; font-weight:800; }
        .btn.secondary { background:white; color:var(--primary) !important; border:1px solid var(--border); }
        .empty { padding:28px; text-align:center; color:var(--muted); background:#F8FAFC; border-radius:12px; border:1px dashed var(--border); }
        @media (max-width:900px) { .nav { padding:0 22px; } .header, .two { grid-template-columns:1fr; display:grid; } .stats { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media (max-width:560px) { .stats { grid-template-columns:1fr; } h1 { font-size:1.7rem; } }
    </style>
</head>
<body>
    <nav class="nav">
        <a class="logo" href="../../index.html">PRAN</a>
        <div class="nav-actions">
            <a href="../../Marketplace.php">Marketplace</a>
            <a href="../../Compliance.html">Compliance</a>
            <a href="../logout.php">Logout</a>
        </div>
    </nav>

    <main class="shell">
        <section class="header">
            <div>
                <h1><?= h($companyName) ?></h1>
                <p class="muted">Corporate buyer dashboard for marketplace requests and KYC review.</p>
            </div>
            <span class="pill <?= h($kycStatus) ?>"><?= h($kycStatus) ?></span>
        </section>

        <?php if ($error !== null): ?>
            <div class="card" style="border-color:#FCA5A5;color:#B91C1C;">Dashboard data could not load: <?= h($error) ?></div>
        <?php endif; ?>

        <section class="grid stats">
            <div class="card stat"><span class="value"><?= number_format($totalRequests) ?></span><span class="label">Buy Requests</span></div>
            <div class="card stat"><span class="value"><?= number_format($activeRequests) ?></span><span class="label">Active Requests</span></div>
            <div class="card stat"><span class="value"><?= number_format($completedRequests) ?></span><span class="label">Completed</span></div>
            <div class="card stat"><span class="value"><?= number_format($requestedVolume) ?></span><span class="label">Credits Requested</span></div>
        </section>

        <section class="grid two">
            <div class="card">
                <h2>Buy Request Queue</h2>
                <p class="muted">Requests are handled manually by the PRAN team after capture.</p>
                <?php if (count($buyRequests) === 0): ?>
                    <div class="empty">No buy requests yet. Browse the marketplace to request credits.</div>
                <?php else: ?>
                    <table class="table">
                        <thead><tr><th>Reference</th><th>Project</th><th>Volume</th><th>Status</th><th>Created</th></tr></thead>
                        <tbody>
                        <?php foreach ($buyRequests as $request): ?>
                            <tr>
                                <td><?= h($request['request_reference']) ?></td>
                                <td><?= h($request['project_name'] ?: 'Legacy PRAN project') ?></td>
                                <td><?= number_format((int)$request['requested_volume']) ?></td>
                                <td><span class="pill <?= h($request['status']) ?>"><?= h($request['status']) ?></span></td>
                                <td><?= h(substr((string)$request['created_at'], 0, 10)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <aside class="card">
                <h2>Profile</h2>
                <div class="profile-list">
                    <div class="profile-item"><span>Ledger ID</span><strong><?= h($ledgerId) ?></strong></div>
                    <div class="profile-item"><span>Contact Email</span><strong><?= h($profile['contact_email'] ?? $user['email'] ?? '') ?></strong></div>
                    <div class="profile-item"><span>Purchase Purpose</span><strong><?= h($profile['purchase_purpose'] ?? 'Not set') ?></strong></div>
                    <div class="profile-item"><span>Preferred Geography</span><strong><?= h($profile['preferred_geography'] ?? 'Not set') ?></strong></div>
                    <div class="profile-item"><span>Estimated Annual Budget</span><strong><?= money(isset($profile['est_annual_budget_usd']) ? (string)$profile['est_annual_budget_usd'] : null) ?></strong></div>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:22px;">
                    <a class="btn" href="../../Marketplace.php">Browse Marketplace</a>
                    <a class="btn secondary" href="SP.html">Submit Project</a>
                </div>
            </aside>
        </section>

        <section class="card" style="margin-top:22px;">
            <h2>Submitted Projects</h2>
            <p class="muted">Projects remain private until admin approval.</p>
            <?php if (count($projects) === 0): ?>
                <div class="empty">No submitted projects for this account.</div>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Project</th><th>Protocol</th><th>Credits</th><th>Status</th><th>Review</th></tr></thead>
                    <tbody>
                    <?php foreach ($projects as $project): ?>
                        <tr>
                            <td><?= h($project['name']) ?><br><span class="muted"><?= h($project['slug']) ?></span></td>
                            <td><?= h($project['protocol_type']) ?></td>
                            <td><?= number_format((int)$project['estimated_credits']) ?></td>
                            <td><span class="pill <?= h($project['status']) ?>"><?= h($project['status']) ?></span></td>
                            <td><a href="RP.php?id=<?= (int)$project['id'] ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>

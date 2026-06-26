<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = pran_require_login('../Login.html');
$entityType = (string)($user['entity_type'] ?? '');
$allowed = ['NGO', 'COMMUNITY', 'INSTITUTE', 'MUNICIPAL'];
if (!in_array($entityType, $allowed, true)) {
    http_response_code(403);
    exit('Forbidden');
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function profile_config(string $entityType): array
{
    switch ($entityType) {
        case 'COMMUNITY':
            return [
                'table' => 'communities',
                'name' => 'community_name',
                'email' => 'contact_email',
                'phone' => 'contact_number',
                'location' => "CONCAT_WS(', ', city_village, district, state)",
                'label' => 'Community',
            ];
        case 'INSTITUTE':
            return [
                'table' => 'institutes',
                'name' => 'official_name',
                'email' => 'contact_email',
                'phone' => 'contact_mobile',
                'location' => "CONCAT_WS(', ', city_town, district, state)",
                'label' => 'Institute',
            ];
        case 'MUNICIPAL':
            return [
                'table' => 'municipal_bodies',
                'name' => 'official_name',
                'email' => 'officer_email',
                'phone' => 'officer_mobile',
                'location' => "CONCAT_WS(', ', city_village, district, state)",
                'label' => 'Municipal/Panchayat',
            ];
        case 'NGO':
        default:
            return [
                'table' => 'ngos',
                'name' => 'ngo_name',
                'email' => 'COALESCE(person_email, org_email)',
                'phone' => 'COALESCE(person_phone, org_phone)',
                'location' => "CONCAT_WS(', ', city, state)",
                'label' => 'NGO',
            ];
    }
}

$profile = [];
$projects = [];
$error = null;
$config = profile_config($entityType);

try {
    $db = pran_db();
    $userId = (int)$user['id'];
    $entityRefId = (int)($user['entity_ref_id'] ?? 0);
    $table = $config['table'];

    $profileRows = pran_select(
        $db,
        "SELECT id, {$config['name']} AS display_name, {$config['email']} AS contact_email,
                {$config['phone']} AS contact_phone, {$config['location']} AS location,
                kyc_status
         FROM {$table}
         WHERE id = ?
         LIMIT 1",
        'i',
        [$entityRefId]
    );
    $profile = $profileRows[0] ?? [];

    $projects = pran_select(
        $db,
        'SELECT id, slug, name, protocol_type, estimated_tco2e_per_year, estimated_credits,
                status, rejection_reason, created_at
         FROM projects
         WHERE seller_user_id = ?
         ORDER BY created_at DESC
         LIMIT 50',
        'i',
        [$userId]
    );

    $db->close();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$submitted = count($projects);
$approved = 0;
$underReview = 0;
$estimatedCredits = 0;
foreach ($projects as $project) {
    if (($project['status'] ?? '') === 'APPROVED') {
        $approved++;
    }
    if (in_array((string)($project['status'] ?? ''), ['SUBMITTED', 'UNDER_REVIEW'], true)) {
        $underReview++;
    }
    $estimatedCredits += (int)($project['estimated_credits'] ?? 0);
}

$displayName = (string)($profile['display_name'] ?? $user['display_name'] ?? $config['label']);
$kycStatus = (string)($profile['kyc_status'] ?? 'PENDING');
$ledgerId = (string)($user['ledger_id'] ?? 'Pending');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Entity Dashboard | PRAN</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root { --primary:#14532D; --accent:#16A34A; --muted:#64748B; --body:#374151; --bg:#F8FAFC; --border:#E2E8F0; --good:#DCFCE7; --info:#E0F2FE; --warn:#FEF3C7; --bad:#FEE2E2; --font-display:"Space Grotesk",sans-serif; --font-body:"Manrope",sans-serif; --nav:80px; }
        * { box-sizing:border-box; }
        body { margin:0; padding-top:var(--nav); min-height:100vh; background:var(--bg); color:var(--body); font-family:var(--font-body); }
        .nav { position:fixed; inset:0 0 auto 0; height:var(--nav); z-index:10; background:rgba(255,255,255,.75); border-bottom:1px solid rgba(22,163,74,.14); backdrop-filter:blur(24px); display:flex; align-items:center; justify-content:space-between; padding:0 48px; }
        .logo { color:var(--primary); font-family:var(--font-display); font-size:1.6rem; font-weight:800; text-decoration:none; }
        .nav-actions { display:flex; align-items:center; gap:16px; flex-wrap:wrap; }
        .nav-actions a { color:var(--body); text-decoration:none; font-weight:800; font-size:.92rem; }
        .shell { max-width:1280px; margin:0 auto; padding:46px 24px 72px; }
        .header { display:flex; justify-content:space-between; gap:24px; align-items:flex-end; padding-bottom:24px; border-bottom:1px solid rgba(20,83,45,.08); margin-bottom:28px; }
        h1, h2, h3 { font-family:var(--font-display); color:var(--primary); margin:0; }
        h1 { font-size:2.25rem; letter-spacing:-.02em; }
        .muted { color:var(--muted); }
        .grid { display:grid; gap:22px; }
        .stats { grid-template-columns:repeat(4,minmax(0,1fr)); margin-bottom:28px; }
        .two { grid-template-columns:.8fr 1.2fr; align-items:start; }
        .card { background:white; border:1px solid var(--border); border-radius:18px; padding:24px; box-shadow:0 6px 18px rgba(20,83,45,.04); }
        .stat .value { display:block; font-family:var(--font-display); color:var(--primary); font-weight:800; font-size:2.1rem; line-height:1; margin-bottom:8px; }
        .stat .label { color:var(--muted); font-size:.78rem; font-weight:800; text-transform:uppercase; letter-spacing:.08em; }
        .pill { display:inline-flex; align-items:center; border-radius:999px; padding:7px 12px; font-size:.76rem; font-weight:900; text-transform:uppercase; letter-spacing:.04em; background:var(--info); color:#0369A1; }
        .pill.APPROVED, .pill.COMPLETED { background:var(--good); color:#15803D; }
        .pill.REJECTED, .pill.DELISTED { background:var(--bad); color:#B91C1C; }
        .pill.PENDING, .pill.SUBMITTED, .pill.UNDER_REVIEW { background:var(--warn); color:#B45309; }
        .profile-list { display:grid; gap:15px; }
        .profile-item span { display:block; color:var(--muted); font-size:.75rem; text-transform:uppercase; letter-spacing:.08em; font-weight:900; margin-bottom:4px; }
        .profile-item strong { color:var(--primary); }
        .actions { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-top:22px; }
        .action { min-height:116px; border-radius:16px; padding:20px; color:white; text-decoration:none; background:linear-gradient(135deg,#14532D,#16A34A); display:flex; flex-direction:column; justify-content:flex-end; }
        .action.tree { background:linear-gradient(135deg,#064E3B,#0F766E); }
        .action strong { font-family:var(--font-display); font-size:1.15rem; }
        .action span { color:#DCFCE7; margin-top:5px; font-size:.9rem; }
        .table { width:100%; border-collapse:collapse; }
        .table th, .table td { padding:14px 10px; border-bottom:1px solid #EEF2F7; text-align:left; vertical-align:top; font-size:.92rem; }
        .table th { color:var(--muted); text-transform:uppercase; font-size:.72rem; letter-spacing:.08em; }
        .empty { padding:28px; text-align:center; color:var(--muted); background:#F8FAFC; border:1px dashed var(--border); border-radius:12px; }
        @media (max-width:900px) { .nav { padding:0 22px; } .header, .two { grid-template-columns:1fr; display:grid; } .stats { grid-template-columns:repeat(2,minmax(0,1fr)); } .actions { grid-template-columns:1fr; } }
        @media (max-width:560px) { .stats { grid-template-columns:1fr; } h1 { font-size:1.7rem; } }
    </style>
</head>
<body>
    <nav class="nav">
        <a class="logo" href="../../index.html">PRAN</a>
        <div class="nav-actions">
            <a href="SP.html">Solar Protocol</a>
            <a href="TP.html">Tree Protocol</a>
            <a href="../../Compliance.html">Compliance</a>
            <a href="../logout.php">Logout</a>
        </div>
    </nav>

    <main class="shell">
        <section class="header">
            <div>
                <h1><?= h($displayName) ?></h1>
                <p class="muted"><?= h($config['label']) ?> dashboard for voluntary project submission and review.</p>
            </div>
            <span class="pill <?= h($kycStatus) ?>"><?= h($kycStatus) ?></span>
        </section>

        <?php if ($error !== null): ?>
            <div class="card" style="border-color:#FCA5A5;color:#B91C1C;">Dashboard data could not load: <?= h($error) ?></div>
        <?php endif; ?>

        <section class="grid stats">
            <div class="card stat"><span class="value"><?= number_format($submitted) ?></span><span class="label">Projects Submitted</span></div>
            <div class="card stat"><span class="value"><?= number_format($underReview) ?></span><span class="label">Under Review</span></div>
            <div class="card stat"><span class="value"><?= number_format($approved) ?></span><span class="label">Approved</span></div>
            <div class="card stat"><span class="value"><?= number_format($estimatedCredits) ?></span><span class="label">Estimated Credits</span></div>
        </section>

        <section class="grid two">
            <aside class="card">
                <h2>Org Overview</h2>
                <div class="profile-list">
                    <div class="profile-item"><span>Ledger Identity</span><strong><?= h($ledgerId) ?></strong></div>
                    <div class="profile-item"><span>Entity Type</span><strong><?= h($config['label']) ?></strong></div>
                    <div class="profile-item"><span>Contact Email</span><strong><?= h($profile['contact_email'] ?? $user['email'] ?? '') ?></strong></div>
                    <div class="profile-item"><span>Contact Phone</span><strong><?= h($profile['contact_phone'] ?? 'Not set') ?></strong></div>
                    <div class="profile-item"><span>Location</span><strong><?= h($profile['location'] ?? 'Not set') ?></strong></div>
                </div>
                <div class="actions">
                    <a class="action" href="SP.html"><strong>Solar Protocol</strong><span>Submit renewable project data</span></a>
                    <a class="action tree" href="TP.html"><strong>Tree Protocol</strong><span>Submit afforestation project data</span></a>
                </div>
            </aside>

            <div class="card">
                <h2>Project Review Queue</h2>
                <p class="muted">Submitted projects are not public until a PRAN admin approves them.</p>
                <?php if (count($projects) === 0): ?>
                    <div class="empty">No projects submitted yet. Start with a solar or tree protocol upload.</div>
                <?php else: ?>
                    <table class="table">
                        <thead><tr><th>Project</th><th>Protocol</th><th>Credits</th><th>Status</th><th>Detail</th></tr></thead>
                        <tbody>
                        <?php foreach ($projects as $project): ?>
                            <tr>
                                <td>
                                    <?= h($project['name']) ?><br>
                                    <span class="muted"><?= h($project['slug']) ?></span>
                                </td>
                                <td><?= h($project['protocol_type']) ?></td>
                                <td><?= number_format((int)$project['estimated_credits']) ?></td>
                                <td><span class="pill <?= h($project['status']) ?>"><?= h($project['status']) ?></span></td>
                                <td><a href="RP.php?id=<?= (int)$project['id'] ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>
</html>

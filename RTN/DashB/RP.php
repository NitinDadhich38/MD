<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = pran_require_login('../Login.html');

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function status_text(string $status): string
{
    return str_replace('_', ' ', $status);
}

$project = null;
$protocol = [];
$error = null;

try {
    $db = pran_db();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';

    if ($id > 0) {
        $rows = pran_select($db, 'SELECT * FROM projects WHERE id = ? LIMIT 1', 'i', [$id]);
    } elseif ($slug !== '') {
        $rows = pran_select($db, 'SELECT * FROM projects WHERE slug = ? LIMIT 1', 's', [$slug]);
    } else {
        throw new RuntimeException('Missing project id.');
    }

    $project = $rows[0] ?? null;
    if ($project === null) {
        throw new RuntimeException('Project not found.');
    }

    $isAdmin = (($user['entity_type'] ?? '') === 'ADMIN');
    $isOwner = ((int)$project['seller_user_id'] === (int)$user['id']);
    if (!$isAdmin && !$isOwner) {
        http_response_code(403);
        exit('Forbidden');
    }

    $decoded = json_decode((string)($project['protocol_data'] ?? '{}'), true);
    $protocol = is_array($decoded) ? $decoded : [];

    $db->close();
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$identity = is_array($protocol['identity'] ?? null) ? $protocol['identity'] : [];
$location = is_array($protocol['location'] ?? null) ? $protocol['location'] : [];
$technical = is_array($protocol['technical'] ?? null) ? $protocol['technical'] : [];
$summary = is_array($protocol['summary'] ?? null) ? $protocol['summary'] : [];
$status = (string)($project['status'] ?? 'UNKNOWN');
$back = (($user['entity_type'] ?? '') === 'ADMIN') ? 'Admin.php' : 'dashngo.php';
$cover = (string)($project['cover_image_path'] ?? '');
$coverUrl = $cover !== '' ? '../../' . ltrim($cover, '/') : '';
$protocolJson = json_encode($protocol, JSON_PRETTY_PRINT);
if (!is_string($protocolJson)) {
    $protocolJson = '{}';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Project Detail | PRAN</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root { --primary:#0F172A; --accent:#16A34A; --muted:#64748B; --body:#334155; --bg:#F8FAFC; --border:#E2E8F0; --good:#DCFCE7; --info:#E0F2FE; --warn:#FEF3C7; --bad:#FEE2E2; --font-display:"Space Grotesk",sans-serif; --font-body:"Manrope",sans-serif; --font-mono:"JetBrains Mono",monospace; --nav:80px; }
        * { box-sizing:border-box; }
        body { margin:0; padding-top:var(--nav); min-height:100vh; background:var(--bg); color:var(--body); font-family:var(--font-body); }
        .nav { position:fixed; inset:0 0 auto 0; height:var(--nav); z-index:10; background:rgba(255,255,255,.95); border-bottom:1px solid var(--border); backdrop-filter:blur(20px); display:flex; align-items:center; justify-content:space-between; padding:0 42px; }
        .logo { color:var(--primary); font-family:var(--font-display); font-weight:800; font-size:1.5rem; text-decoration:none; }
        .back { color:var(--body); text-decoration:none; font-weight:800; border:1px solid var(--border); background:white; padding:9px 15px; border-radius:999px; }
        .hero { height:360px; background:linear-gradient(135deg,#0F172A,#14532D); background-size:cover; background-position:center; position:relative; }
        .hero::after { content:""; position:absolute; inset:0; background:linear-gradient(to top,rgba(15,23,42,.78),rgba(15,23,42,.18)); }
        .shell { max-width:1180px; margin:-64px auto 80px; padding:0 24px; position:relative; z-index:2; }
        .header { background:white; border:1px solid #F1F5F9; border-radius:20px; padding:30px; box-shadow:0 18px 40px rgba(15,23,42,.12); display:flex; justify-content:space-between; gap:24px; align-items:flex-end; margin-bottom:28px; }
        h1, h2, h3 { font-family:var(--font-display); color:var(--primary); margin:0; }
        h1 { font-size:2.25rem; letter-spacing:-.02em; line-height:1.08; }
        .muted { color:var(--muted); }
        .mono { font-family:var(--font-mono); }
        .pill { display:inline-flex; align-items:center; border-radius:999px; padding:8px 13px; font-size:.78rem; font-weight:900; text-transform:uppercase; letter-spacing:.04em; background:var(--info); color:#0369A1; }
        .pill.APPROVED { background:var(--good); color:#15803D; }
        .pill.REJECTED, .pill.DELISTED { background:var(--bad); color:#B91C1C; }
        .pill.SUBMITTED, .pill.UNDER_REVIEW, .pill.DRAFT { background:var(--warn); color:#B45309; }
        .grid { display:grid; grid-template-columns:2fr 1fr; gap:26px; align-items:start; }
        .card { background:white; border:1px solid var(--border); border-radius:18px; padding:26px; box-shadow:0 8px 20px rgba(15,23,42,.04); margin-bottom:24px; }
        .data { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; }
        .item span { display:block; color:var(--muted); font-size:.75rem; text-transform:uppercase; letter-spacing:.08em; font-weight:900; margin-bottom:5px; }
        .item strong { color:var(--primary); }
        .metric { margin-bottom:18px; }
        .metric strong { display:block; color:var(--primary); font-family:var(--font-display); font-size:2rem; line-height:1; }
        .timeline { position:relative; display:grid; gap:18px; margin-top:4px; }
        .tl { display:grid; grid-template-columns:20px 1fr; gap:12px; align-items:start; }
        .dot { width:12px; height:12px; margin-top:4px; border-radius:50%; background:#CBD5E1; }
        .tl.active .dot { background:var(--accent); box-shadow:0 0 0 5px rgba(22,163,74,.12); }
        pre { white-space:pre-wrap; word-break:break-word; margin:0; color:#0F172A; background:#F8FAFC; border:1px solid #EEF2F7; border-radius:12px; padding:18px; font-size:.86rem; line-height:1.55; }
        .error { max-width:760px; margin:80px auto; background:white; border:1px solid #FCA5A5; color:#B91C1C; border-radius:16px; padding:28px; }
        @media (max-width:900px) { .nav { padding:0 22px; } .header, .grid { grid-template-columns:1fr; display:grid; } h1 { font-size:1.75rem; } .hero { height:260px; } .data { grid-template-columns:1fr; } }
    </style>
</head>
<body>
    <nav class="nav">
        <a class="logo" href="../../index.html">PRAN</a>
        <a class="back" href="<?= h($back) ?>">Back to Dashboard</a>
    </nav>

    <?php if ($error !== null || $project === null): ?>
        <div class="error">
            <h1>Project unavailable</h1>
            <p><?= h($error ?: 'The requested project could not be loaded.') ?></p>
        </div>
    <?php else: ?>
        <section class="hero" style="<?= $coverUrl !== '' ? 'background-image:url(' . h($coverUrl) . ')' : '' ?>"></section>
        <main class="shell">
            <section class="header">
                <div>
                    <p class="muted mono"><?= h($project['slug']) ?> / <?= h($project['protocol_type']) ?></p>
                    <h1><?= h($project['name']) ?></h1>
                    <p class="muted"><?= h($project['location_district']) ?><?= ($project['location_district'] && $project['location_state']) ? ', ' : '' ?><?= h($project['location_state']) ?></p>
                </div>
                <span class="pill <?= h($status) ?>"><?= h(status_text($status)) ?></span>
            </section>

            <section class="grid">
                <div>
                    <div class="card">
                        <h2>Project Overview</h2>
                        <p><?= h($project['full_description'] ?: $project['short_description'] ?: 'No description was submitted.') ?></p>
                        <div class="data" style="margin-top:22px;">
                            <div class="item"><span>Developer</span><strong><?= h($identity['developerOrg'] ?? $identity['developer'] ?? 'Not submitted') ?></strong></div>
                            <div class="item"><span>Project Start</span><strong><?= h($identity['projectStartDate'] ?? $identity['startDate'] ?? 'Not submitted') ?></strong></div>
                            <div class="item"><span>State</span><strong><?= h($project['location_state'] ?? 'Not submitted') ?></strong></div>
                            <div class="item"><span>District</span><strong><?= h($project['location_district'] ?? 'Not submitted') ?></strong></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>Protocol Data</h2>
                        <div class="data" style="margin:18px 0;">
                            <div class="item"><span>Capacity / Area</span><strong><?= h((string)($technical['capacityKW'] ?? $location['areaHectares'] ?? 'Not submitted')) ?></strong></div>
                            <div class="item"><span>Methodology</span><strong><?= h($technical['methodology'] ?? $summary['methodology'] ?? 'Manual review') ?></strong></div>
                        </div>
                        <pre><?= h($protocolJson) ?></pre>
                    </div>
                </div>

                <aside>
                    <div class="card">
                        <h2>Impact</h2>
                        <div class="metric"><strong><?= number_format((float)($project['estimated_tco2e_per_year'] ?? 0), 2) ?></strong><span class="muted">Estimated tCO2e / year</span></div>
                        <div class="metric"><strong><?= number_format((int)($project['estimated_credits'] ?? 0)) ?></strong><span class="muted">Estimated credits</span></div>
                        <div class="metric"><strong><?= h($project['volume_available'] !== null ? (string)$project['volume_available'] : 'Pending') ?></strong><span class="muted">Marketplace volume</span></div>
                    </div>

                    <div class="card">
                        <h2>Review Timeline</h2>
                        <div class="timeline">
                            <div class="tl active"><div class="dot"></div><div><strong>Submitted</strong><br><span class="muted"><?= h(substr((string)$project['created_at'], 0, 10)) ?></span></div></div>
                            <div class="tl <?= in_array($status, ['UNDER_REVIEW','APPROVED','REJECTED'], true) ? 'active' : '' ?>"><div class="dot"></div><div><strong>Admin Review</strong><br><span class="muted">Manual validation by PRAN team</span></div></div>
                            <div class="tl <?= $status === 'APPROVED' ? 'active' : '' ?>"><div class="dot"></div><div><strong>Marketplace Eligible</strong><br><span class="muted">Only after admin approval</span></div></div>
                        </div>
                        <?php if (!empty($project['rejection_reason'])): ?>
                            <p style="color:#B91C1C;"><strong>Review note:</strong> <?= h($project['rejection_reason']) ?></p>
                        <?php endif; ?>
                    </div>
                </aside>
            </section>
        </main>
    <?php endif; ?>
</body>
</html>

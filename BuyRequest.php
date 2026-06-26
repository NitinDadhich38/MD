<?php
declare(strict_types=1);

require_once __DIR__ . '/RTN/includes/bootstrap.php';

$user = pran_current_user();
$projectSlug = strtoupper(trim((string)($_GET['project'] ?? '')));
$project = null;

$staticProjects = [
    'PRAN-1525' => ['name' => 'Wind Power Project At Jaibhim By SIIL', 'estimated_credits' => 35193, 'price' => 0.98],
    'PRAN-981' => ['name' => 'Pacajai REDD+ Project', 'estimated_credits' => 135000, 'price' => 6.58],
    'PRAN-929' => ['name' => 'Energy Efficiency And Solid Waste Diversion Activities Within The Quebec Sustainable Community', 'estimated_credits' => 0, 'price' => 1.26],
    'PRAN-1650' => ['name' => 'Reduced Emissions From Deforestation And Degradation In Keo Seima Wildlife Sanctuary', 'estimated_credits' => 0, 'price' => 1.19],
    'PRAN-1190' => ['name' => 'Wind Power Project In Gujarat', 'estimated_credits' => 0, 'price' => 1.33],
    'PRAN-985' => ['name' => 'Cordillera Azul National Park REDD Project', 'estimated_credits' => 0, 'price' => 4.90],
];

try {
    $db = pran_db();
    if ($projectSlug !== '') {
        $rows = pran_select(
            $db,
            "SELECT id, slug, name, estimated_credits, price_per_credit_inr
             FROM projects
             WHERE slug = ? AND status = 'APPROVED'
             LIMIT 1",
            's',
            [$projectSlug]
        );

        if (count($rows) > 0) {
            $project = [
                'id' => (int)$rows[0]['id'],
                'slug' => (string)$rows[0]['slug'],
                'name' => (string)$rows[0]['name'],
                'estimated_credits' => (int)$rows[0]['estimated_credits'],
                'price' => $rows[0]['price_per_credit_inr'],
            ];
        } elseif (isset($staticProjects[$projectSlug])) {
            $project = [
                'id' => 0,
                'slug' => $projectSlug,
                'name' => $staticProjects[$projectSlug]['name'],
                'estimated_credits' => $staticProjects[$projectSlug]['estimated_credits'],
                'price' => $staticProjects[$projectSlug]['price'],
            ];
        }
    }
    $db->close();
} catch (Throwable $e) {
    error_log('Buy request project lookup failed: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Buy Carbon Credits | PRΛN</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@300;400;500;600;700&family=Space+Grotesk:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --col-primary: #14532D;
            --col-accent: #16A34A;
            --text-main: #022C22;
            --text-muted: #64748B;
            --bg-color: #F8FAFC;
        }
        * { box-sizing: border-box; }
        body { font-family: 'Manrope', sans-serif; background: var(--bg-color); color: var(--text-main); margin: 0; padding: 40px 20px; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        .form-container { background: white; padding: 40px; border-radius: 16px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); max-width: 540px; width: 100%; border: 1px solid rgba(22, 163, 74, 0.1); }
        .logo { font-family: 'Space Grotesk', sans-serif; font-size: 2rem; font-weight: 700; color: var(--col-primary); text-align: center; margin-bottom: 30px; text-decoration: none; display: block; }
        .logo span { color: var(--col-accent); }
        h1 { font-size: 1.5rem; text-align: center; margin-bottom: 24px; color: var(--col-primary); }
        .project-card, .notice { background: #F1F5F9; padding: 16px; border-radius: 8px; margin-bottom: 24px; text-align: center; }
        .project-card h3 { margin: 0 0 8px 0; font-size: 1.1rem; }
        .project-card p, .notice p { margin: 0; font-size: 0.9rem; color: var(--text-muted); }
        .notice.error { background: #FEE2E2; }
        .notice.error p { color: #991B1B; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; font-size: 0.95rem; }
        input[type="number"], input[type="text"], textarea { width: 100%; padding: 12px; border: 1px solid #E2E8F0; border-radius: 8px; font-size: 1rem; font-family: inherit; }
        input:focus, textarea:focus { border-color: var(--col-accent); outline: none; box-shadow: 0 0 0 3px rgba(22,163,74,0.1); }
        button, .button-link { width: 100%; background: var(--col-accent); color: white; border: none; padding: 14px; font-size: 1.05rem; font-weight: 600; border-radius: 8px; cursor: pointer; transition: 0.3s; display: block; text-align: center; text-decoration: none; }
        button:hover, .button-link:hover { background: #15803D; }
        .success-box { text-align: center; padding: 20px; }
        .success-icon { width: 72px; height: 72px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #DCFCE7; color: var(--col-accent); font-size: 2.5rem; margin-bottom: 16px; }
        .secondary-link { display:inline-block; margin-top: 24px; padding: 10px 20px; background:#F1F5F9; color:var(--col-primary); text-decoration:none; border-radius:6px; font-weight:600; }
    </style>
</head>
<body>

<div class="form-container">
    <a href="index.html" class="logo">PRΛN<span>.</span></a>

    <?php if (isset($_GET['success'])): ?>
        <div class="success-box">
            <div class="success-icon">✓</div>
            <h2>Request Received</h2>
            <p style="color: var(--text-muted); margin-top: 10px;">Our team will reach out to you shortly with next steps.</p>
            <a href="Marketplace.php" class="secondary-link">Return to Marketplace</a>
        </div>
    <?php else: ?>
        <h1>Request to Buy Credits</h1>

        <?php if (!$user): ?>
            <div class="notice">
                <p>Please log in before submitting a buy request so our team can connect the request to your PRΛN ID.</p>
            </div>
            <a class="button-link" href="RTN/Login.html?login_required=1">Login to Continue</a>
        <?php elseif (!$project): ?>
            <div class="notice error">
                <p><strong>Notice:</strong> Project not found or not available for requests.</p>
            </div>
            <a class="secondary-link" href="Marketplace.php">Return to Marketplace</a>
        <?php else: ?>
            <div class="project-card">
                <h3><?= htmlspecialchars($project['name']) ?></h3>
                <p>Project: <?= htmlspecialchars($project['slug']) ?></p>
                <?php if ((int)$project['estimated_credits'] > 0): ?>
                    <p>Volume Available: <?= number_format((int)$project['estimated_credits']) ?> tCO2e</p>
                <?php endif; ?>
                <p>Price: <?= $project['price'] ? '₹' . htmlspecialchars((string)$project['price']) . ' / ton' : 'Market Rate' ?></p>
            </div>

            <form action="submit_buy_request.php" method="POST">
                <input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
                <input type="hidden" name="project_slug" value="<?= htmlspecialchars($project['slug']) ?>">
                <input type="hidden" name="project_name" value="<?= htmlspecialchars($project['name']) ?>">

                <div class="form-group">
                    <label>Requested Volume (tCO2e) *</label>
                    <input type="number" name="requested_volume" min="1" required placeholder="e.g. 500">
                </div>

                <div class="form-group">
                    <label>Purchase Purpose *</label>
                    <input type="text" name="purchase_purpose" required placeholder="e.g. Corporate net-zero commitment">
                </div>

                <div class="form-group">
                    <label>Reporting Year</label>
                    <input type="text" name="reporting_year" placeholder="e.g. 2024-25">
                </div>

                <div class="form-group">
                    <label>Additional Notes</label>
                    <textarea name="additional_notes" rows="3" placeholder="Any specific requirements..."></textarea>
                </div>

                <button type="submit">Submit Request</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

</body>
</html>

<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

pran_start_session();

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    pran_redirect('Login.html?login_required=1');
}

pran_redirect(pran_dashboard_for($_SESSION['user']));

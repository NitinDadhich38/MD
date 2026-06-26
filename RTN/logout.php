<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

pran_start_session();
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
}

session_destroy();
pran_redirect('Login.html?logged_out=1');

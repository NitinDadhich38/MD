<?php
return [
    'db_host' => getenv('PRAN_DB_HOST') ?: 'localhost',
    'db_name' => getenv('PRAN_DB_NAME') ?: 'pranapps_pran_db',
    'db_user' => getenv('PRAN_DB_USER') ?: 'pranapps_pran_db',
    'db_pass' => getenv('PRAN_DB_PASS') ?: 'set-in-server-env-or-config-php',
    'ops_email' => getenv('PRAN_OPS_EMAIL') ?: 'ops@pranapp.in',
    'base_url' => getenv('PRAN_BASE_URL') ?: '',
    'session_name' => 'PRANSESSID',
];

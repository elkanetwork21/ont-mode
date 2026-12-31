<?php
declare(strict_types=1);

$config = require dirname(__DIR__) . '/config.php';
date_default_timezone_set($config['timezone'] ?? 'Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_name($config['auth']['session_name'] ?? 'ontmode_session');
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/telnet.php';
require_once __DIR__ . '/profiles.php';
require_once __DIR__ . '/converter.php';
require_once __DIR__ . '/probe.php';
require_once __DIR__ . '/layout.php';

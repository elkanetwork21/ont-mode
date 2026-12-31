<?php
/**
 * config.php — nilai default ONT Mode Changer.
 * Buat config.local.php untuk menimpa nilai di sini (mis. path DB / timeout).
 */
$dataDir = getenv('ONT_MODE_DATA_DIR');
if ($dataDir === false || $dataDir === '') {
    $dataDir = __DIR__ . '/data';
}

$config = [
    'app_name' => 'ONT Mode Changer',
    'company'  => 'Network Operations',
    'timezone' => 'Asia/Jakarta',
    'db'       => ['path' => rtrim($dataDir, '/\\') . '/ont-mode.sqlite'],
    'auth'     => ['session_name' => 'ontmode_session'],
    'telnet'   => [
        'timeout'      => 8.0,   // detik, batas tunggu prompt awal / login
        'prompt_wait'  => 1.2,   // detik, jeda kumpulkan output di terminal uji
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}
return $config;

<?php
/**
 * Mock ONT untuk uji coba tanpa perangkat fisik.
 *
 * Jalankan:  php tools/mock_ont.php [port] [mode] [vendor]
 *   contoh: php tools/mock_ont.php 2323 gpon FiberHome
 * Lalu di aplikasi tambahkan perangkat:
 *   host 127.0.0.1, port 2323, username root, password bebas
 * Perintah yang dikenal:
 *   show pon mode
 *   set pon mode gpon|epon|xpon
 *   reboot
 *
 * Mode terakhir disimpan di file sementara supaya tetap sama setelah reboot.
 */
$port = (int)($argv[1] ?? 2323);
$vendor = (string)($argv[3] ?? '');
$models = ['ZTE' => 'ZXHN F660', 'Huawei' => 'HG8245H', 'FiberHome' => 'AN5506-04-FA'];
$banner = ($vendor !== '' && isset($models[$vendor]))
    ? "Welcome to {$vendor} {$models[$vendor]}\r\nLogin: "
    : "Welcome to mock ONT\r\nLogin: ";
$state = sys_get_temp_dir() . '/mock_ont_' . $port . '.mode';
if (isset($argv[2])) {
    file_put_contents($state, strtolower((string)$argv[2]));
}
if (!is_file($state)) file_put_contents($state, 'gpon');

$srv = @stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $errstr);
if (!$srv) {
    fwrite(STDERR, "Gagal membuka port {$port}: {$errstr}\n");
    exit(1);
}
echo "Mock ONT aktif di 127.0.0.1:{$port} (Ctrl+C untuk berhenti)\n";

while ($conn = @stream_socket_accept($srv, -1)) {
    stream_set_timeout($conn, 30);
    fwrite($conn, $banner);
    $user = trim((string)fgets($conn, 1024));
    fwrite($conn, "Password: ");
    fgets($conn, 1024);
    if ($user !== 'root') {
        fwrite($conn, "Login incorrect\r\n");
        fclose($conn);
        continue;
    }
    $cur = trim((string)@file_get_contents($state)) ?: 'gpon';
    fwrite($conn, "ONT> ");
    while (($in = fgets($conn, 1024)) !== false) {
        $cmd = trim($in);
        if ($cmd === '') {
            fwrite($conn, "ONT> ");
            continue;
        }
        if ($cmd === 'show pon mode' || $cmd === 'display pon mode') {
            fwrite($conn, "PON mode: {$cur}\r\nONT> ");
        } elseif (preg_match('/^(?:set|change) pon mode (gpon|epon|xpon)$/i', $cmd, $m)) {
            $cur = strtolower($m[1]);
            file_put_contents($state, $cur);
            fwrite($conn, "OK: PON mode set to {$cur}. Reboot required.\r\nONT> ");
        } elseif ($cmd === 'reboot') {
            fwrite($conn, "Rebooting...\r\n");
            break;
        } elseif ($cmd === 'exit' || $cmd === 'quit') {
            break;
        } elseif ($cmd === 'display version' || $cmd === 'show version') {
            fwrite($conn, ($vendor !== '' ? $vendor : 'Mock') . " software V1.0.0\r\nONT> ");
        } elseif ($cmd === 'su') {
            fwrite($conn, "SU_WAP> ");
        } else {
            fwrite($conn, "Error: unknown command\r\nONT> ");
        }
    }
    fclose($conn);
}

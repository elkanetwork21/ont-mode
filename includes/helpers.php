<?php
declare(strict_types=1);

function cfg(string $key, $default = null)
{
    global $config;
    $val = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($val) || !array_key_exists($part, $val)) return $default;
        $val = $val[$part];
    }
    return $val;
}

function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Ubah pola regex tanpa delimiter (mis. "(?i)password\s*:") menjadi regex siap pakai.
 * Pola kosong / tidak valid -> null.
 * Karena delimiter yang dipakai "~", karakter "~" di pola di-escape dulu.
 */
function rx(?string $pattern): ?string
{
    $pattern = trim((string)$pattern);
    if ($pattern === '') return null;
    $wrapped = '~' . str_replace('~', '\\~', $pattern) . '~';
    if (@preg_match($wrapped, '') === false) return null;
    return $wrapped;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return (string)$_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        die('Token form tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function mode_label(string $mode): string
{
    $m = strtolower(trim($mode));
    return ['gpon' => 'GPON', 'epon' => 'EPON', 'xpon' => 'XPON'][$m] ?? ($m !== '' ? strtoupper($m) : '-');
}

function now_str(): string
{
    return date('Y-m-d H:i:s');
}

function job_status_badge(string $status): string
{
    $map = [
        'sukses'    => ['ok', 'Berhasil'],
        'uji'       => ['info', 'Uji koneksi'],
        'perlu cek' => ['warn', 'Perlu cek'],
        'gagal'     => ['bad', 'Gagal'],
        'berjalan'  => ['info', 'Berjalan'],
    ];
    $b = $map[$status] ?? ['muted', $status !== '' ? $status : '-'];
    return '<span class="badge badge-' . $b[0] . '">' . e($b[1]) . '</span>';
}

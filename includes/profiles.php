<?php
declare(strict_types=1);

/** Struktur profil + nilai default. */
function ont_profile_defaults(array $cfg): array
{
    $base = [
        'user_prompt'    => '(?i)(user ?name|login)\\s*:',
        'pass_prompt'    => '(?i)password\\s*:',
        'prompt'         => '(?m)([#>]\\s*|\\$\\s*$)',
        'fail'           => '(?i)(login incorrect|authentication fail|access denied|invalid (user|password)|login failed)',
        'login_timeout'  => 8,
        'read'           => ['enabled' => false, 'send' => '', 'expect' => '', 'timeout' => 6, 'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b'],
        'steps'          => [],
        'reboot'         => ['enabled' => false, 'send' => '', 'expect' => '', 'timeout' => 5],
        'verify'         => ['enabled' => false, 'send' => '', 'expect' => '', 'timeout' => 8, 'mode_regex' => '(?i)\\b(gpon|epon|xpon)\\b'],
        'reconnect_wait' => 90,
    ];
    $out = array_merge($base, $cfg);
    foreach (['read', 'reboot', 'verify'] as $sub) {
        $out[$sub] = array_merge($base[$sub], is_array($cfg[$sub] ?? null) ? $cfg[$sub] : []);
    }
    if (!is_array($out['steps'])) $out['steps'] = [];
    return $out;
}

/** Decode config_json -> profil lengkap. Null jika JSON tidak valid. */
function ont_parse_profile(string $json): ?array
{
    $cfg = json_decode($json, true);
    if (!is_array($cfg)) return null;
    return ont_profile_defaults($cfg);
}

/** Validasi JSON profil. Return daftar pesan error (kosong = valid). */
function ont_validate_profile_json(string $json): array
{
    $errors = [];
    $cfg = json_decode($json, true);
    if (!is_array($cfg)) {
        return ['JSON tidak valid: ' . json_last_error_msg()];
    }

    $p = ont_profile_defaults($cfg);
    $regexFields = [
        'user_prompt' => $p['user_prompt'],
        'pass_prompt' => $p['pass_prompt'],
        'prompt'      => $p['prompt'],
        'fail'        => $p['fail'],
        'read.expect' => $p['read']['expect'],
        'read.mode_regex' => $p['read']['mode_regex'],
        'verify.expect' => $p['verify']['expect'],
        'verify.mode_regex' => $p['verify']['mode_regex'],
    ];
    foreach ($regexFields as $name => $val) {
        $val = trim((string)$val);
        if ($val !== '' && rx($val) === null) {
            $errors[] = "Pola regex '{$name}' tidak valid: {$val}";
        }
    }
    foreach ($p['steps'] as $i => $step) {
        if (!is_array($step)) {
            $errors[] = 'Langkah #' . ($i + 1) . ' harus berupa objek JSON.';
            continue;
        }
        $label = trim((string)($step['label'] ?? ''));
        $send  = trim((string)($step['send'] ?? ''));
        if ($send === '' && !empty($step['enabled'])) {
            $errors[] = 'Langkah #' . ($i + 1) . ($label !== '' ? " ({$label})" : '') . ': perintah "send" kosong padahal aktif.';
        }
        $exp = trim((string)($step['expect'] ?? ''));
        if ($exp !== '' && rx($exp) === null) {
            $errors[] = 'Langkah #' . ($i + 1) . ': pola "expect" tidak valid.';
        }
    }
    return $errors;
}

function ont_profile_all(): array
{
    return db_all('SELECT * FROM profiles ORDER BY vendor, name');
}

function ont_profile_get(int $id): ?array
{
    return db_one('SELECT * FROM profiles WHERE id = ?', [$id]);
}

function ont_profile_save(?int $id, array $data): array
{
    $errors = ont_validate_profile_json((string)$data['config_json']);
    if ($errors) return ['ok' => false, 'errors' => $errors];

    $now = now_str();
    if ($id) {
        db_update('profiles', [
            'name'        => $data['name'],
            'vendor'      => $data['vendor'],
            'model'       => $data['model'],
            'description' => $data['description'],
            'config_json' => $data['config_json'],
            'updated_at'  => $now,
        ], 'id = ?', [$id]);
        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    $newId = db_insert('profiles', [
        'name'        => $data['name'],
        'vendor'      => $data['vendor'],
        'model'       => $data['model'],
        'description' => $data['description'],
        'config_json' => $data['config_json'],
        'created_at'  => $now,
        'updated_at'  => $now,
    ]);
    return ['ok' => true, 'id' => $newId, 'errors' => []];
}

/** Profil kosong untuk tombol "Tambah profil". */
function ont_profile_blank(): array
{
    return ont_profile_defaults([
        'steps' => [
            ['label' => 'Cek mode sekarang', 'send' => '', 'expect' => '', 'timeout' => 6, 'critical' => true, 'enabled' => true],
            ['label' => 'Ubah ke {target}', 'send' => '', 'expect' => '', 'timeout' => 8, 'critical' => true, 'enabled' => true],
        ],
        'read'   => ['enabled' => true, 'send' => '', 'expect' => '', 'timeout' => 6, 'mode_regex' => '(?i)(gpon|epon|xpon)'],
        'reboot' => ['enabled' => true, 'send' => 'reboot', 'expect' => '', 'timeout' => 5],
        'verify' => ['enabled' => true, 'send' => '', 'expect' => '', 'timeout' => 8, 'mode_regex' => '(?i)(gpon|epon|xpon)'],
    ]);
}

<?php
declare(strict_types=1);

/**
 * Daftar kredensial default Telnet yang umum dipakai ONT per vendor.
 * Ini KANDIDAT, bukan jaminan: firmware/ISP bisa mengganti password default.
 * Ubah daftar di sini bila punya data lain.
 */
function vendor_defaults(): array
{
    return [
        'ZTE' => [
            'banner' => '(?i)\bZTE\b|ZXHN',
            'model'  => '(?i)(ZXHN\s*[A-Z0-9-]+|F\d{3}[A-Z0-9-]*)',
            'credentials' => [
                ['root', 'Zte521'],
                ['root', 'root'],
                ['root', 'admin'],
                ['admin', 'admin'],
                ['admin', 'Zte521'],
            ],
            'read_commands' => ['show pon mode', 'show pon', 'pon mode show'],
        ],
        'Huawei' => [
            'banner' => '(?i)\bHuawei\b|EchoLife|\bWAP>',
            'model'  => '(?i)(EchoLife\s*[A-Z0-9-]+|HG\d{4}[A-Z0-9-]*|HN\d{3,4}[A-Z0-9-]*)',
            'credentials' => [
                ['root', 'admin'],
                ['admin', 'admin'],
                ['root', 'root'],
                ['admin', 'Root@123'],
                ['root', 'Huawei@123'],
            ],
            'read_commands' => ['display pon mode', 'show pon mode', 'display pon', 'show pon'],
        ],
        'FiberHome' => [
            'banner' => '(?i)\bFiberHome\b|\bAN55\d\d\b|HG6245',
            'model'  => '(?i)(AN55\d\d[A-Z0-9-]*|HG6245[A-Z0-9-]*|HG6\d{3}[A-Z0-9-]*)',
            'credentials' => [
                ['root', 'admin'],
                ['admin', 'admin'],
                ['root', 'root'],
                ['admin', '1234'],
                ['root', '1234'],
            ],
            'read_commands' => ['show pon mode', 'show pon', 'show ponmode'],
        ],
    ];
}

/** Kredensial cadangan yang dicoba setelah kandidat per vendor. */
function vendor_generic_credentials(): array
{
    return [
        ['root', 'admin'], ['admin', 'admin'], ['root', 'root'],
        ['root', 'Zte521'], ['admin', '1234'], ['root', '1234'],
    ];
}

/**
 * Deteksi otomatis: coba kredensial default, lalu baca vendor, model, dan mode PON
 * langsung dari perangkat. Tidak perlu isi username/password manual.
 *
 * @return array{ok:bool,error:string,stage?:string,username?:string,password?:string,vendor?:string,model?:string,current_mode?:string,profile_id?:?int,transcript:array}
 */
function ont_probe(string $host, int $port, string $preferVendor = ''): array
{
    @set_time_limit(0);
    ignore_user_abort(true);

    $host = trim($host);
    if ($host === '') {
        return ['ok' => false, 'error' => 'Host / IP kosong.', 'transcript' => []];
    }

    $defaults = vendor_defaults();
    $order = [];
    if ($preferVendor !== '' && isset($defaults[$preferVendor])) $order[] = $preferVendor;
    foreach (array_keys($defaults) as $v) {
        if (!in_array($v, $order, true)) $order[] = $v;
    }

    // Susun kandidat: vendor pilihan dulu, lalu vendor lain, terakhir kredensial generik.
    $candidates = [];
    foreach ($order as $v) {
        foreach ($defaults[$v]['credentials'] as [$u, $p]) {
            $candidates[] = [$u, $p, $v];
        }
    }
    foreach (vendor_generic_credentials() as [$u, $p]) {
        $candidates[] = [$u, $p, ''];
    }
    $seen = [];
    $list = [];
    foreach ($candidates as $c) {
        $key = $c[0] . "\0" . $c[1];
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $list[] = $c;
    }

    $userPrompt = '(?i)(user ?name|user ?id|login)\\s*:';
    $passPrompt = '(?i)password\\s*:';
    $prompt     = '(?m)(WAP>|SU_WAP>|[#>]|\\$)\\s*$';
    $fail       = '(?i)(login incorrect|authentication fail|access denied|invalid (user|password)|login failed|incorrect password|wrong password)';

    $t = new TelnetClient();
    $banner = '';
    $opened = false;
    $login = null;
    $loginVendor = '';

    foreach ($list as $cand) {
        [$u, $p, $candVendor] = $cand;

        if (!$opened) {
            $c = $t->connect($host, $port, (float)cfg('telnet.timeout', 8.0));
            if (!$c['ok']) {
                return ['ok' => false, 'error' => $c['error'], 'stage' => 'connect', 'transcript' => $t->transcript];
            }
            $opened = true;
        }

        $r = $t->expect($userPrompt, 4.0);
        $banner .= $r['text'];

        if (!$r['ok']) {
            // Perangkat langsung menampilkan prompt (tanpa login).
            if (preg_match(rx($prompt), $r['text'])) {
                $login = ['', ''];
                $loginVendor = $candVendor;
                break;
            }
            $t->close();
            $opened = false;
            continue;
        }

        $t->send($u);
        $rp = $t->expect($passPrompt, 3.0);
        $banner .= $rp['text'];
        if (!$rp['ok']) {
            $t->close();
            $opened = false;
            continue;
        }

        $t->send($p, true);
        $ra = $t->expect('(?:' . $prompt . ')|(?:' . $fail . ')', 4.0);
        $txt = $ra['text'];
        $banner .= $txt;

        $promptRx = rx($prompt);
        $failRx   = rx($fail);
        $gotPrompt = $ra['ok'] && $promptRx !== null && preg_match($promptRx, $ra['match']);
        if ($gotPrompt && !($failRx !== null && preg_match($failRx, $txt))) {
            $login = [$u, $p];
            $loginVendor = $candVendor;
            break;
        }

        $t->close();
        $opened = false;
    }

    if ($login === null) {
        $t->close();
        return [
            'ok'    => false,
            'error' => 'Tidak ada kredensial default yang cocok. Perangkat mungkin memakai password lain; isi username/password manual.',
            'stage' => 'login',
            'transcript' => $t->transcript,
        ];
    }

    // ── Kumpulkan info identitas (vendor/model) ─────────────
    $allText = $banner;
    $modelHint = '(?i)(HG\d{3,4}|HN\d{3,4}|AN55\d\d|ZXHN|HG6245|HG6\d{3})';
    $errHint   = '(?i)(unknown|unrecognized|error|invalid|not support|not found|command not)';
    foreach (['display version', 'show version', 'get deviceinfo', 'show deviceinfo'] as $cmd) {
        $t->send($cmd);
        $r = $t->expect($prompt, 2.0);
        $allText .= "\n" . $r['text'];
        if (preg_match(rx($modelHint), $r['text'])) break;
        if (preg_match(rx($errHint), $r['text'])) break;
    }

    // Vendor: cocokkan banner/output; kalau tidak ketemu, pakai asal kredensial.
    $vendor = '';
    foreach ($order as $v) {
        $rx = rx($defaults[$v]['banner']);
        if ($rx !== null && preg_match($rx, $allText)) {
            $vendor = $v;
            break;
        }
    }
    if ($vendor === '') $vendor = $loginVendor;

    // Model: coba regex vendor yang terdeteksi dulu, lalu vendor lain.
    $model = '';
    $vOrder = $vendor !== '' ? array_merge([$vendor], $order) : $order;
    foreach (array_unique($vOrder) as $v) {
        $rx = rx($defaults[$v]['model']);
        if ($rx !== null && preg_match($rx, $allText, $m)) {
            $model = trim((string)($m[1] ?? $m[0]));
            if ($vendor === '') $vendor = $v;
            break;
        }
    }

    // ── Baca mode PON saat ini ──────────────────────────────
    $mode = ont_extract_mode($allText);
    if ($mode === '') {
        $readCmds = $vendor !== '' ? $defaults[$vendor]['read_commands'] : [];
        $readCmds = array_values(array_unique(array_merge($readCmds, ['show pon mode', 'display pon mode', 'show pon', 'display pon'])));
        foreach ($readCmds as $cmd) {
            $t->send($cmd);
            $r = $t->expect($prompt, 2.2);
            $mode = ont_extract_mode($r['text']);
            if ($mode !== '') break;
        }
    }

    // ── Profil otomatis sesuai vendor ───────────────────────
    $profileId = null;
    if ($vendor !== '') {
        $row = db_one('SELECT id FROM profiles WHERE vendor = ? ORDER BY id LIMIT 1', [$vendor]);
        if ($row) $profileId = (int)$row['id'];
    }

    $t->close();

    return [
        'ok'           => true,
        'error'        => '',
        'username'     => $login[0],
        'password'     => $login[1],
        'vendor'       => $vendor,
        'model'        => $model,
        'current_mode' => $mode,
        'profile_id'   => $profileId,
        'transcript'   => $t->transcript,
    ];
}

/** Jalankan deteksi otomatis untuk perangkat tersimpan, catat sebagai job. */
function ont_probe_job(int $deviceId, ?int $userId = null): array
{
    @set_time_limit(0);
    ignore_user_abort(true);

    $device = db_one('SELECT * FROM devices WHERE id = ?', [$deviceId]);
    if (!$device) {
        return ['ok' => false, 'job_id' => null, 'error' => 'Perangkat tidak ditemukan.'];
    }

    $prefer = in_array($device['vendor'], ['ZTE', 'Huawei', 'FiberHome'], true) ? $device['vendor'] : '';
    $jobId = db_insert('jobs', [
        'device_id'    => $deviceId,
        'device_label' => $device['name'] . ($device['customer'] !== '' ? ' — ' . $device['customer'] : ''),
        'host'         => $device['host'] . ':' . $device['port'],
        'profile_id'   => $device['profile_id'] ? (int)$device['profile_id'] : null,
        'profile_name' => 'Deteksi otomatis',
        'action'       => 'detect',
        'target_mode'  => (string)$device['target_mode'],
        'status'       => 'berjalan',
        'user_id'      => $userId,
        'started_at'   => now_str(),
    ]);

    $res = ont_probe((string)$device['host'], (int)$device['port'], $prefer);
    $transcript = ont_transcript_text($res['transcript'] ?? []);

    if ($res['ok']) {
        $upd = [
            'vendor'       => $res['vendor'] !== '' ? $res['vendor'] : $device['vendor'],
            'model'        => $res['model'],
            'username'     => $res['username'] !== '' ? $res['username'] : $device['username'],
            'password'     => $res['username'] !== '' ? $res['password'] : $device['password'],
            'current_mode' => $res['current_mode'],
            'last_status'  => 'uji',
            'last_job_at'  => now_str(),
        ];
        if (!empty($res['profile_id'])) $upd['profile_id'] = $res['profile_id'];
        db_update('devices', $upd, 'id = ?', [$deviceId]);
    } else {
        db_update('devices', ['last_status' => 'gagal', 'last_job_at' => now_str()], 'id = ?', [$deviceId]);
    }

    $summary = $res['ok']
        ? 'Login ' . ($res['username'] !== '' ? $res['username'] : '(tanpa login)') . ' · ' . ($res['vendor'] ?: 'vendor ?') . ' ' . ($res['model'] ?: '') . ' · mode ' . strtoupper($res['current_mode'] ?: '?')
        : ($res['error'] ?? 'Deteksi gagal');

    db_update('jobs', [
        'status'      => $res['ok'] ? 'uji' : 'gagal',
        'mode_before' => $res['ok'] ? (string)($res['current_mode'] ?? '') : '',
        'error'       => $res['ok'] ? '' : (string)($res['error'] ?? 'Deteksi gagal'),
        'transcript'  => $transcript,
        'finished_at' => now_str(),
    ], 'id = ?', [$jobId]);

    return [
        'ok'      => (bool)$res['ok'],
        'job_id'  => $jobId,
        'error'   => $res['ok'] ? '' : (string)($res['error'] ?? ''),
        'summary' => $summary,
        'result'  => $res,
    ];
}

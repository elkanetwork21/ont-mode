<?php
declare(strict_types=1);

function ont_vars(string $text, array $vars): string
{
    return strtr($text, $vars);
}

/** Ambil mode PON (gpon/epon/xpon) dari teks output perangkat. */
function ont_transcript_text(array $transcript): string
{
    $out = '';
    foreach ($transcript as $l) {
        $prefix = ['tx' => '>> ', 'rx' => '   ', 'sys' => '-- '][$l['t']] ?? '   ';
        $out .= $prefix . rtrim((string)$l['s']) . "\n";
    }
    return $out;
}

function ont_extract_mode(string $text, string $regex = ''): string
{
    foreach ([$regex, '(?i)(gpon|epon|xpon)'] as $r) {
        $rx = rx($r);
        if ($rx === null) continue;
        if (preg_match($rx, $text, $m)) {
            $cand = strtolower(trim($m[1] ?? $m[0]));
            if (in_array($cand, ['gpon', 'epon', 'xpon'], true)) return $cand;
        }
    }
    return '';
}

/**
 * Login ke perangkat. Return true jika sudah masuk prompt.
 */
function telnet_login(TelnetClient $t, array $device, array $profile, string &$error): bool
{
    $userPrompt = (string)($profile['user_prompt'] ?? '');
    $passPrompt = (string)($profile['pass_prompt'] ?? '');
    $prompt     = rx((string)($profile['prompt'] ?? ''));
    $failRx     = rx((string)($profile['fail'] ?? ''));
    $timeout    = (float)($profile['login_timeout'] ?? 8);

    $r = $t->expect($userPrompt, $timeout);

    // Perangkat mungkin langsung di prompt (sudah login / tanpa login).
    if (!$r['ok']) {
        if ($prompt !== null && preg_match($prompt, $r['text'])) {
            return true;
        }
        $error = 'Prompt login tidak muncul. Pastikan IP, port Telnet, dan layanan Telnet ONT aktif.';
        return false;
    }

    $t->send((string)$device['username']);
    $rp = $t->expect($passPrompt, $timeout);
    if (!$rp['ok']) {
        $error = 'Prompt password tidak muncul setelah username dikirim.';
        return false;
    }

    $t->send((string)$device['password'], true);
    $ra = $t->expect((string)($profile['prompt'] ?? ''), $timeout);
    $text = $ra['text'];
    if (!$ra['ok'] || $failRx !== null && preg_match($failRx, $text)) {
        $error = 'Login Telnet gagal. Periksa username/password di perangkat.';
        return false;
    }
    return true;
}

/**
 * Jalankan job (uji atau ubah mode) pada satu perangkat, simpan ke tabel jobs.
 *
 * @return array{ok:bool, job_id:?int, status:string, error:string}
 */
function ont_run_job(int $deviceId, string $action, ?int $userId = null): array
{
    @set_time_limit(0);
    ignore_user_abort(true);

    $device = db_one('SELECT * FROM devices WHERE id = ?', [$deviceId]);
    if (!$device) return ['ok' => false, 'job_id' => null, 'status' => 'gagal', 'error' => 'Perangkat tidak ditemukan.'];

    $profileRow = !empty($device['profile_id']) ? ont_profile_get((int)$device['profile_id']) : null;
    if (!$profileRow) {
        return ['ok' => false, 'job_id' => null, 'status' => 'gagal', 'error' => 'Profil perintah belum dipilih untuk perangkat ini.'];
    }
    $profile = ont_parse_profile((string)$profileRow['config_json']);
    if ($profile === null) {
        return ['ok' => false, 'job_id' => null, 'status' => 'gagal', 'error' => 'Isi profil perintah bukan JSON yang valid.'];
    }

    $action = $action === 'test' ? 'test' : 'change';
    $jobId = db_insert('jobs', [
        'device_id'    => $deviceId,
        'device_label' => $device['name'] . ($device['customer'] !== '' ? ' — ' . $device['customer'] : ''),
        'host'         => $device['host'] . ':' . $device['port'],
        'profile_id'   => (int)$profileRow['id'],
        'profile_name' => $profileRow['name'],
        'action'       => $action,
        'target_mode'  => $action === 'change' ? (string)$device['target_mode'] : '',
        'status'       => 'berjalan',
        'user_id'      => $userId,
        'started_at'   => now_str(),
    ]);

    $result = ont_execute($device, $profile, $action);

    $transcript = ont_transcript_text($result['transcript']);

    db_update('jobs', [
        'status'      => $result['status'],
        'mode_before' => $result['mode_before'],
        'mode_after'  => $result['mode_after'],
        'verify_ok'   => $result['verify_ok'] === null ? null : ($result['verify_ok'] ? 1 : 0),
        'error'       => $result['error'],
        'transcript'  => $transcript,
        'finished_at' => now_str(),
    ], 'id = ?', [$jobId]);

    $devUpdate = ['last_status' => $result['status'], 'last_job_at' => now_str()];
    if ($result['mode_after'] !== '') $devUpdate['current_mode'] = $result['mode_after'];
    elseif ($result['mode_before'] !== '') $devUpdate['current_mode'] = $result['mode_before'];
    db_update('devices', $devUpdate, 'id = ?', [$deviceId]);

    return [
        'ok'     => $result['status'] !== 'gagal',
        'job_id' => $jobId,
        'status' => $result['status'],
        'error'  => $result['error'],
    ];
}

/**
 * Inti eksekusi: konek -> login -> (baca mode) -> langkah perubahan -> reboot -> verifikasi.
 *
 * @return array{status:string,error:string,mode_before:string,mode_after:string,verify_ok:?bool,transcript:array}
 */
function ont_execute(array $device, array $profile, string $action): array
{
    $target = strtolower(trim((string)($device['target_mode'] ?? 'epon')));
    if (!in_array($target, ['gpon', 'epon', 'xpon'], true)) $target = 'epon';
    $vars = [
        '{user}'         => (string)$device['username'],
        '{pass}'         => (string)$device['password'],
        '{target}'       => $target,
        '{target_upper}' => strtoupper($target),
    ];

    $t = new TelnetClient();
    $finish = static function (string $status, string $error = '', string $before = '', string $after = '', ?bool $verify = null) use ($t): array {
        $t->close();
        return [
            'status'      => $status,
            'error'       => $error,
            'mode_before' => $before,
            'mode_after'  => $after,
            'verify_ok'   => $verify,
            'transcript'  => $t->transcript,
        ];
    };

    $timeout = (float)cfg('telnet.timeout', 8.0);
    $conn = $t->connect((string)$device['host'], (int)$device['port'], $timeout);
    if (!$conn['ok']) {
        return $finish('gagal', $conn['error']);
    }

    $loginErr = '';
    if (!telnet_login($t, $device, $profile, $loginErr)) {
        return $finish('gagal', $loginErr);
    }

    // ── Baca mode sebelum perubahan ─────────────────────────
    $before = '';
    $read = $profile['read'] ?? [];
    if (!empty($read['enabled']) && trim((string)($read['send'] ?? '')) !== '') {
        $t->transcript[] = ['t' => 'sys', 's' => 'Baca mode PON sekarang'];
        $t->send(ont_vars((string)$read['send'], $vars));
        $expect = trim((string)($read['expect'] ?? ''));
        $rr = $t->expect($expect !== '' ? $expect : (string)$profile['prompt'], (float)($read['timeout'] ?? 6));
        $before = ont_extract_mode($rr['text'], (string)($read['mode_regex'] ?? ''));
    }

    if ($action === 'test') {
        return $finish('uji', $before === '' ? 'Koneksi dan login berhasil. Mode PON belum terbaca (isi langkah "read" di profil).' : '', $before);
    }

    // ── Langkah perubahan mode ──────────────────────────────
    $failRx = rx((string)($profile['fail'] ?? ''));
    $ran = 0;
    foreach (($profile['steps'] ?? []) as $i => $step) {
        if (!is_array($step)) continue;
        if (isset($step['enabled']) && !$step['enabled']) continue;
        $send = trim((string)($step['send'] ?? ''));
        if ($send === '') continue;

        $label = trim((string)($step['label'] ?? '')) ?: ('Langkah ' . ($i + 1));
        $t->transcript[] = ['t' => 'sys', 's' => '▶ ' . $label];
        $t->send(ont_vars($send, $vars));
        $ran++;

        $expect = trim((string)($step['expect'] ?? ''));
        $ex = $t->expect($expect !== '' ? $expect : (string)$profile['prompt'], (float)($step['timeout'] ?? 8));

        if ($failRx !== null && preg_match($failRx, $ex['text'])) {
            return $finish('gagal', "Perangkat menolak perintah di langkah \"{$label}\".", $before);
        }
        if (!$ex['ok'] && !empty($step['critical'])) {
            return $finish('gagal', "Balasan tidak sesuai di langkah \"{$label}\" (timeout).", $before);
        }
    }
    if ($ran === 0) {
        return $finish('gagal', 'Tidak ada langkah aktif di profil. Isi perintah perubahan mode di menu Profil Perintah.', $before);
    }

    // ── Reboot + tunggu online kembali ──────────────────────
    $verify = $profile['verify'] ?? [];
    $hasVerify = !empty($verify['enabled']) && trim((string)($verify['send'] ?? '')) !== '';
    $after = '';
    $verifyOk = null;
    $warn = '';

    $reboot = $profile['reboot'] ?? [];
    if (!empty($reboot['enabled']) && trim((string)($reboot['send'] ?? '')) !== '') {
        $t->transcript[] = ['t' => 'sys', 's' => 'Reboot perangkat'];
        $t->send(ont_vars((string)$reboot['send'], $vars));
        $t->expect(trim((string)($reboot['expect'] ?? '')), (float)($reboot['timeout'] ?? 5));
        $t->close();

        $waitUntil = microtime(true) + (float)($profile['reconnect_wait'] ?? 90);
        $back = false;
        $t->transcript[] = ['t' => 'sys', 's' => 'Menunggu perangkat kembali online...'];
        while (microtime(true) < $waitUntil) {
            sleep(3);
            $c = $t->connect((string)$device['host'], (int)$device['port'], 4.0);
            if (!$c['ok']) continue;
            $loginErr = '';
            if (telnet_login($t, $device, $profile, $loginErr)) {
                $back = true;
                break;
            }
            $t->close();
        }
        if (!$back) {
            return $finish('perlu cek', 'Perangkat tidak kembali online / login gagal dalam batas waktu tunggu.', $before, '', null);
        }
        $t->transcript[] = ['t' => 'sys', 's' => 'Perangkat kembali online.'];
    }

    // ── Verifikasi mode setelah perubahan ───────────────────
    if ($hasVerify) {
        $t->transcript[] = ['t' => 'sys', 's' => 'Verifikasi mode PON'];
        $t->send(ont_vars((string)$verify['send'], $vars));
        $expect = trim((string)($verify['expect'] ?? ''));
        $vr = $t->expect($expect !== '' ? $expect : (string)$profile['prompt'], (float)($verify['timeout'] ?? 8));
        $after = ont_extract_mode($vr['text'], (string)($verify['mode_regex'] ?? ''));

        if ($after === '') {
            $status = 'perlu cek';
            $warn = 'Perintah perubahan selesai, tetapi mode PON setelah perubahan tidak terbaca dari output verifikasi.';
        } else {
            $verifyOk = $target === 'xpon'
                ? in_array($after, ['xpon', 'gpon', 'epon'], true)
                : ($after === $target);
            $status = $verifyOk ? 'sukses' : 'perlu cek';
            if (!$verifyOk) {
                $warn = 'Mode terbaca ' . strtoupper($after) . ', target ' . strtoupper($target) . '. Periksa kembali perangkat.';
            }
        }
        return $finish($status, $warn, $before, $after, $verifyOk);
    }

    return $finish('sukses', '', $before);
}

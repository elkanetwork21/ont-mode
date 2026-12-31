<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/boot.php';
require_login();

$devices  = db_all('SELECT * FROM devices ORDER BY name COLLATE NOCASE');
$profiles = ont_profile_all();
$output   = '';
$errors   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $deviceId = (int)($_POST['device_id'] ?? 0);
    $dev      = $deviceId ? db_one('SELECT * FROM devices WHERE id = ?', [$deviceId]) : null;

    $host    = $dev ? (string)$dev['host'] : trim((string)($_POST['host'] ?? ''));
    $port    = $dev ? (int)$dev['port'] : max(1, (int)($_POST['port'] ?? 23));
    $user    = $dev ? (string)$dev['username'] : trim((string)($_POST['username'] ?? 'root'));
    $pass    = $dev ? (string)$dev['password'] : (string)($_POST['password'] ?? '');
    $profId  = $dev ? (int)($dev['profile_id'] ?? 0) : (int)($_POST['profile_id'] ?? 0);
    $cmdsTxt = (string)($_POST['commands'] ?? '');
    $timeout = max(1.0, min(30.0, (float)($_POST['timeout'] ?? 4)));

    if ($host === '' || $user === '') {
        $errors[] = 'Host dan username wajib diisi.';
    }

    $pRow = $profId ? ont_profile_get($profId) : null;
    $profile = $pRow ? ont_parse_profile((string)$pRow['config_json']) : null;
    if ($profile === null) $profile = ont_profile_defaults([]);

    if (!$errors) {
        @set_time_limit(0);
        $t = new TelnetClient();
        $log = [];
        $c = $t->connect($host, $port, (float)cfg('telnet.timeout', 8.0));
        if (!$c['ok']) {
            $errors[] = $c['error'];
        } else {
            $loginErr = '';
            if (!telnet_login($t, ['username' => $user, 'password' => $pass], $profile, $loginErr)) {
                $errors[] = $loginErr;
            } else {
                foreach (preg_split('/\r\n|\r|\n/', $cmdsTxt) as $line) {
                    $line = trim($line);
                    if ($line === '') continue;
                    $t->send($line);
                    $t->expect((string)$profile['prompt'], $timeout);
                }
            }
            $t->close();
            $log = $t->transcript;
        }

        foreach ($log as $l) {
            $prefix = ['tx' => '>> ', 'rx' => '   ', 'sys' => '-- '][$l['t']] ?? '   ';
            $output .= $prefix . rtrim((string)$l['s']) . "\n";
        }
    }
}

page_head('Terminal Uji', 'terminal');
?>
<div class="page-head">
  <div>
    <h1>Terminal Uji</h1>
    <p class="sub">Kirim beberapa perintah Telnet sekaligus untuk mencari perintah yang benar, lalu salin ke Profil Perintah.</p>
  </div>
</div>

<?php foreach ($errors as $er): ?><div class="flash flash-bad"><?= e($er) ?></div><?php endforeach; ?>

<form method="post" class="card">
  <?= csrf_field() ?>
  <h2>Target koneksi</h2>
  <div class="form-grid">
    <label class="span-2">Pilih perangkat tersimpan
      <select name="device_id" id="term-device">
        <option value="0">— manual (isi Host / user / password di bawah) —</option>
        <?php foreach ($devices as $d): ?>
          <option value="<?= (int)$d['id'] ?>" data-host="<?= e($d['host']) ?>" data-port="<?= (int)$d['port'] ?>" data-user="<?= e($d['username']) ?>" data-profile="<?= (int)($d['profile_id'] ?? 0) ?>"><?= e($d['name']) ?> — <?= e($d['host']) ?>:<?= (int)$d['port'] ?> (<?= e($d['vendor']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Host / IP <input type="text" name="host" value="<?= e($devices[0]['host'] ?? '192.168.1.1') ?>"></label>
    <label>Port <input type="number" name="port" value="23" min="1" max="65535"></label>
    <label>Username <input type="text" name="username" value="root"></label>
    <label>Password <input type="password" name="password" value=""></label>
    <label>Profil login
      <select name="profile_id">
        <option value="0">— pola default —</option>
        <?php foreach ($profiles as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Jeda tunggu output (detik) <input type="number" name="timeout" value="4" min="1" max="30" step="1"></label>
  </div>
  <label class="block">Perintah (satu per baris)
    <textarea name="commands" rows="6" class="mono" spellcheck="false" placeholder="show pon mode&#10;set pon mode epon&#10;reboot"><?= e($_POST['commands'] ?? "show pon mode\n") ?></textarea>
  </label>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit">Kirim perintah</button>
  </div>
</form>

<?php if ($output !== ''): ?>
  <div class="card">
    <h2>Output</h2>
    <pre class="terminal"><?= e($output) ?></pre>
  </div>
<?php endif; ?>

<div class="card help">
  <h2>Catatan</h2>
  <ul>
    <li>Terminal ini membuka koneksi baru tiap kali tombol ditekan, login, lalu mengirim perintah baris demi baris.</li>
    <li>Gunakan hasil output di sini untuk menyusun <code>read</code>, <code>steps</code>, <code>reboot</code>, dan <code>verify</code> di profil.</li>
  </ul>
</div>
<?php page_foot(); ?>

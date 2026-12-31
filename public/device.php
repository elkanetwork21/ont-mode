<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/boot.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$device = $id ? db_one('SELECT * FROM devices WHERE id = ?', [$id]) : null;
if ($id && !$device) {
    flash('bad', 'Perangkat tidak ditemukan.');
    redirect('index.php');
}

$profiles = ont_profile_all();
$autoChecked = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['auto_probe']) : ($id === 0);
$probeNote = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $auto = !empty($_POST['auto_probe']);
    $data = [
        'name'        => trim((string)($_POST['name'] ?? '')),
        'customer'    => trim((string)($_POST['customer'] ?? '')),
        'vendor'      => trim((string)($_POST['vendor'] ?? 'ZTE')),
        'model'       => trim((string)($_POST['model'] ?? '')),
        'host'        => trim((string)($_POST['host'] ?? '')),
        'port'        => max(1, (int)($_POST['port'] ?? 23)),
        'username'    => trim((string)($_POST['username'] ?? '')),
        'password'    => (string)($_POST['password'] ?? ''),
        'profile_id'  => ((int)($_POST['profile_id'] ?? 0)) ?: null,
        'target_mode' => strtolower(trim((string)($_POST['target_mode'] ?? 'epon'))),
        'notes'       => trim((string)($_POST['notes'] ?? '')),
    ];
    if (!in_array($data['target_mode'], ['epon', 'xpon', 'gpon'], true)) $data['target_mode'] = 'epon';

    $errors = [];
    if ($data['name'] === '') $errors[] = 'Nama perangkat wajib diisi.';
    if ($data['host'] === '') $errors[] = 'Host / IP wajib diisi.';
    if ($data['host'] !== '' && !preg_match('/^[A-Za-z0-9_.:\-]+$/', $data['host'])) $errors[] = 'Host / IP berisi karakter yang tidak valid.';
    if ($data['username'] === '' && !$auto) $errors[] = 'Username Telnet wajib diisi (atau centang login otomatis).';

    $currentMode = null;

    // ── Deteksi otomatis: kredensial default + data dari router ──
    if (!$errors && $auto) {
        $prefer = in_array($data['vendor'], ['ZTE', 'Huawei', 'FiberHome'], true) ? $data['vendor'] : '';
        $probe = ont_probe($data['host'], $data['port'], $prefer);
        if ($probe['ok']) {
            if ($probe['vendor'] !== '') $data['vendor'] = $probe['vendor'];
            if ($probe['model'] !== '') $data['model'] = $probe['model'];
            $data['username'] = $probe['username'] !== '' ? $probe['username'] : 'auto';
            $data['password'] = $probe['password'];
            if (!empty($probe['profile_id'])) $data['profile_id'] = $probe['profile_id'];
            $currentMode = (string)$probe['current_mode'];
            $probeNote = 'Login sebagai ' . $data['username'] . ' · ' . $data['vendor']
                . ($data['model'] !== '' ? ' ' . $data['model'] : '')
                . ' · mode ' . mode_label($currentMode)
                . ($data['profile_id'] ? ' · profil otomatis dipilih' : '');
        } else {
            $errors[] = 'Deteksi otomatis gagal: ' . $probe['error'];
        }
    }

    if ($errors) {
        foreach ($errors as $er) flash('bad', $er);
        $device = array_merge($device ?? [], $data, ['id' => $id]);
    } else {
        if ($currentMode !== null) $data['current_mode'] = $currentMode;
        if ($id) {
            db_update('devices', $data, 'id = ?', [$id]);
            flash('ok', 'Perangkat diperbarui.' . ($probeNote !== '' ? ' ' . $probeNote . '.' : ''));
        } else {
            $data['created_at'] = now_str();
            if (!in_array('current_mode', array_keys($data), true)) $data['current_mode'] = '';
            $id = db_insert('devices', $data);
            flash('ok', 'Perangkat ditambahkan.' . ($probeNote !== '' ? ' ' . $probeNote . '.' : ''));
        }
        redirect('index.php');
    }
}

$v = $device ?? [
    'name' => '', 'customer' => '', 'vendor' => 'ZTE', 'model' => '', 'host' => '192.168.1.1',
    'port' => 23, 'username' => '', 'password' => '', 'profile_id' => '',
    'target_mode' => 'epon', 'notes' => '',
];

page_head($id ? 'Edit Perangkat' : 'Tambah Perangkat', 'devices');
?>
<div class="page-head">
  <div>
    <h1><?= $id ? 'Edit Perangkat' : 'Tambah Perangkat' ?></h1>
    <p class="sub">Isi host/port saja. Biarkan login otomatis menyelesaikan sisanya.</p>
  </div>
  <a class="btn" href="index.php">← Kembali</a>
</div>

<form method="post" class="card form-grid">
  <?= csrf_field() ?>
  <label>Nama perangkat <input type="text" name="name" value="<?= e($v['name']) ?>" required placeholder="ONT-001"></label>
  <label>Pelanggan / lokasi <input type="text" name="customer" value="<?= e($v['customer']) ?>" placeholder="Budi / Jl. Merdeka"></label>

  <label>Host / IP Telnet <input type="text" name="host" value="<?= e($v['host']) ?>" required placeholder="192.168.1.1"></label>
  <label>Port <input type="number" name="port" value="<?= (int)$v['port'] ?>" min="1" max="65535" required></label>

  <label class="check span-2">
    <input type="checkbox" name="auto_probe" value="1" <?= $autoChecked ? 'checked' : '' ?>>
    Login otomatis pakai kredensial default + ambil vendor, model, dan mode PON dari router
  </label>

  <label>Vendor
    <select name="vendor">
      <?php foreach (['ZTE', 'Huawei', 'FiberHome', 'Lainnya'] as $ven): ?>
        <option value="<?= e($ven) ?>" <?= $v['vendor'] === $ven ? 'selected' : '' ?>><?= e($ven) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Model <input type="text" name="model" value="<?= e($v['model']) ?>" placeholder="F660 / HG8245H / AN5506"></label>

  <label>Username Telnet <span class="muted">(kosongkan = otomatis)</span> <input type="text" name="username" value="<?= e($v['username']) ?>" placeholder="otomatis"></label>
  <label>Password Telnet <span class="muted">(kosongkan = otomatis)</span> <input type="password" name="password" value="<?= e($v['password']) ?>" placeholder="otomatis"></label>

  <label>Profil perintah
    <select name="profile_id">
      <option value="0">— otomatis sesuai vendor —</option>
      <?php foreach ($profiles as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (int)$v['profile_id'] === (int)$p['id'] ? 'selected' : '' ?>>
          <?= e($p['name']) ?> (<?= e($p['vendor']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Target mode
    <select name="target_mode">
      <?php foreach (['epon' => 'EPON', 'xpon' => 'XPON', 'gpon' => 'GPON'] as $k => $lbl): ?>
        <option value="<?= $k ?>" <?= $v['target_mode'] === $k ? 'selected' : '' ?>><?= $lbl ?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <label class="span-2">Catatan <textarea name="notes" rows="2"><?= e($v['notes']) ?></textarea></label>
  <div class="span-2 form-actions">
    <button class="btn btn-primary" type="submit">Simpan</button>
    <a class="btn" href="index.php">Batal</a>
  </div>
</form>

<div class="card help">
  <h2>Kredensial default yang dicoba otomatis</h2>
  <table class="table">
    <thead><tr><th>Vendor</th><th>Kandidat username / password</th></tr></thead>
    <tbody>
    <?php foreach (vendor_defaults() as $vend => $info): ?>
      <tr>
        <td class="fw"><?= e($vend) ?></td>
        <td class="mono"><?= e(implode('  ·  ', array_map(static fn($c) => $c[0] . ' / ' . $c[1], $info['credentials']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="hint">Daftar ini kandidat umum; vendor/ISP bisa mengganti password default. Ubah di <code>includes/probe.php</code> (fungsi <code>vendor_defaults()</code>).</p>
</div>
<?php page_foot(); ?>

<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/boot.php';
require_login();

$action = (string)($_POST['action'] ?? '');
$id     = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$new    = isset($_GET['new']);

// ── Simpan / duplikat / hapus (admin) ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_admin();

    if ($action === 'save') {
        $name = trim((string)($_POST['name'] ?? ''));
        $json = (string)($_POST['config_json'] ?? '');
        if ($name === '') {
            flash('bad', 'Nama profil wajib diisi.');
        } else {
            $res = ont_profile_save($id ?: null, [
                'name'        => $name,
                'vendor'      => trim((string)($_POST['vendor'] ?? '')),
                'model'       => trim((string)($_POST['model'] ?? '')),
                'description' => trim((string)($_POST['description'] ?? '')),
                'config_json' => $json,
            ]);
            if ($res['ok']) {
                flash('ok', 'Profil disimpan.');
                redirect('profiles.php?id=' . $res['id']);
            }
            foreach ($res['errors'] as $er) flash('bad', $er);
        }
        redirect('profiles.php' . ($id ? '?id=' . $id : '?new=1'));
    }

    if ($action === 'duplicate') {
        $src = ont_profile_get($id);
        if ($src) {
            $newId = db_insert('profiles', [
                'name'        => $src['name'] . ' (salinan)',
                'vendor'      => $src['vendor'],
                'model'       => $src['model'],
                'description' => $src['description'],
                'config_json' => $src['config_json'],
                'created_at'  => now_str(),
                'updated_at'  => now_str(),
            ]);
            flash('ok', 'Profil diduplikat. Silakan edit salinannya.');
            redirect('profiles.php?id=' . $newId);
        }
        redirect('profiles.php');
    }

    if ($action === 'delete') {
        $used = (int)db()->query('SELECT COUNT(*) FROM devices WHERE profile_id = ' . $id)->fetchColumn();
        if ($used > 0) {
            flash('bad', 'Profil masih dipakai oleh ' . $used . ' perangkat. Ganti profil perangkat itu dulu.');
        } else {
            db_exec('DELETE FROM profiles WHERE id = ?', [$id]);
            flash('ok', 'Profil dihapus.');
        }
        redirect('profiles.php');
    }
}

// ── Halaman edit (admin) ───────────────────────────────────
if ($id || $new) {
    require_admin();
    $profile = $id ? ont_profile_get($id) : null;
    if ($id && !$profile) {
        flash('bad', 'Profil tidak ditemukan.');
        redirect('profiles.php');
    }
    $v = $profile ?? [
        'id' => 0, 'name' => '', 'vendor' => 'ZTE', 'model' => '', 'description' => '',
        'config_json' => json_encode(ont_profile_blank(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
    ];
    page_head($id ? 'Edit Profil' : 'Tambah Profil', 'profiles');
    ?>
    <div class="page-head">
      <div>
        <h1><?= $id ? 'Edit Profil Perintah' : 'Tambah Profil Perintah' ?></h1>
        <p class="sub">Isi urutan perintah Telnet sesuai model dan firmware ONT Anda.</p>
      </div>
      <a class="btn" href="profiles.php">← Daftar profil</a>
    </div>

    <form method="post" class="card">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
      <div class="form-grid">
        <label>Nama profil <input type="text" name="name" value="<?= e($v['name']) ?>" required></label>
        <label>Vendor
          <select name="vendor">
            <?php foreach (['ZTE', 'Huawei', 'FiberHome', 'Lainnya'] as $ven): ?>
              <option value="<?= e($ven) ?>" <?= $v['vendor'] === $ven ? 'selected' : '' ?>><?= e($ven) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Model / firmware <input type="text" name="model" value="<?= e($v['model']) ?>" placeholder="F660 V5 / HG8245H"></label>
        <label>Keterangan <input type="text" name="description" value="<?= e($v['description']) ?>"></label>
      </div>
      <label class="block">Konfigurasi perintah (JSON)
        <textarea name="config_json" rows="26" class="mono" spellcheck="false"><?= e($v['config_json']) ?></textarea>
      </label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Simpan profil</button>
        <a class="btn" href="profiles.php">Batal</a>
      </div>
    </form>

    <div class="card help">
      <h2>Arti field JSON</h2>
      <ul>
        <li><code>user_prompt</code>, <code>pass_prompt</code> — pola regex yang ditunggu sebelum mengirim username / password. Tulis regex <b>tanpa delimiter</b>, contoh <code>(?i)login\s*:</code>.</li>
        <li><code>prompt</code> — pola prompt perangkat setelah login (dipakai untuk menunggu balasan perintah).</li>
        <li><code>fail</code> — pola penanda kegagalan (login salah / perintah ditolak). Bila muncul, job berhenti.</li>
        <li><code>read</code> — perintah untuk membaca mode PON sebelum diubah: <code>enabled</code>, <code>send</code>, <code>expect</code>, <code>timeout</code>, <code>mode_regex</code> (pola regex yang menangkap kata gpon/epon/xpon).</li>
        <li><code>steps</code> — daftar langkah perubahan mode. Tiap langkah: <code>label</code>, <code>send</code> (boleh berisi <code>{user}</code>, <code>{pass}</code>, <code>{target}</code> = epon/xpon/gpon, <code>{target_upper}</code>), <code>expect</code>, <code>timeout</code>, <code>critical</code> (true = berhenti bila balasan timeout), <code>enabled</code> (false = dilewati).</li>
        <li><code>reboot</code> — <code>enabled</code>, <code>send</code>, <code>expect</code>, <code>timeout</code>. Bila aktif, aplikasi mengirim perintah reboot lalu menunggu perangkat online dan login lagi.</li>
        <li><code>verify</code> — perintah verifikasi setelah perubahan: <code>enabled</code>, <code>send</code>, <code>expect</code>, <code>timeout</code>, <code>mode_regex</code>. Hasilnya dibandingkan dengan target mode.</li>
        <li><code>reconnect_wait</code> — batas tunggu (detik) perangkat kembali online setelah reboot.</li>
      </ul>
      <p class="hint">Contoh: untuk mengubah ke EPON, perintah di langkah bisa memakai <code>{target}</code>, contoh <code>set pon mode {target}</code>. Ganti <code>steps</code> sesuai perintah yang benar-benar diterima ONT Anda (uji dulu di menu <a href="terminal.php">Terminal Uji</a>).</p>
    </div>
    <?php
    page_foot();
    exit;
}

// ── Daftar profil ──────────────────────────────────────────
$profiles = ont_profile_all();
page_head('Profil Perintah', 'profiles');
?>
<div class="page-head">
  <div>
    <h1>Profil Perintah</h1>
    <p class="sub">Template urutan perintah Telnet per vendor/model/firmware.</p>
  </div>
  <?php if (is_admin()): ?><a class="btn btn-primary" href="profiles.php?new=1">+ Tambah profil</a><?php endif; ?>
</div>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th>Nama</th><th>Vendor</th><th>Model</th><th>Keterangan</th><th>Diubah</th><th>Aksi</th></tr>
  </thead>
  <tbody>
  <?php foreach ($profiles as $p): ?>
    <tr>
      <td class="fw"><?= e($p['name']) ?></td>
      <td><?= e($p['vendor']) ?></td>
      <td><?= e($p['model']) ?></td>
      <td class="muted"><?= e($p['description']) ?></td>
      <td class="muted"><?= e($p['updated_at']) ?></td>
      <td class="actions">
        <?php if (is_admin()): ?>
          <a class="btn btn-sm" href="profiles.php?id=<?= (int)$p['id'] ?>">Edit</a>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="duplicate"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm" type="submit">Duplikat</button></form>
          <form method="post" class="inline" onsubmit="return confirm('Hapus profil ini?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">Hapus</button></form>
        <?php else: ?>
          <span class="muted">Hanya admin</span>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="hint">Langkah perubahan mode pada profil bawaan sengaja dinonaktifkan. Isi perintah yang sesuai firmware ONT Anda, uji lewat <a href="terminal.php">Terminal Uji</a>, lalu aktifkan langkahnya.</p>
<?php page_foot(); ?>

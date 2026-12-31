<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/boot.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'test' || $action === 'change') {
        $res = ont_run_job($id, $action, (int)(current_user()['id'] ?? 0));
        if ($res['job_id']) {
            flash($res['ok'] ? 'ok' : 'bad', $res['ok'] ? 'Job selesai: ' . $res['status'] . '.' : 'Job gagal: ' . $res['error']);
            redirect('jobs.php?id=' . $res['job_id']);
        }
        flash('bad', $res['error']);
        redirect('index.php');
    }

    if ($action === 'probe') {
        $res = ont_probe_job($id, (int)(current_user()['id'] ?? 0));
        flash($res['ok'] ? 'ok' : 'bad', $res['ok'] ? 'Deteksi berhasil: ' . $res['summary'] : 'Deteksi gagal: ' . $res['error']);
        if ($res['job_id']) redirect('jobs.php?id=' . $res['job_id']);
        redirect('index.php');
    }

    if ($action === 'delete') {
        db_exec('DELETE FROM devices WHERE id = ?', [$id]);
        flash('ok', 'Perangkat dihapus.');
        redirect('index.php');
    }
}

$devices = db_all('
    SELECT d.*, p.name AS profile_name
    FROM devices d
    LEFT JOIN profiles p ON p.id = d.profile_id
    ORDER BY d.name COLLATE NOCASE
');
$stats = [
    'devices'  => (int)db()->query('SELECT COUNT(*) FROM devices')->fetchColumn(),
    'profiles' => (int)db()->query('SELECT COUNT(*) FROM profiles')->fetchColumn(),
    'ok'       => (int)db()->query("SELECT COUNT(*) FROM jobs WHERE status = 'sukses'")->fetchColumn(),
    'fail'     => (int)db()->query("SELECT COUNT(*) FROM jobs WHERE status = 'gagal'")->fetchColumn(),
];

page_head('Perangkat', 'devices');
?>
<div class="page-head">
  <div>
    <h1>Perangkat ONT</h1>
    <p class="sub">Daftar ONT ZTE / Huawei yang akan diubah mode PON-nya.</p>
  </div>
  <a class="btn btn-primary" href="device.php">+ Tambah perangkat</a>
</div>

<div class="stats">
  <div class="stat"><div class="stat-num"><?= $stats['devices'] ?></div><div class="stat-label">Perangkat</div></div>
  <div class="stat"><div class="stat-num"><?= $stats['profiles'] ?></div><div class="stat-label">Profil perintah</div></div>
  <div class="stat"><div class="stat-num"><?= $stats['ok'] ?></div><div class="stat-label">Job berhasil</div></div>
  <div class="stat"><div class="stat-num"><?= $stats['fail'] ?></div><div class="stat-label">Job gagal</div></div>
</div>

<?php if (!$devices): ?>
  <div class="empty">
    <p>Belum ada perangkat.</p>
    <p class="hint">Tambah perangkat dulu, lalu pilih profil perintah di menu <a href="profiles.php">Profil Perintah</a>.</p>
  </div>
<?php else: ?>
<div class="table-wrap">
<table class="table">
  <thead>
    <tr>
      <th>Nama / Pelanggan</th>
      <th>Vendor / Model</th>
      <th>Host</th>
      <th>Mode</th>
      <th>Profil</th>
      <th>Status terakhir</th>
      <th>Aksi</th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($devices as $d): ?>
    <tr>
      <td>
        <div class="fw"><?= e($d['name']) ?></div>
        <?php if ($d['customer'] !== ''): ?><div class="muted"><?= e($d['customer']) ?></div><?php endif; ?>
      </td>
      <td><?= e($d['vendor']) ?><div class="muted"><?= e($d['model']) ?></div></td>
      <td class="mono"><?= e($d['host']) ?>:<?= (int)$d['port'] ?></td>
      <td>
        <span class="badge badge-muted"><?= e(mode_label($d['current_mode'])) ?></span>
        <span class="arrow">→</span>
        <span class="badge badge-info"><?= e(mode_label($d['target_mode'])) ?></span>
      </td>
      <td><?= $d['profile_name'] ? e($d['profile_name']) : '<span class="muted">— belum dipilih</span>' ?></td>
      <td>
        <?= $d['last_status'] !== '' ? job_status_badge($d['last_status']) : '<span class="muted">belum pernah</span>' ?>
        <?php if (!empty($d['last_job_at'])): ?><div class="muted"><?= e($d['last_job_at']) ?></div><?php endif; ?>
      </td>
      <td class="actions">
        <form method="post" class="inline" onsubmit="return confirm('Deteksi otomatis: coba kredensial default dan baca vendor, model, mode PON dari router?')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="probe">
          <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <button class="btn btn-sm" type="submit">Deteksi</button>
        </form>
        <form method="post" class="inline" onsubmit="return confirm('Uji koneksi dan baca mode PON perangkat ini?')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="test">
          <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <button class="btn btn-sm" type="submit" <?= empty($d['profile_id']) ? 'disabled' : '' ?>>Uji koneksi</button>
        </form>
        <form method="post" class="inline" onsubmit="return confirm('Ubah mode PON perangkat ini ke <?= e(mode_label($d['target_mode'])) ?>? Perangkat akan reboot bila profil mengaktifkannya.')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change">
          <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <button class="btn btn-sm btn-primary" type="submit" <?= empty($d['profile_id']) ? 'disabled' : '' ?>>Ubah mode</button>
        </form>
        <a class="btn btn-sm" href="device.php?id=<?= (int)$d['id'] ?>">Edit</a>
        <form method="post" class="inline" onsubmit="return confirm('Hapus perangkat ini?')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php page_foot(); ?>

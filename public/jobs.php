<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/boot.php';
require_login();

$id = (int)($_GET['id'] ?? 0);

if ($id) {
    $job = db_one('SELECT * FROM jobs WHERE id = ?', [$id]);
    if (!$job) {
        flash('bad', 'Job tidak ditemukan.');
        redirect('jobs.php');
    }
    page_head('Detail Job #' . $id, 'jobs');
    ?>
    <div class="page-head">
      <div>
        <h1>Job #<?= (int)$job['id'] ?> <?= job_status_badge($job['status']) ?></h1>
        <p class="sub"><?= e($job['device_label']) ?> · <?= e($job['host']) ?> · <?= e($job['profile_name']) ?></p>
      </div>
      <a class="btn" href="jobs.php">← Riwayat</a>
    </div>

    <div class="card">
      <table class="kv">
        <tr><th>Jenis</th><td><?= e(['test' => 'Uji koneksi & baca mode', 'change' => 'Ubah mode PON', 'detect' => 'Deteksi otomatis (vendor/model/mode)'][$job['action']] ?? $job['action']) ?></td></tr>
        <tr><th>Target</th><td><?= e(mode_label($job['target_mode'])) ?></td></tr>
        <tr><th>Mode sebelum</th><td><?= e(mode_label($job['mode_before'])) ?></td></tr>
        <tr><th>Mode sesudah</th><td><?= e(mode_label($job['mode_after'])) ?></td></tr>
        <tr><th>Verifikasi</th><td><?= $job['verify_ok'] === null ? '-' : ((int)$job['verify_ok'] === 1 ? 'Cocok dengan target' : 'Tidak cocok dengan target') ?></td></tr>
        <tr><th>Mulai</th><td><?= e($job['started_at']) ?></td></tr>
        <tr><th>Selesai</th><td><?= e($job['finished_at'] ?? '-') ?></td></tr>
        <?php if ($job['error'] !== ''): ?><tr><th>Keterangan</th><td class="text-warn"><?= e($job['error']) ?></td></tr><?php endif; ?>
      </table>
    </div>

    <?php if ($job['action'] === 'change' && in_array($job['status'], ['sukses', 'perlu cek'], true)): ?>
      <form method="post" action="index.php" class="inline" onsubmit="return confirm('Jalankan ulang uji koneksi untuk perangkat ini?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test">
        <input type="hidden" name="id" value="<?= (int)$job['device_id'] ?>">
        <button class="btn" type="submit">Uji koneksi ulang perangkat</button>
      </form>
      <div style="height:12px"></div>
    <?php endif; ?>

    <div class="card">
      <h2>Log lengkap</h2>
      <pre class="terminal"><?= e($job['transcript'] ?: '(kosong)') ?></pre>
    </div>
    <?php
    page_foot();
    exit;
}

$jobs = db_all('SELECT * FROM jobs ORDER BY id DESC LIMIT 200');
page_head('Riwayat Job', 'jobs');
?>
<div class="page-head">
  <div>
    <h1>Riwayat Job</h1>
    <p class="sub">200 job terakhir: uji koneksi dan perubahan mode PON.</p>
  </div>
</div>

<?php if (!$jobs): ?>
  <div class="empty"><p>Belum ada job.</p></div>
<?php else: ?>
<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th>#</th><th>Waktu</th><th>Perangkat</th><th>Jenis</th><th>Target</th><th>Mode</th><th>Status</th><th></th></tr>
  </thead>
  <tbody>
  <?php foreach ($jobs as $j): ?>
    <tr>
      <td class="mono"><?= (int)$j['id'] ?></td>
      <td class="muted"><?= e($j['started_at']) ?></td>
      <td><?= e($j['device_label']) ?><div class="muted mono"><?= e($j['host']) ?></div></td>
      <td><?= e(['test' => 'Uji', 'change' => 'Ubah', 'detect' => 'Deteksi'][$j['action']] ?? $j['action']) ?></td>
      <td><?= e(mode_label($j['target_mode'])) ?></td>
      <td><?= e(mode_label($j['mode_before'])) ?> → <?= e(mode_label($j['mode_after'])) ?></td>
      <td><?= job_status_badge($j['status']) ?></td>
      <td><a class="btn btn-sm" href="jobs.php?id=<?= (int)$j['id'] ?>">Lihat</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php page_foot(); ?>

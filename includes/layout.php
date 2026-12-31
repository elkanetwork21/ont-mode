<?php
declare(strict_types=1);

function nav_items(): array
{
    return [
        ['index.php', 'Perangkat', 'devices'],
        ['profiles.php', 'Profil Perintah', 'profiles'],
        ['terminal.php', 'Terminal Uji', 'terminal'],
        ['jobs.php', 'Riwayat Job', 'jobs'],
    ];
}

function page_head(string $title, string $active): void
{
    $app = (string)cfg('app_name', 'ONT Mode Changer');
    $user = current_user();
    $flashes = take_flash();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= e($title) ?> | <?= e($app) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css?v=1">
</head>
<body>
<div class="shell">
  <aside class="side">
    <div class="brand">
      <span class="brand-dot"></span>
      <div>
        <div class="brand-name"><?= e($app) ?></div>
        <div class="brand-sub"><?= e(cfg('company', '')) ?></div>
      </div>
    </div>
    <nav class="nav">
      <?php foreach (nav_items() as [$href, $label, $key]): ?>
        <a class="nav-link<?= $active === $key ? ' active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <div class="who"><?= e($user['username'] ?? '') ?> <span class="role"><?= e(($user['role'] ?? '') === 'admin' ? 'admin' : 'teknisi') ?></span></div>
      <a class="logout" href="logout.php">Keluar</a>
    </div>
  </aside>
  <main class="main">
    <?php foreach ($flashes as $f): ?>
      <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <?php
}

function page_foot(): void
{
    ?>
  </main>
</div>
<script src="assets/js/app.js?v=1"></script>
</body>
</html>
<?php
}

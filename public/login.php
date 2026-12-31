<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/boot.php';

if (is_logged_in()) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (auth_login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''))) {
        redirect('index.php');
    }
    $error = 'Username atau password salah.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Masuk | <?= e(cfg('app_name')) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/css/app.css?v=1">
</head>
<body class="login-body">
<div class="login-card">
  <div class="brand">
    <span class="brand-dot"></span>
    <div>
      <div class="brand-name"><?= e(cfg('app_name')) ?></div>
      <div class="brand-sub">Ubah mode PON ONT ZTE / Huawei</div>
    </div>
  </div>
  <?php if ($error !== ''): ?><div class="flash flash-bad"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Username
      <input type="text" name="username" autocomplete="username" required autofocus>
    </label>
    <label>Password
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="btn btn-primary" type="submit">Masuk</button>
  </form>
  <p class="hint">Akun demo: <code>admin / admin</code> atau <code>tech / tech123</code>. Ganti setelah dipakai.</p>
</div>
</body>
</html>

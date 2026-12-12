<?php
// PadelPromos · poner una contraseña nueva al administrador.
// Se protege con setup_token de config.php. Úsalo y después BÓRRALO del servidor.
declare(strict_types=1);

$app = null;
for ($d = dirname(__DIR__), $i = 0; $i < 5; $i++, $d = dirname($d)) {
    if (is_file($d . '/padelpromos_app/bootstrap.php')) { $app = $d . '/padelpromos_app'; break; }
}
if (!$app) { http_response_code(500); exit('No se encuentra la carpeta padelpromos_app.'); }
require $app . '/bootstrap.php';

$msg = '';
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ipKey = 'reset:' . client_ip();
    $token = (string) cfg('setup_token', '');
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass = (string) ($_POST['password'] ?? '');
    if (too_many_attempts($ipKey)) $msg = 'Demasiados intentos. Espera 15 minutos.';
    elseif (strlen($token) < 12 || !hash_equals($token, (string) ($_POST['token'] ?? ''))) {
        note_attempt($ipKey);
        $msg = 'El código no coincide con setup_token de config.php.';
    } elseif (mb_strlen($pass) < 10) $msg = 'La contraseña necesita al menos 10 caracteres.';
    else {
        $admin = one("SELECT id FROM admins WHERE email=?", [$email]);
        if (!$admin) {
            $emails = array_column(all("SELECT email FROM admins ORDER BY id"), 'email');
            $msg = 'Ese email no es de ningún administrador. Los que hay: ' . implode(', ', $emails);
        } else {
            update('admins', (int) $admin['id'], ['pass_hash' => password_hash($pass, PASSWORD_DEFAULT)]);
            q("DELETE FROM login_attempts WHERE k=?", ["mail:$email"]);
            $done = true;
            $msg = 'Contraseña cambiada. Entra en /admin/ y después borra reset-admin.php del servidor.';
        }
    }
}
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Nueva contraseña · PadelPromos</title><link rel="stylesheet" href="/assets/css/panel.css"></head>
<body class="auth"><form method="post" class="card login">
<img src="/assets/img/logo.svg" alt="PadelPromos" class="login-logo">
<h1>Nueva contraseña de administrador</h1>
<?php if ($msg): ?><p class="note <?= $done ? 'ok' : '' ?>"><?= $h($msg) ?></p><?php endif; ?>
<?php if (!$done): ?>
<label>Código (setup_token de config.php)<input name="token" type="password" required></label>
<label>Email de administrador<input name="email" type="email" required autocomplete="username"></label>
<label>Contraseña nueva (mín. 10)<input name="password" type="password" minlength="10" required autocomplete="new-password"></label>
<button class="btn primary">Cambiar contraseña</button>
<?php endif; ?>
</form></body></html>

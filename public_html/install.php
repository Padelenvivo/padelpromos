<?php
// PadelPromos · instalación (crear tablas y el primer administrador).
// Úsalo UNA vez y después BÓRRALO del servidor.
declare(strict_types=1);
/** Busca padelpromos_app subiendo carpetas desde la web (vale con la web en public_html o en public_html/dominio). */
function pp_app_dir(string $from): string
{
    for ($d = $from, $i = 0; $i < 5; $i++, $d = dirname($d)) {
        if (is_file($d . '/padelpromos_app/bootstrap.php')) return $d . '/padelpromos_app';
        if (dirname($d) === $d) break;
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    exit('{"ok":false,"error":"No se encuentra la carpeta padelpromos_app."}');
}
define('PP_WEB', __DIR__);
require pp_app_dir(dirname(__DIR__)) . '/bootstrap.php';

$msg = '';
$done = false;
try {
    db()->exec((string) file_get_contents(PP_ROOT . '/sql/schema.sql'));
    $hasAdmin = (bool) one("SELECT id FROM admins LIMIT 1");
} catch (Throwable $e) {
    $msg = 'No se pudo conectar con la base de datos: revisa los datos de config.php.';
    $hasAdmin = true;
}
if (!$msg && $hasAdmin) $msg = 'La instalación ya está hecha. Borra install.php del servidor.';

if (!$hasAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) cfg('setup_token', '');
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass = (string) ($_POST['password'] ?? '');
    if (strlen($token) < 12 || !hash_equals($token, (string) ($_POST['token'] ?? ''))) $msg = 'El código de instalación no coincide con setup_token de config.php.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $msg = 'Email no válido.';
    elseif (mb_strlen($pass) < 10) $msg = 'La contraseña necesita al menos 10 caracteres.';
    else {
        insert('admins', ['email' => $email, 'name' => trim((string) ($_POST['name'] ?? '')), 'pass_hash' => password_hash($pass, PASSWORD_DEFAULT)]);
        $done = true;
        $msg = 'Listo. Ya puedes entrar en /admin/. Ahora borra install.php del servidor.';
    }
}
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Instalar PadelPromos</title><link rel="stylesheet" href="/assets/css/panel.css"></head>
<body class="auth"><form method="post" class="card login">
<img src="/assets/img/logo.svg" alt="PadelPromos" class="login-logo">
<h1>Instalación</h1>
<?php if ($msg): ?><p class="note <?= $done ? 'ok' : '' ?>"><?= $h($msg) ?></p><?php endif; ?>
<?php if (!$hasAdmin && !$done): ?>
<label>Código de instalación (setup_token)<input name="token" type="password" required></label>
<label>Tu nombre<input name="name" autocomplete="name"></label>
<label>Email de administrador<input name="email" type="email" required autocomplete="email"></label>
<label>Contraseña (mín. 10)<input name="password" type="password" minlength="10" required autocomplete="new-password"></label>
<button class="btn primary">Crear tablas y administrador</button>
<?php endif; ?>
</form></body></html>

<?php
declare(strict_types=1);

// Sesiones, CSRF y límite de intentos de acceso.

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('pp_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    // Caduca tras 12 h sin uso
    if (!empty($_SESSION['seen']) && time() - $_SESSION['seen'] > 43200) {
        $_SESSION = ['csrf' => bin2hex(random_bytes(16))];
    }
    $_SESSION['seen'] = time();
}

function csrf_check(): void
{
    $sent = $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) fail('Sesión caducada. Recarga la página.', 419);
}

function too_many_attempts(string $key): bool
{
    q("DELETE FROM login_attempts WHERE at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)");
    $n = one("SELECT COUNT(*) n FROM login_attempts WHERE k=? AND at > (UTC_TIMESTAMP() - INTERVAL 15 MINUTE)", [$key])['n'] ?? 0;
    return (int) $n >= 8;
}

function note_attempt(string $key): void
{
    q("INSERT INTO login_attempts (k, at) VALUES (?, UTC_TIMESTAMP())", [$key]);
}

function login(string $kind, string $email, string $pass): array
{
    $email = mb_strtolower(trim($email));
    foreach (["ip:" . client_ip(), "mail:$email"] as $k) {
        if (too_many_attempts($k)) fail('Demasiados intentos. Espera 15 minutos.', 429);
    }
    $table = $kind === 'admin' ? 'admins' : 'club_users';
    $u = one("SELECT * FROM `$table` WHERE email=?", [$email]);
    if (!$u || !password_verify($pass, $u['pass_hash'])) {
        note_attempt("ip:" . client_ip());
        note_attempt("mail:$email");
        usleep(300000);
        fail('Email o contraseña incorrectos', 401);
    }
    if ($kind === 'club') {
        $club = one("SELECT status FROM clubs WHERE id=?", [$u['club_id']]);
        if (!$club || $club['status'] === 'baja') fail('El acceso de este club está desactivado. Escríbenos a hola@padelpromos.es', 403);
    }
    session_regenerate_id(true);
    $_SESSION[$kind] = (int) $u['id'];
    q("UPDATE `$table` SET last_login=UTC_TIMESTAMP() WHERE id=?", [$u['id']]);
    return $u;
}

function require_admin(): array
{
    $id = $_SESSION['admin'] ?? 0;
    $a = $id ? one("SELECT id, email, name FROM admins WHERE id=?", [$id]) : null;
    if (!$a) fail('Inicia sesión', 401);
    return $a;
}

/** Usuario de club con su club. El admin puede entrar en cualquier club con ?club=ID. */
function require_club(): array
{
    if (!empty($_SESSION['admin']) && !empty($_GET['club'])) {
        require_admin();
        $club = one("SELECT * FROM clubs WHERE id=?", [(int) $_GET['club']]);
        if (!$club) fail('Club no encontrado', 404);
        return ['user' => ['id' => 0, 'email' => 'admin', 'name' => 'Administrador'], 'club' => $club];
    }
    $id = $_SESSION['club'] ?? 0;
    $u = $id ? one("SELECT id, club_id, email, name FROM club_users WHERE id=?", [$id]) : null;
    if (!$u) fail('Inicia sesión', 401);
    $club = one("SELECT * FROM clubs WHERE id=?", [$u['club_id']]);
    if (!$club || $club['status'] === 'baja') fail('Acceso desactivado', 403);
    return ['user' => $u, 'club' => $club];
}

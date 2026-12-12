<?php
declare(strict_types=1);

// Story de cada mañana: a la hora que elija el club le llega un email con sus huecos libres de hoy
// y un enlace firmado que abre la story ya montada (sin iniciar sesión). Lo lanza cron/sync.php.

const MORNING_STYLES = ['pista', 'marcador', 'flash'];

function morning_tables(): void
{
    static $done = false;
    if ($done) return;
    db()->exec("
        CREATE TABLE IF NOT EXISTS club_morning (
          club_id INT UNSIGNED NOT NULL PRIMARY KEY,
          enabled TINYINT(1) NOT NULL DEFAULT 0,
          hour TINYINT UNSIGNED NOT NULL DEFAULT 9,
          style VARCHAR(12) NOT NULL DEFAULT 'pista',
          last_sent DATE NULL,
          last_result VARCHAR(255) NOT NULL DEFAULT '',
          CONSTRAINT fk_morning_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

function morning_recipients(array $club): array
{
    $to = array_column(all("SELECT email FROM club_users WHERE club_id=? ORDER BY id", [$club['id']]), 'email');
    if (!$to && filter_var($club['email'] ?? '', FILTER_VALIDATE_EMAIL)) $to = [$club['email']];
    return array_values(array_unique($to));
}

function morning_get(array $club): array
{
    morning_tables();
    $r = one("SELECT * FROM club_morning WHERE club_id=?", [$club['id']]) ?? ['enabled' => 0, 'hour' => 9, 'style' => 'pista', 'last_sent' => null, 'last_result' => ''];
    return ['enabled' => (bool) $r['enabled'], 'hour' => (int) $r['hour'], 'style' => $r['style'], 'last_sent' => $r['last_sent'],
        'last_result' => $r['last_result'], 'recipients' => morning_recipients($club)];
}

function morning_save(array $club, array $b): array
{
    morning_tables();
    $hour = max(6, min(12, (int) ($b['hour'] ?? 9)));
    $style = in_array($b['style'] ?? '', MORNING_STYLES, true) ? $b['style'] : 'pista';
    $en = empty($b['enabled']) ? 0 : 1;
    q("INSERT INTO club_morning (club_id, enabled, hour, style) VALUES (?,?,?,?)
       ON DUPLICATE KEY UPDATE enabled=VALUES(enabled), hour=VALUES(hour), style=VALUES(style)", [$club['id'], $en, $hour, $style]);
    return morning_get($club);
}

function today_local(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(cfg('timezone', 'Europe/Madrid')));
}

/* ── Enlace firmado a la story de un día (vale ese día y el siguiente) ── */

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

function story_token(int $clubId, string $date): string
{
    $sig = substr(hash_hmac('sha256', "story|$clubId|$date", pp_key()), 0, 24);
    return b64u("$clubId.$date.$sig");
}

/** Devuelve [club_id, fecha] si el token es válido y no ha caducado; null si no. */
function story_token_check(string $t): ?array
{
    $raw = base64_decode(strtr($t, '-_', '+/'), true);
    if ($raw === false || !preg_match('/^(\d+)\.(\d{4}-\d{2}-\d{2})\.([0-9a-f]{24})$/', $raw, $m)) return null;
    if (!hash_equals(substr(hash_hmac('sha256', "story|{$m[1]}|{$m[2]}", pp_key()), 0, 24), $m[3])) return null;
    $today = today_local()->format('Y-m-d');
    $yesterday = today_local()->modify('-1 day')->format('Y-m-d');
    if (!in_array($m[2], [$today, $yesterday], true)) return null;
    return [(int) $m[1], $m[2]];
}

/** Huecos de un día para cualquier club: de Playtomic si está conectado; si no, los marcados (aplicando su horario habitual). */
function day_gaps(array $club, string $date): array
{
    if (pt_enabled($club)) return free_gaps(pt_sync_if_due($club), $date);
    return manual_day($club, $date)['gaps'];
}

function day_label(string $date): string
{
    $names = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $d = new DateTimeImmutable($date, new DateTimeZone(cfg('timezone', 'Europe/Madrid')));
    $w = $names[(int) $d->format('w')];
    return $date === today_local()->format('Y-m-d') ? "hoy, $w" : $w . ' ' . $d->format('j');
}

/* ── Envío ── */

function morning_send(array $club, bool $test = false): array
{
    morning_tables();
    $to = morning_recipients($club);
    if (!$to) return ['ok' => false, 'error' => 'El club no tiene ningún email de acceso ni de contacto.'];
    $date = today_local()->format('Y-m-d');
    $gaps = day_gaps($club, $date);
    $base = rtrim((string) cfg('app_url', ''), '/');
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);

    if (!$gaps && pt_enabled($club) && !$test) return ['ok' => true, 'skipped' => 'sin huecos'];

    if ($gaps) {
        $n = count($gaps);
        $subject = "Tus pistas libres de hoy · {$club['name']}";
        $link = "$base/s/?t=" . story_token((int) $club['id'], $date);
        $list = implode('', array_map(fn($g) => '<li style="margin:0 0 6px"><b>' . $h($g['from']) . '</b> · ' . $h($g['court'])
            . ' <span style="color:#4F5B75">(libre hasta ' . $h($g['to']) . ')</span></li>', array_slice($gaps, 0, 10)));
        $more = $n > 10 ? '<p style="color:#4F5B75">… y ' . ($n - 10) . ' más.</p>' : '';
        $intro = $n === 1 ? 'Hoy tienes 1 hueco libre:' : "Hoy tienes $n huecos libres:";
        $body = "<p>$intro</p><ul style=\"padding-left:18px\">$list</ul>$more"
            . "<p style=\"margin:24px 0\"><a href=\"{$h($link)}\" style=\"background:#1652F0;color:#fff;text-decoration:none;font-weight:700;padding:14px 22px;border-radius:999px;display:inline-block\">Abrir mi story</a></p>"
            . '<p style="color:#4F5B75;font-size:13px">Se abre en el móvil lista para descargar o compartir en Instagram y WhatsApp. El enlace vale para hoy.</p>';
    } elseif (pt_enabled($club)) {
        $subject = "Hoy no te quedan pistas libres · {$club['name']}";
        $body = '<p>Según Playtomic, hoy no te queda ningún hueco libre. ¡Buena señal!</p>';
    } else {
        $subject = "Marca tus pistas libres de hoy · {$club['name']}";
        $body = '<p>Todavía no has marcado ningún hueco libre para hoy.</p>'
            . "<p style=\"margin:24px 0\"><a href=\"{$h("$base/app/#hoy")}\" style=\"background:#1652F0;color:#fff;text-decoration:none;font-weight:700;padding:14px 22px;border-radius:999px;display:inline-block\">Marcar huecos</a></p>"
            . '<p style="color:#4F5B75;font-size:13px">Consejo: guarda tu horario habitual de cada día de la semana y la story te llegará hecha.</p>';
    }
    $html = '<!DOCTYPE html><html lang="es"><body style="margin:0;background:#F3F6FC;font:16px/1.5 Arial,sans-serif;color:#0B1630">'
        . '<div style="max-width:520px;margin:0 auto;padding:24px"><div style="background:#fff;border-radius:18px;padding:24px">'
        . '<p style="margin:0 0 4px;font-weight:700;color:#1652F0">PadelPromos</p><h1 style="font-size:22px;margin:0 0 14px">' . $h($club['name']) . '</h1>'
        . $body . '</div><p style="color:#4F5B75;font-size:12px;text-align:center">Recibes este email porque activaste «Story cada mañana» en tu panel. Lo puedes desactivar en «Mi club».</p></div></body></html>';

    $from = (string) cfg('mail_from', '');
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\n"
        . ($from ? 'From: PadelPromos <' . $from . ">\r\nReply-To: $from\r\n" : '');
    $sent = 0;
    foreach ($to as $email) if (@mail($email, mb_encode_mimeheader(($test ? '[Prueba] ' : '') . $subject, 'UTF-8'), $html, $headers)) $sent++;
    return $sent ? ['ok' => true, 'sent' => $sent, 'gaps' => count($gaps)] : ['ok' => false, 'error' => 'El servidor no pudo enviar el email.'];
}

/** Lo llama el cron cada 10 minutos: envía a los clubs cuya hora ya ha llegado y que aún no lo han recibido hoy. */
function morning_run(): void
{
    morning_tables();
    $now = today_local();
    $today = $now->format('Y-m-d');
    $rows = all("SELECT c.*, m.hour m_hour FROM club_morning m JOIN clubs c ON c.id=m.club_id
                 WHERE m.enabled=1 AND c.status IN ('activo','prueba') AND (m.last_sent IS NULL OR m.last_sent < ?) AND m.hour <= ?",
        [$today, (int) $now->format('G')]);
    foreach ($rows as $c) {
        // Se marca antes de enviar: si algo falla no se reintenta cada 10 minutos.
        q("UPDATE club_morning SET last_sent=? WHERE club_id=?", [$today, $c['id']]);
        try { $r = morning_send($c); } catch (Throwable $e) { error_log('PadelPromos mañana: ' . $e->getMessage()); $r = ['ok' => false, 'error' => 'Error interno']; }
        $txt = $r['ok'] ? (isset($r['skipped']) ? 'Sin huecos: no se envió' : "Enviado a {$r['sent']} · {$r['gaps']} huecos") : $r['error'];
        q("UPDATE club_morning SET last_result=? WHERE club_id=?", [mb_substr($txt, 0, 250), $c['id']]);
        echo date('Y-m-d H:i') . " mañana {$c['slug']}: $txt\n";
    }
}

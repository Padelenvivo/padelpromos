<?php
declare(strict_types=1);

// Multienlace del club (tipo Linktree) en /c/slug: enlaces propios con orden, icono y destacado,
// texto de presentación, y contador de visitas y clics por día.
// Las tablas se crean solas la primera vez que se usan.

const LINK_ICONS = ['auto', 'reservar', 'whatsapp', 'instagram', 'tiktok', 'facebook', 'youtube', 'maps', 'web', 'torneo', 'tienda', 'telefono', 'email', 'clases', 'estrella'];
const LINKS_MAX = 30;

function links_tables(): void
{
    static $done = false;
    if ($done) return;
    $sql = ["
        CREATE TABLE IF NOT EXISTS link_pages (
          club_id INT UNSIGNED NOT NULL PRIMARY KEY,
          bio VARCHAR(300) NOT NULL DEFAULT '',
          show_slots TINYINT(1) NOT NULL DEFAULT 1,
          show_phone TINYINT(1) NOT NULL DEFAULT 1,
          button_style VARCHAR(12) NOT NULL DEFAULT 'blanco',
          CONSTRAINT fk_linkpages_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS club_links (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          title VARCHAR(80) NOT NULL,
          url VARCHAR(500) NOT NULL,
          icon VARCHAR(20) NOT NULL DEFAULT 'auto',
          highlight TINYINT(1) NOT NULL DEFAULT 0,
          active TINYINT(1) NOT NULL DEFAULT 1,
          sort SMALLINT NOT NULL DEFAULT 0,
          clicks INT UNSIGNED NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY (club_id, sort),
          CONSTRAINT fk_links_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS link_stats (
          club_id INT UNSIGNED NOT NULL,
          day DATE NOT NULL,
          link_id INT UNSIGNED NOT NULL DEFAULT 0,
          n INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (club_id, day, link_id),
          CONSTRAINT fk_linkstats_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"];
    foreach ($sql as $x) db()->exec($x);
    $done = true;
}

/** Ajustes de la página. La primera vez pasa a enlaces los campos antiguos del club (reservar, WhatsApp…). */
function link_page(array $club): array
{
    links_tables();
    $p = one("SELECT * FROM link_pages WHERE club_id=?", [$club['id']]);
    if (!$p) {
        q("INSERT IGNORE INTO link_pages (club_id) VALUES (?)", [$club['id']]);
        if (!one("SELECT id FROM club_links WHERE club_id=? LIMIT 1", [$club['id']])) {
            $old = [['url_booking', 'Reservar pista', 'reservar', 1], ['url_whatsapp', 'Grupo de WhatsApp', 'whatsapp', 0], ['url_tournaments', 'Próximos torneos', 'torneo', 0],
                ['url_instagram', 'Instagram', 'instagram', 0], ['url_maps', 'Cómo llegar', 'maps', 0], ['url_web', 'Web del club', 'web', 0]];
            $i = 0;
            foreach ($old as [$k, $title, $icon, $hl]) {
                if (!empty($club[$k])) insert('club_links', ['club_id' => $club['id'], 'title' => $title, 'url' => $club[$k], 'icon' => $icon, 'highlight' => $hl, 'sort' => $i++]);
            }
        }
        $p = one("SELECT * FROM link_pages WHERE club_id=?", [$club['id']]);
    }
    return ['bio' => $p['bio'], 'show_slots' => (bool) $p['show_slots'], 'show_phone' => (bool) $p['show_phone'], 'button_style' => $p['button_style']];
}

function club_links(int $clubId, bool $onlyActive = false): array
{
    links_tables();
    $rows = all("SELECT * FROM club_links WHERE club_id=?" . ($onlyActive ? " AND active=1" : "") . " ORDER BY sort, id", [$clubId]);
    return array_map(fn($r) => ['id' => (int) $r['id'], 'title' => $r['title'], 'url' => $r['url'], 'icon' => $r['icon'],
        'highlight' => (bool) $r['highlight'], 'active' => (bool) $r['active'], 'clicks' => (int) $r['clicks']], $rows);
}

/** Acepta https://, tel:, mailto: y un teléfono suelto o un @usuario de Instagram. */
function link_url_or_empty(string $v): string
{
    $v = trim($v);
    if ($v === '') return '';
    if (preg_match('/^\+?[\d\s().-]{7,20}$/', $v)) return 'tel:' . preg_replace('/[^\d+]/', '', $v);
    if (preg_match('/^@([A-Za-z0-9._]{2,30})$/', $v, $m)) return 'https://instagram.com/' . $m[1];
    if (preg_match('/^tel:/i', $v)) { $t = preg_replace('/[^\d+]/', '', substr($v, 4)); return strlen($t) >= 6 ? 'tel:' . $t : ''; }
    if (preg_match('/^mailto:/i', $v)) return filter_var(substr($v, 7), FILTER_VALIDATE_EMAIL) ? 'mailto:' . substr($v, 7) : '';
    if (filter_var($v, FILTER_VALIDATE_EMAIL)) return 'mailto:' . $v;
    if (!preg_match('~^https?://~i', $v)) $v = 'https://' . $v;
    return filter_var($v, FILTER_VALIDATE_URL) && mb_strlen($v) <= 500 ? $v : '';
}

/** Guarda la página entera: ajustes + lista ordenada de enlaces [{id?, title, url, icon, highlight, active}]. */
function links_save(array $club, array $b): void
{
    link_page($club);
    $f = [];
    if (array_key_exists('bio', $b)) $f['bio'] = s('bio', 300, $b);
    foreach (['show_slots', 'show_phone'] as $k) if (array_key_exists($k, $b)) $f[$k] = empty($b[$k]) ? 0 : 1;
    if (in_array($b['button_style'] ?? '', ['blanco', 'acento', 'borde'], true)) $f['button_style'] = $b['button_style'];
    if ($f) {
        $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($f)));
        q("UPDATE link_pages SET $set WHERE club_id=?", [...array_values($f), $club['id']]);
    }
    if (!isset($b['links']) || !is_array($b['links'])) return;
    $keep = [];
    $bad = [];
    foreach (array_slice($b['links'], 0, LINKS_MAX) as $i => $l) {
        if (!is_array($l)) continue;
        $title = s('title', 80, $l);
        $url = link_url_or_empty(s('url', 500, $l));
        if ($title === '' && $url === '') continue;
        if ($url === '') { $bad[] = $title ?: 'sin título'; continue; }
        $row = ['title' => $title ?: 'Enlace', 'url' => $url, 'icon' => in_array($l['icon'] ?? '', LINK_ICONS, true) ? $l['icon'] : 'auto',
            'highlight' => empty($l['highlight']) ? 0 : 1, 'active' => empty($l['active']) ? 0 : 1, 'sort' => $i];
        $id = (int) ($l['id'] ?? 0);
        if ($id && one("SELECT id FROM club_links WHERE id=? AND club_id=?", [$id, $club['id']])) update('club_links', $id, $row);
        else $id = insert('club_links', $row + ['club_id' => $club['id']]);
        $keep[] = $id;
    }
    if ($bad) fail('Revisa la dirección de: ' . implode(', ', $bad) . '. Pon una web (https://…), un teléfono o un email.');
    $keep = $keep ?: [0];
    q("DELETE FROM club_links WHERE club_id=? AND id NOT IN (" . implode(',', array_map('intval', $keep)) . ")", [$club['id']]);
}

/** Cuenta una visita a la página (link_id 0) o un clic en un enlace. */
function link_hit(int $clubId, int $linkId = 0): void
{
    links_tables();
    if ($linkId) {
        $ok = q("UPDATE club_links SET clicks=clicks+1 WHERE id=? AND club_id=?", [$linkId, $clubId])->rowCount();
        if (!$ok) return;
    }
    q("INSERT INTO link_stats (club_id, day, link_id, n) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE n=n+1", [$clubId, date('Y-m-d'), $linkId]);
}

/** Visitas y clics de los últimos $days días (el día local del club). */
function link_stats(int $clubId, int $days = 30): array
{
    links_tables();
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $rows = all("SELECT day, link_id, n FROM link_stats WHERE club_id=? AND day>=? ORDER BY day", [$clubId, $from]);
    $views = $clicks = [];
    $perLink = [];
    for ($i = 0; $i < $days; $i++) { $d = date('Y-m-d', strtotime($from . " +$i days")); $views[$d] = 0; $clicks[$d] = 0; }
    foreach ($rows as $r) {
        $d = $r['day'];
        if ((int) $r['link_id'] === 0) $views[$d] = (int) $r['n'];
        else { $clicks[$d] = ($clicks[$d] ?? 0) + (int) $r['n']; $perLink[(int) $r['link_id']] = ($perLink[(int) $r['link_id']] ?? 0) + (int) $r['n']; }
    }
    $series = [];
    foreach ($views as $d => $v) $series[] = ['day' => $d, 'views' => $v, 'clicks' => $clicks[$d] ?? 0];
    return ['days' => $days, 'views' => array_sum($views), 'clicks' => array_sum($clicks), 'series' => $series, 'per_link' => $perLink];
}

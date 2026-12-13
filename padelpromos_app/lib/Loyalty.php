<?php
declare(strict_types=1);

// Fidelización: el club da de alta a sus clientes, cada cliente tiene una tarjeta con un QR (/t/CÓDIGO)
// y el personal del club, al escanearlo con la sesión del panel abierta, suma sellos/puntos o canjea premios.
// Las tablas se crean solas la primera vez que se usan.

const LOYALTY_CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sin 0/O ni 1/I para que se pueda dictar
const LOYALTY_UNITS = ['sellos', 'puntos', 'visitas'];

function loyalty_tables(): void
{
    static $done = false;
    if ($done) return;
    $sql = ["
        CREATE TABLE IF NOT EXISTS loyalty_programs (
          club_id INT UNSIGNED NOT NULL PRIMARY KEY,
          enabled TINYINT(1) NOT NULL DEFAULT 1,
          name VARCHAR(80) NOT NULL DEFAULT 'Tarjeta de socio',
          unit VARCHAR(12) NOT NULL DEFAULT 'sellos',
          per_visit SMALLINT UNSIGNED NOT NULL DEFAULT 1,
          min_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
          terms VARCHAR(600) NOT NULL DEFAULT '',
          CONSTRAINT fk_lprog_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS loyalty_rewards (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          name VARCHAR(120) NOT NULL,
          cost INT UNSIGNED NOT NULL DEFAULT 10,
          active TINYINT(1) NOT NULL DEFAULT 1,
          sort SMALLINT NOT NULL DEFAULT 0,
          KEY (club_id),
          CONSTRAINT fk_lrew_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS loyalty_members (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          code CHAR(10) NOT NULL UNIQUE,
          name VARCHAR(120) NOT NULL,
          phone VARCHAR(40) NOT NULL DEFAULT '',
          email VARCHAR(190) NOT NULL DEFAULT '',
          points INT NOT NULL DEFAULT 0,
          total_points INT UNSIGNED NOT NULL DEFAULT 0,
          visits INT UNSIGNED NOT NULL DEFAULT 0,
          redeemed INT UNSIGNED NOT NULL DEFAULT 0,
          notes VARCHAR(500) NOT NULL DEFAULT '',
          consent_at DATETIME NULL,
          last_visit_at DATETIME NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY (club_id, name),
          KEY (club_id, phone),
          CONSTRAINT fk_lmem_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS loyalty_events (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          member_id INT UNSIGNED NOT NULL,
          kind VARCHAR(10) NOT NULL,
          points INT NOT NULL,
          reward VARCHAR(120) NOT NULL DEFAULT '',
          note VARCHAR(200) NOT NULL DEFAULT '',
          by_user VARCHAR(190) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY (club_id, created_at),
          KEY (member_id, created_at),
          CONSTRAINT fk_lev_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
          CONSTRAINT fk_lev_member FOREIGN KEY (member_id) REFERENCES loyalty_members(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"];
    foreach ($sql as $x) db()->exec($x);
    $done = true;
}

/** Programa del club con sus premios. La primera vez crea uno de ejemplo: 10 sellos = 1 partido gratis. */
function loyalty_program(array $club): array
{
    loyalty_tables();
    $p = one("SELECT * FROM loyalty_programs WHERE club_id=?", [$club['id']]);
    if (!$p) {
        q("INSERT IGNORE INTO loyalty_programs (club_id) VALUES (?)", [$club['id']]);
        if (!one("SELECT id FROM loyalty_rewards WHERE club_id=? LIMIT 1", [$club['id']])) {
            insert('loyalty_rewards', ['club_id' => $club['id'], 'name' => 'Partido gratis', 'cost' => 10]);
        }
        $p = one("SELECT * FROM loyalty_programs WHERE club_id=?", [$club['id']]);
    }
    $rewards = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'cost' => (int) $r['cost'], 'active' => (bool) $r['active']],
        all("SELECT * FROM loyalty_rewards WHERE club_id=? ORDER BY sort, cost, id", [$club['id']]));
    return ['enabled' => (bool) $p['enabled'], 'name' => $p['name'], 'unit' => $p['unit'], 'per_visit' => (int) $p['per_visit'],
        'min_minutes' => (int) $p['min_minutes'], 'terms' => $p['terms'], 'rewards' => $rewards];
}

function loyalty_program_save(array $club, array $b): array
{
    loyalty_program($club);
    $f = [];
    if (array_key_exists('enabled', $b)) $f['enabled'] = empty($b['enabled']) ? 0 : 1;
    if (array_key_exists('name', $b)) $f['name'] = s('name', 80, $b) ?: 'Tarjeta de socio';
    if (in_array($b['unit'] ?? '', LOYALTY_UNITS, true)) $f['unit'] = $b['unit'];
    if (array_key_exists('per_visit', $b)) $f['per_visit'] = max(1, min(1000, (int) $b['per_visit']));
    if (array_key_exists('min_minutes', $b)) $f['min_minutes'] = max(0, min(1440, (int) $b['min_minutes']));
    if (array_key_exists('terms', $b)) $f['terms'] = s('terms', 600, $b);
    if ($f) {
        $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($f)));
        q("UPDATE loyalty_programs SET $set WHERE club_id=?", [...array_values($f), $club['id']]);
    }
    if (isset($b['rewards']) && is_array($b['rewards'])) {
        $keep = [];
        foreach (array_slice($b['rewards'], 0, 12) as $i => $r) {
            if (!is_array($r) || s('name', 120, $r) === '') continue;
            $row = ['name' => s('name', 120, $r), 'cost' => max(1, min(100000, (int) ($r['cost'] ?? 10))), 'active' => empty($r['active']) ? 0 : 1, 'sort' => $i];
            $id = (int) ($r['id'] ?? 0);
            if ($id && one("SELECT id FROM loyalty_rewards WHERE id=? AND club_id=?", [$id, $club['id']])) update('loyalty_rewards', $id, $row);
            else $id = insert('loyalty_rewards', $row + ['club_id' => $club['id']]);
            $keep[] = $id;
        }
        if (!$keep) fail('Deja al menos un premio (por ejemplo: 10 sellos = partido gratis).');
        q("DELETE FROM loyalty_rewards WHERE club_id=? AND id NOT IN (" . implode(',', array_map('intval', $keep)) . ")", [$club['id']]);
    }
    return loyalty_program($club);
}

function loyalty_new_code(): string
{
    loyalty_tables();
    for ($try = 0; $try < 20; $try++) {
        $c = '';
        for ($i = 0; $i < 10; $i++) $c .= LOYALTY_CODE_CHARS[random_int(0, strlen(LOYALTY_CODE_CHARS) - 1)];
        if (!one("SELECT id FROM loyalty_members WHERE code=?", [$c])) return $c;
    }
    fail('No se pudo crear el código de la tarjeta. Inténtalo de nuevo.', 500);
}

function loyalty_card_url(string $code): string
{
    return rtrim((string) cfg('app_url', ''), '/') . '/t/' . $code;
}

function loyalty_member_out(array $m): array
{
    return ['id' => (int) $m['id'], 'code' => $m['code'], 'name' => $m['name'], 'phone' => $m['phone'], 'email' => $m['email'],
        'points' => (int) $m['points'], 'total_points' => (int) $m['total_points'], 'visits' => (int) $m['visits'], 'redeemed' => (int) $m['redeemed'],
        'notes' => $m['notes'], 'consent' => $m['consent_at'] !== null, 'url' => loyalty_card_url($m['code']),
        'last_visit_at' => $m['last_visit_at'] ? gmdate('c', strtotime($m['last_visit_at'] . ' UTC')) : null,
        'created_at' => gmdate('c', strtotime($m['created_at'] . ' UTC'))];
}

function loyalty_clean_phone(string $p): string
{
    $p = preg_replace('/[^\d+]/', '', $p) ?? '';
    return mb_substr($p, 0, 20);
}

/** Alta o edición de un socio. */
function loyalty_member_save(array $club, array $b): array
{
    loyalty_program($club);
    $id = (int) ($b['id'] ?? 0);
    $name = s('name', 120, $b);
    $phone = loyalty_clean_phone(s('phone', 40, $b));
    $email = mb_strtolower(s('email', 190, $b));
    if ($name === '') fail('Pon el nombre del cliente.');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('El email no es válido.');
    if ($phone !== '' && strlen(ltrim($phone, '+')) < 6) fail('El teléfono no es válido.');
    if ($phone !== '') {
        $dup = one("SELECT id, name FROM loyalty_members WHERE club_id=? AND phone=? AND id<>?", [$club['id'], $phone, $id]);
        if ($dup) fail("Ya hay un socio con ese teléfono: {$dup['name']}.");
    }
    $row = ['name' => $name, 'phone' => $phone, 'email' => $email, 'notes' => s('notes', 500, $b)];
    if ($id) {
        $m = one("SELECT * FROM loyalty_members WHERE id=? AND club_id=?", [$id, $club['id']]);
        if (!$m) fail('Socio no encontrado', 404);
        if (!empty($b['consent']) && !$m['consent_at']) $row['consent_at'] = utc_now();
        update('loyalty_members', $id, $row);
        if ($row['name'] !== $m['name']) wallet_touch($m['code']);
    } else {
        if (empty($b['consent'])) fail('Marca que el cliente acepta darse de alta en la tarjeta del club.');
        $row += ['club_id' => $club['id'], 'code' => loyalty_new_code(), 'consent_at' => utc_now()];
        $id = insert('loyalty_members', $row);
        $start = max(0, min(100000, (int) ($b['start_points'] ?? 0)));
        if ($start) loyalty_move($club, $id, 'ajuste', $start, '', 'Saldo inicial', (string) ($b['_by'] ?? ''));
    }
    return loyalty_member_out(one("SELECT * FROM loyalty_members WHERE id=?", [$id]));
}

function loyalty_member(array $club, int $id): array
{
    loyalty_tables();
    $m = one("SELECT * FROM loyalty_members WHERE id=? AND club_id=?", [$id, $club['id']]);
    if (!$m) fail('Socio no encontrado', 404);
    return $m;
}

function loyalty_members(array $club, string $q = '', int $limit = 50, int $offset = 0, string $order = 'reciente'): array
{
    loyalty_tables();
    $where = 'club_id=?';
    $args = [$club['id']];
    if ($q !== '') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $q) ?? '');
        $where .= ' AND (name LIKE ? OR phone LIKE ? OR email LIKE ? OR code=?)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($args, $like, '%' . addcslashes(loyalty_clean_phone($q) ?: $q, '%_\\') . '%', $like, $code);
    }
    $ord = ['reciente' => 'COALESCE(last_visit_at, created_at) DESC', 'nombre' => 'name', 'puntos' => 'points DESC', 'alta' => 'id DESC'][$order] ?? 'id DESC';
    $total = (int) one("SELECT COUNT(*) n FROM loyalty_members WHERE $where", $args)['n'];
    $rows = all("SELECT * FROM loyalty_members WHERE $where ORDER BY $ord LIMIT " . max(1, min(200, $limit)) . " OFFSET " . max(0, $offset), $args);
    return ['total' => $total, 'members' => array_map('loyalty_member_out', $rows)];
}

function loyalty_events(int $memberId, int $limit = 30): array
{
    return array_map(fn($e) => ['kind' => $e['kind'], 'points' => (int) $e['points'], 'reward' => $e['reward'], 'note' => $e['note'], 'by' => $e['by_user'],
        'at' => gmdate('c', strtotime($e['created_at'] . ' UTC'))], all("SELECT * FROM loyalty_events WHERE member_id=? ORDER BY id DESC LIMIT " . max(1, $limit), [$memberId]));
}

/** Apunta un movimiento y actualiza el saldo dentro de una transacción. kind: sumar | canjear | ajuste. */
function loyalty_move(array $club, int $memberId, string $kind, int $points, string $reward, string $note, string $by): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $m = one("SELECT * FROM loyalty_members WHERE id=? AND club_id=? FOR UPDATE", [$memberId, $club['id']]);
        if (!$m) fail('Socio no encontrado', 404);
        if ((int) $m['points'] + $points < 0) fail('No tiene saldo suficiente para eso.');
        $set = 'points=points+?';
        $args = [$points];
        if ($points > 0 && $kind !== 'canjear') { $set .= ', total_points=total_points+?'; $args[] = $points; }
        if ($kind === 'sumar') $set .= ', visits=visits+1, last_visit_at=UTC_TIMESTAMP()';
        if ($kind === 'canjear') $set .= ', redeemed=redeemed+1';
        q("UPDATE loyalty_members SET $set WHERE id=?", [...$args, $memberId]);
        insert('loyalty_events', ['club_id' => $club['id'], 'member_id' => $memberId, 'kind' => $kind, 'points' => $points,
            'reward' => mb_substr($reward, 0, 120), 'note' => mb_substr($note, 0, 200), 'by_user' => mb_substr($by, 0, 190)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    wallet_touch($m['code']); // el saldo se actualiza solo en Apple Wallet
    return loyalty_member_out(one("SELECT * FROM loyalty_members WHERE id=?", [$memberId]));
}

/** Suma por una visita. Si la última fue hace menos de min_minutes pide confirmación (para no sumar dos veces por error). */
function loyalty_add(array $club, int $memberId, ?int $points, string $note, string $by, bool $force): array
{
    $p = loyalty_program($club);
    if (!$p['enabled']) fail('La tarjeta del club está desactivada. Actívala en «Socios → Ajustes».');
    $m = loyalty_member($club, $memberId);
    $pts = $points === null ? $p['per_visit'] : max(1, min(1000, $points));
    if (!$force && $p['min_minutes'] && $m['last_visit_at'] && time() - strtotime($m['last_visit_at'] . ' UTC') < $p['min_minutes'] * 60) {
        $mins = max(1, (int) round((time() - strtotime($m['last_visit_at'] . ' UTC')) / 60));
        json_out(['confirm' => "A {$m['name']} ya se le sumó hace $mins min. ¿Sumar otra vez?"], 409);
    }
    return loyalty_move($club, $memberId, 'sumar', $pts, '', $note, $by);
}

function loyalty_redeem(array $club, int $memberId, int $rewardId, string $by): array
{
    loyalty_program($club);
    $r = one("SELECT * FROM loyalty_rewards WHERE id=? AND club_id=? AND active=1", [$rewardId, $club['id']]);
    if (!$r) fail('Ese premio ya no existe.');
    $m = loyalty_member($club, $memberId);
    if ((int) $m['points'] < (int) $r['cost']) fail("Le faltan " . ((int) $r['cost'] - (int) $m['points']) . " para «{$r['name']}».");
    return loyalty_move($club, $memberId, 'canjear', -(int) $r['cost'], $r['name'], '', $by);
}

function loyalty_stats(array $club): array
{
    loyalty_tables();
    $month = gmdate('Y-m-01 00:00:00');
    $ev = one("SELECT SUM(kind='sumar') visits, SUM(kind='canjear') redeemed, COUNT(DISTINCT CASE WHEN kind='sumar' THEN member_id END) active
               FROM loyalty_events WHERE club_id=? AND created_at>=?", [$club['id'], $month]);
    return ['members' => (int) one("SELECT COUNT(*) n FROM loyalty_members WHERE club_id=?", [$club['id']])['n'],
        'new_month' => (int) one("SELECT COUNT(*) n FROM loyalty_members WHERE club_id=? AND created_at>=?", [$club['id'], $month])['n'],
        'visits_month' => (int) ($ev['visits'] ?? 0), 'redeemed_month' => (int) ($ev['redeemed'] ?? 0), 'active_month' => (int) ($ev['active'] ?? 0)];
}

/** Últimos movimientos del club (para el panel). */
function loyalty_recent(array $club, int $limit = 15): array
{
    loyalty_tables();
    return array_map(fn($e) => ['member_id' => (int) $e['member_id'], 'name' => $e['name'], 'kind' => $e['kind'], 'points' => (int) $e['points'],
        'reward' => $e['reward'], 'by' => $e['by_user'], 'at' => gmdate('c', strtotime($e['created_at'] . ' UTC'))],
        all("SELECT e.*, m.name FROM loyalty_events e JOIN loyalty_members m ON m.id=e.member_id WHERE e.club_id=? ORDER BY e.id DESC LIMIT " . max(1, $limit), [$club['id']]));
}

/** Busca una tarjeta por su código (o por la URL completa que lleva el QR). */
function loyalty_by_code(string $raw): ?array
{
    loyalty_tables();
    if (preg_match('~/t/([A-Za-z0-9]{10})~', $raw, $mm)) $raw = $mm[1];
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '');
    if (strlen($code) !== 10) return null;
    return one("SELECT * FROM loyalty_members WHERE code=?", [$code]);
}

/** CSV de socios (punto y coma, para abrirlo bien en Excel en español). */
function loyalty_csv(array $club): never
{
    loyalty_tables();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="socios-' . $club['slug'] . '-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Nombre', 'Teléfono', 'Email', 'Saldo', 'Total acumulado', 'Visitas', 'Premios canjeados', 'Alta', 'Última visita', 'Código', 'Notas'], ';');
    foreach (all("SELECT * FROM loyalty_members WHERE club_id=? ORDER BY name", [$club['id']]) as $m) {
        $local = fn($v) => $v ? date('d/m/Y H:i', strtotime($v . ' UTC')) : '';
        $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v; // que Excel no lo lea como fórmula
        fputcsv($out, [$safe($m['name']), $m['phone'], $safe($m['email']), $m['points'], $m['total_points'], $m['visits'], $m['redeemed'],
            $local($m['created_at']), $local($m['last_visit_at']), $m['code'], $safe($m['notes'])], ';');
    }
    fclose($out);
    exit;
}

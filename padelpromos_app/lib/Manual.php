<?php
declare(strict_types=1);

// Huecos marcados a mano (o leídos de una captura con IA) para los clubs sin la API de Playtomic.
// Las tablas se crean solas la primera vez que se usan, así no hace falta volver a pasar install.php.

function manual_tables(): void
{
    static $done = false;
    if ($done) return;
    $sql = ["
        CREATE TABLE IF NOT EXISTS manual_slots (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          date DATE NOT NULL,
          court_id INT UNSIGNED NOT NULL,
          start_time CHAR(5) NOT NULL,
          source VARCHAR(10) NOT NULL DEFAULT 'manual',
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY (club_id, date),
          CONSTRAINT fk_manual_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS slot_templates (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          weekday TINYINT UNSIGNED NOT NULL,
          court_id INT UNSIGNED NOT NULL,
          start_time CHAR(5) NOT NULL,
          KEY (club_id, weekday),
          CONSTRAINT fk_tpl_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS ai_reads (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          club_id INT UNSIGNED NOT NULL,
          at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY (club_id, at),
          CONSTRAINT fk_aireads_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"];
    foreach ($sql as $x) db()->exec($x);
    $done = true;
}

const CAPTURE_READS_PER_DAY = 10;

function hm_to_min(string $hm): int
{
    [$h, $m] = array_map('intval', explode(':', $hm) + [0, 0]);
    return $h * 60 + $m;
}

function min_to_hm(int $m): string
{
    $m = (($m % 1440) + 1440) % 1440;
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

const GRID_STEP = 30; // las pistas se pueden empezar a reservar a en punto y a y media

/** Horas de inicio posibles: de la apertura al cierre, cada 30 minutos, siempre que el partido entero quepa. Minutos desde las 00:00. */
function slot_grid_minutes(array $club): array
{
    $open = hm_to_min($club['open_time']);
    $close = hm_to_min($club['close_time']);
    if ($close <= $open) $close += 1440; // cierra pasada la medianoche
    $len = max(30, (int) $club['slot_minutes']);
    $out = [];
    for ($t = $open; $t + $len <= $close && count($out) < 60; $t += GRID_STEP) $out[] = $t;
    return $out;
}

function slot_grid(array $club): array
{
    return array_map('min_to_hm', slot_grid_minutes($club));
}

/** Para hoy, las horas que ya han empezado no se pueden anunciar. */
function grid_past(array $club, string $date): array
{
    $tz = new DateTimeZone(cfg('timezone', 'Europe/Madrid'));
    $now = new DateTimeImmutable('now', $tz);
    if ($date !== $now->format('Y-m-d')) return [];
    $nowMin = (int) $now->format('G') * 60 + (int) $now->format('i');
    return array_values(array_map('min_to_hm', array_filter(slot_grid_minutes($club), fn($t) => $t < 1440 && $t < $nowMin)));
}

/** Solo se trabaja con los próximos 7 días (los mismos que salen en el panel). */
function valid_day(string $date): string
{
    $days = array_column(next_days(7), 'date');
    return in_array($date, $days, true) ? $date : $days[0];
}

function weekday_of(string $date): int
{
    return (int) (new DateTimeImmutable($date))->format('N'); // 1 = lunes … 7 = domingo
}

/** Limpia una lista de celdas [{court_id, from}] contra las pistas activas y la cuadrícula del club. */
function clean_cells(array $club, array $cells): array
{
    $courts = array_column(all("SELECT id FROM courts WHERE club_id=? AND active=1", [$club['id']]), 'id');
    $courts = array_map('intval', $courts);
    $grid = array_flip(slot_grid($club));
    $out = [];
    foreach (array_slice($cells, 0, 600) as $c) {
        if (!is_array($c)) continue;
        $court = (int) ($c['court_id'] ?? 0);
        $from = (string) ($c['from'] ?? '');
        if (!in_array($court, $courts, true) || !isset($grid[$from])) continue;
        $out["$court|$from"] = ['court_id' => $court, 'from' => $from];
    }
    return array_values($out);
}

function manual_cells(int $clubId, string $date): array
{
    manual_tables();
    return array_map(fn($r) => ['court_id' => (int) $r['court_id'], 'from' => $r['start_time']],
        all("SELECT court_id, start_time FROM manual_slots WHERE club_id=? AND date=? AND source<>'vacio' ORDER BY start_time, court_id", [$clubId, $date]));
}

function template_cells(int $clubId, int $weekday): array
{
    manual_tables();
    return array_map(fn($r) => ['court_id' => (int) $r['court_id'], 'from' => $r['start_time']],
        all("SELECT court_id, start_time FROM slot_templates WHERE club_id=? AND weekday=? ORDER BY start_time, court_id", [$clubId, $weekday]));
}

function save_manual_cells(array $club, string $date, array $cells, string $source = 'manual'): array
{
    manual_tables();
    $cells = clean_cells($club, $cells);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q("DELETE FROM manual_slots WHERE club_id=? AND date=?", [$club['id'], $date]);
        foreach ($cells as $c) {
            q("INSERT INTO manual_slots (club_id, date, court_id, start_time, source) VALUES (?,?,?,?,?)", [$club['id'], $date, $c['court_id'], $c['from'], $source]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $cells;
}

function save_template_cells(array $club, int $weekday, array $cells): array
{
    manual_tables();
    $cells = clean_cells($club, $cells);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q("DELETE FROM slot_templates WHERE club_id=? AND weekday=?", [$club['id'], $weekday]);
        foreach ($cells as $c) {
            q("INSERT INTO slot_templates (club_id, weekday, court_id, start_time) VALUES (?,?,?,?)", [$club['id'], $weekday, $c['court_id'], $c['from']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $cells;
}

/**
 * Huecos marcados a mano con la misma forma que free_gaps(): las franjas seguidas de una pista se juntan en un hueco.
 * @return list<array{court_id:int, court:string, kind:string, from:string, to:string, minutes:int}>
 */
function manual_gaps(array $club, string $date): array
{
    $cells = manual_cells((int) $club['id'], $date);
    if (!$cells) return [];
    $past = array_flip(grid_past($club, $date));
    $len = max(30, (int) $club['slot_minutes']);
    $courts = [];
    foreach (all("SELECT id, name, kind FROM courts WHERE club_id=? AND active=1", [$club['id']]) as $c) $courts[(int) $c['id']] = $c;
    $open = hm_to_min($club['open_time']);
    $by = [];
    foreach ($cells as $c) {
        if (!isset($courts[$c['court_id']]) || isset($past[$c['from']])) continue;
        $m = hm_to_min($c['from']);
        if ($m < $open) $m += 1440; // franjas pasada la medianoche
        $by[$c['court_id']][] = $m;
    }
    // Cada hora marcada es un partido [inicio, inicio + duración). Los que se tocan o se solapan forman un hueco.
    $out = [];
    foreach ($by as $courtId => $list) {
        sort($list);
        $s0 = $e0 = null;
        foreach ([...$list, null] as $m) {
            if ($m !== null && $s0 !== null && $m <= $e0) { $e0 = max($e0, $m + $len); continue; }
            if ($s0 !== null) {
                $out[] = ['court_id' => $courtId, 'court' => $courts[$courtId]['name'], 'kind' => $courts[$courtId]['kind'],
                    'from' => min_to_hm($s0), 'to' => min_to_hm($e0), 'minutes' => $e0 - $s0, 'sort' => $s0];
            }
            if ($m === null) break;
            $s0 = $m; $e0 = $m + $len;
        }
    }
    usort($out, fn($a, $b) => [$a['sort'], $a['court']] <=> [$b['sort'], $b['court']]);
    return array_map(function ($g) { unset($g['sort']); return $g; }, $out);
}

/** Respuesta completa de un día para el panel. Si el día está vacío y hay plantilla de ese día de la semana, la aplica. */
function manual_day(array $club, string $date): array
{
    $cells = manual_cells((int) $club['id'], $date);
    $wd = weekday_of($date);
    $tpl = template_cells((int) $club['id'], $wd);
    $fromTemplate = false;
    // La plantilla se aplica solo a un día que nunca se ha tocado (si el club lo vacía, queda una marca 'vacio' y se respeta).
    if (!$cells && $tpl && !one("SELECT id FROM manual_slots WHERE club_id=? AND date=? LIMIT 1", [$club['id'], $date])) {
        $cells = save_manual_cells($club, $date, $tpl, 'plantilla');
        $fromTemplate = (bool) $cells;
    }
    $yesterday = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
    return [
        'date' => $date,
        'grid' => slot_grid($club),
        'past' => grid_past($club, $date),
        'cells' => $cells,
        'weekday' => $wd,
        'has_template' => (bool) $tpl,
        'from_template' => $fromTemplate,
        'yesterday' => manual_cells((int) $club['id'], $yesterday),
        'gaps' => manual_gaps($club, $date),
        'reads_left' => capture_reads_left((int) $club['id']),
    ];
}

/** Guarda el día. Si se vacía del todo, deja una marca para que la plantilla no lo vuelva a rellenar. */
function manual_save_day(array $club, string $date, array $cells): array
{
    $cells = save_manual_cells($club, $date, $cells);
    if (!$cells) q("INSERT INTO manual_slots (club_id, date, court_id, start_time, source) VALUES (?,?,0,'',?)", [$club['id'], $date, 'vacio']);
    return $cells;
}

function capture_reads_left(int $clubId): int
{
    manual_tables();
    $n = (int) (one("SELECT COUNT(*) n FROM ai_reads WHERE club_id=? AND at > (UTC_TIMESTAMP() - INTERVAL 1 DAY)", [$clubId])['n'] ?? 0);
    return max(0, CAPTURE_READS_PER_DAY - $n);
}

/** Lee una captura de Playtomic con la IA y devuelve las celdas libres de la cuadrícula del club. */
function capture_to_cells(array $club, string $date, string $b64, string $mime): array
{
    manual_tables();
    if (capture_reads_left((int) $club['id']) <= 0) fail('Has usado las ' . CAPTURE_READS_PER_DAY . ' lecturas de captura de hoy. Marca los huecos a mano o prueba mañana.', 429);
    $courts = all("SELECT id, name, kind FROM courts WHERE club_id=? AND active=1 ORDER BY sort, id", [$club['id']]);
    if (!$courts) fail('Antes añade tus pistas en «Mi club».');
    q("INSERT INTO ai_reads (club_id, at) VALUES (?, UTC_TIMESTAMP())", [$club['id']]);

    $list = implode("\n", array_map(fn($c) => "- id {$c['id']}: {$c['name']} ({$c['kind']})", $courts));
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['es_cuadrante', 'huecos'],
        'properties' => [
            'es_cuadrante' => ['type' => 'boolean', 'description' => 'true si la imagen muestra reservas o disponibilidad de pistas'],
            'huecos' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['pista_id', 'inicio', 'fin'],
                'properties' => [
                    'pista_id' => ['type' => 'integer', 'description' => 'id de la lista de pistas del club'],
                    'inicio' => ['type' => 'string', 'description' => 'HH:MM'],
                    'fin' => ['type' => 'string', 'description' => 'HH:MM'],
                ]]],
        ]];
    $text = "Esta es una captura del cuadrante de reservas de un club de pádel (normalmente Playtomic Manager o la app de Playtomic) para el día $date.\n"
        . "Pistas del club:\n$list\n\n"
        . "El club abre a las {$club['open_time']} y cierra a las {$club['close_time']}. Los partidos duran {$club['slot_minutes']} minutos.\n"
        . "Devuelve los tramos LIBRES (sin reserva ni bloqueo) de cada pista, con su hora de inicio y de fin. "
        . "Relaciona cada columna o fila de la captura con el id de la pista de la lista aunque el nombre no sea idéntico (\"P2\" = \"Pista 2\"). "
        . "Si una pista de la captura no está en la lista, ignórala. Si la imagen no es un cuadrante de pistas, pon es_cuadrante=false y huecos vacío.";
    $data = ai_json(
        [['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]], ['type' => 'text', 'text' => $text]],
        $schema,
        'Lees cuadrantes de reservas de pistas de pádel con exactitud. Nunca inventes huecos que no se vean. Ignora nombres de jugadores y cualquier dato personal: no los repitas.',
        'low',
        4000
    );
    if (empty($data['es_cuadrante'])) return ['cells' => [], 'not_grid' => true];

    $ids = array_map(fn($c) => (int) $c['id'], $courts);
    $step = max(30, (int) $club['slot_minutes']); // duración del partido: el hueco libre tiene que caber entero
    $open = hm_to_min($club['open_time']);
    $cells = [];
    foreach ((array) ($data['huecos'] ?? []) as $h) {
        $court = (int) ($h['pista_id'] ?? 0);
        if (!in_array($court, $ids, true)) continue;
        if (!preg_match('/^\d{1,2}:\d{2}$/', (string) ($h['inicio'] ?? '')) || !preg_match('/^\d{1,2}:\d{2}$/', (string) ($h['fin'] ?? ''))) continue;
        $a = hm_to_min($h['inicio']);
        $b = hm_to_min($h['fin']);
        if ($a < $open) $a += 1440;
        if ($b <= $a) $b += 1440;
        foreach (slot_grid_minutes($club) as $t) {
            if ($t >= $a && $t + $step <= $b) $cells[] = ['court_id' => $court, 'from' => min_to_hm($t)];
        }
    }
    return ['cells' => clean_cells($club, $cells), 'not_grid' => false];
}

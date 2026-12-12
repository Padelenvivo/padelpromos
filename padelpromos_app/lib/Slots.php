<?php
declare(strict_types=1);

// Huecos libres por pista para un día, a partir de las reservas leídas de Playtomic.

/**
 * @return list<array{court_id:int, court:string, kind:string, from:string, to:string, minutes:int}>
 */
function free_gaps(array $club, string $date): array
{
    $tz = new DateTimeZone(cfg('timezone', 'Europe/Madrid'));
    $open = new DateTimeImmutable("$date {$club['open_time']}", $tz);
    $close = new DateTimeImmutable("$date {$club['close_time']}", $tz);
    if ($close <= $open) $close = $close->modify('+1 day'); // clubs que cierran pasada la medianoche
    $start = max($open->getTimestamp(), round_up_30(time()));
    $end = $close->getTimestamp();
    $min = max(60, (int) $club['slot_minutes']);
    if ($end - $start < $min * 60) return [];

    $courts = all("SELECT id, name, kind, pt_resource_id FROM courts WHERE club_id=? AND active=1 ORDER BY sort, id", [$club['id']]);
    $busy = [];
    foreach (all(
        "SELECT resource_id, starts_at, ends_at FROM bookings WHERE club_id=? AND ends_at > ? AND starts_at < ? ORDER BY starts_at",
        [$club['id'], gmdate('Y-m-d H:i:s', $start), gmdate('Y-m-d H:i:s', $end)]
    ) as $b) {
        $busy[$b['resource_id']][] = [strtotime($b['starts_at'] . ' UTC'), strtotime($b['ends_at'] . ' UTC')];
    }

    $out = [];
    foreach ($courts as $c) {
        $cursor = $start;
        $list = $busy[$c['pt_resource_id']] ?? [];
        $list[] = [$end, $end];
        foreach ($list as [$bs, $be]) {
            $gapEnd = min($bs, $end);
            if ($gapEnd - $cursor >= $min * 60) {
                $out[] = [
                    'court_id' => (int) $c['id'],
                    'court' => $c['name'],
                    'kind' => $c['kind'],
                    'from' => local_hm($cursor, $tz),
                    'to' => local_hm($gapEnd, $tz),
                    'minutes' => intdiv($gapEnd - $cursor, 60),
                ];
            }
            $cursor = max($cursor, $be);
            if ($cursor >= $end) break;
        }
    }
    usort($out, fn($a, $b) => [$a['from'], $a['court']] <=> [$b['from'], $b['court']]);
    return $out;
}

function round_up_30(int $ts): int
{
    return (int) (ceil($ts / 1800) * 1800);
}

function local_hm(int $ts, DateTimeZone $tz): string
{
    return (new DateTimeImmutable("@$ts"))->setTimezone($tz)->format('H:i');
}

/** Próximos 7 días (fecha local) con su nombre. */
function next_days(int $n = 7): array
{
    $tz = new DateTimeZone(cfg('timezone', 'Europe/Madrid'));
    $names = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $d = new DateTimeImmutable('today', $tz);
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $x = $d->modify("+$i day");
        $out[] = ['date' => $x->format('Y-m-d'), 'name' => $i === 0 ? 'hoy' : ($i === 1 ? 'mañana' : $names[(int) $x->format('w')]), 'weekday' => $names[(int) $x->format('w')], 'day' => (int) $x->format('j')];
    }
    return $out;
}

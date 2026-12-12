<?php
declare(strict_types=1);

// Playtomic · API oficial para clubs (solo lectura): https://third-party.playtomic.io/
// El club crea las credenciales en Playtomic Manager → Settings → Developer tools.
// Pedimos un token y leemos las reservas de pádel de los próximos días. Nunca escribimos en Playtomic.
// Límite de Playtomic: 400 peticiones / 10 min por credencial; cada lectura usa 2-3.

function pt_api(): string
{
    return rtrim((string) cfg('playtomic_api', 'https://thirdparty.playtomic.io/api/v1'), '/');
}
const PT_DAYS_AHEAD = 8;
const PT_HOURS_BACK = 3;
const PT_PAGE = 200;

/** Playtomic usa fechas UTC sin zona: YYYY-MM-DDTHH:MM:SS */
function pt_date(int $ts): string
{
    return gmdate('Y-m-d\TH:i:s', $ts);
}

function pt_ts(string $s): int
{
    return (int) strtotime(preg_match('/(Z|[+-]\d\d:?\d\d)$/i', $s) ? $s : $s . 'Z');
}

/** Petición HTTP con reintentos ante 429 (1s, 2s, 4s, 8s, como recomienda Playtomic). */
function pt_call(string $method, string $url, ?array $json = null, ?string $token = null): array
{
    for ($i = 0; ; $i++) {
        $ch = curl_init($url);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($token) $headers[] = "Authorization: Bearer $token";
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($json !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new RuntimeException("No se pudo conectar con Playtomic ($err)");
        if ($status !== 429 || $i >= 4) return [$status, (string) $body];
        sleep(2 ** $i);
    }
}

function pt_token(string $clientId, string $secret): string
{
    [$st, $body] = pt_call('POST', pt_api() . '/oauth/token', ['client_id' => $clientId, 'secret' => $secret]);
    if ($st === 401) throw new RuntimeException('Playtomic rechaza las claves. Revisa Client ID y secreto.');
    if ($st < 200 || $st >= 300) throw new RuntimeException("Playtomic (token): HTTP $st");
    $j = json_decode($body, true);
    if (empty($j['token'])) throw new RuntimeException('Playtomic no devolvió token');
    return $j['token'];
}

/** @return list<array{resource:string, starts:int, ends:int}> reservas futuras (timestamps UTC) */
function pt_bookings(string $token, string $tenant): array
{
    $from = time() - PT_HOURS_BACK * 3600;
    $to = time() + PT_DAYS_AHEAD * 86400;
    $out = [];
    for ($page = 0; $page < 50; $page++) {
        $qs = http_build_query([
            'tenant_id' => $tenant,
            'start_booking_date' => pt_date($from),
            'end_booking_date' => pt_date($to),
            'sport_id' => 'PADEL',
            'page' => $page,
            'size' => PT_PAGE,
        ]);
        [$st, $body] = pt_call('GET', pt_api() . "/bookings?$qs", null, $token);
        if ($st === 401 || $st === 403) throw new RuntimeException('Playtomic deniega las reservas: revisa el Tenant ID y que la API esté incluida en el plan del club.');
        if ($st < 200 || $st >= 300) throw new RuntimeException("Playtomic (reservas): HTTP $st " . mb_substr($body, 0, 100));
        $j = json_decode($body, true);
        $list = array_is_list($j ?? []) ? ($j ?? []) : ($j['data'] ?? []);
        foreach ($list as $b) {
            if (!empty($b['is_canceled']) || ($b['status'] ?? '') === 'CANCELED') continue;
            if (empty($b['resource_id']) || empty($b['booking_start_date'])) continue;
            $st0 = pt_ts($b['booking_start_date']);
            $en = !empty($b['booking_end_date'])
                ? pt_ts($b['booking_end_date'])
                : $st0 + intdiv((int) ($b['duration'] ?? 0), 1000);
            if ($en <= $st0 || $en < time()) continue;
            $out[] = ['resource' => (string) $b['resource_id'], 'starts' => $st0, 'ends' => $en];
        }
        if (count($list) < PT_PAGE) break;
    }
    return $out;
}

/**
 * Lee Playtomic para un club y guarda sus reservas. Añade como pistas nuevas los resource_id que no conocíamos.
 * @return array{ok:bool, bookings?:int, new_courts?:int, error?:string}
 */
function pt_sync_club(array $club): array
{
    try {
        $secret = decrypt_secret($club['pt_secret_enc']);
        if (!$club['pt_tenant_id'] || !$club['pt_client_id'] || !$secret) throw new RuntimeException('Faltan las claves de Playtomic');
        $rows = pt_bookings(pt_token($club['pt_client_id'], $secret), $club['pt_tenant_id']);

        db()->beginTransaction();
        q("DELETE FROM bookings WHERE club_id=?", [$club['id']]);
        $ins = db()->prepare("INSERT INTO bookings (club_id, resource_id, starts_at, ends_at) VALUES (?,?,?,?)");
        foreach ($rows as $r) $ins->execute([$club['id'], $r['resource'], gmdate('Y-m-d H:i:s', $r['starts']), gmdate('Y-m-d H:i:s', $r['ends'])]);

        $known = array_column(all("SELECT pt_resource_id FROM courts WHERE club_id=?", [$club['id']]), 'pt_resource_id');
        $n = count($known);
        $new = 0;
        foreach (array_unique(array_column($rows, 'resource')) as $res) {
            if (in_array($res, $known, true)) continue;
            $n++;
            $new++;
            insert('courts', ['club_id' => $club['id'], 'pt_resource_id' => $res, 'name' => "Pista $n", 'kind' => 'cubierta', 'sort' => $n]);
        }
        q("UPDATE clubs SET last_sync_at=UTC_TIMESTAMP(), last_sync_error='' WHERE id=?", [$club['id']]);
        db()->commit();
        return ['ok' => true, 'bookings' => count($rows), 'new_courts' => $new];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        $msg = mb_substr($e->getMessage(), 0, 250);
        q("UPDATE clubs SET last_sync_at=UTC_TIMESTAMP(), last_sync_error=? WHERE id=?", [$msg, $club['id']]);
        return ['ok' => false, 'error' => $msg];
    }
}

function pt_enabled(array $club): bool
{
    return $club['pt_tenant_id'] !== '' && $club['pt_client_id'] !== '' && !empty($club['pt_secret_enc']);
}

/** Lee Playtomic si la última lectura es más antigua que sync_every_minutes (sirve aunque no haya cron). */
function pt_sync_if_due(array $club): array
{
    if (!pt_enabled($club)) return $club;
    $every = (int) cfg('sync_every_minutes', 10) * 60;
    $last = $club['last_sync_at'] ? strtotime($club['last_sync_at'] . ' UTC') : 0;
    if (time() - $last >= $every) {
        pt_sync_club($club);
        $club = one("SELECT * FROM clubs WHERE id=?", [$club['id']]);
    }
    return $club;
}

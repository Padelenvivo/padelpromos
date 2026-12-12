<?php
declare(strict_types=1);

// Datos de club que se pueden enviar al navegador (nunca las claves de Playtomic).
function club_public(array $c, bool $full = false): array
{
    $out = [
        'id' => (int) $c['id'], 'slug' => $c['slug'], 'name' => $c['name'], 'city' => $c['city'], 'phone' => $c['phone'],
        'color_accent' => $c['color_accent'], 'color_bg' => $c['color_bg'], 'logo' => $c['logo'],
        'url_booking' => $c['url_booking'], 'url_whatsapp' => $c['url_whatsapp'], 'url_instagram' => $c['url_instagram'],
        'url_maps' => $c['url_maps'], 'url_web' => $c['url_web'], 'url_tournaments' => $c['url_tournaments'],
    ];
    if ($full) {
        $out += [
            'email' => $c['email'], 'plan' => $c['plan'], 'status' => $c['status'], 'trial_until' => $c['trial_until'],
            'open_time' => $c['open_time'], 'close_time' => $c['close_time'], 'slot_minutes' => (int) $c['slot_minutes'],
            'public_page' => (bool) $c['public_page'],
            'playtomic' => pt_enabled($c), 'pt_tenant_id' => $c['pt_tenant_id'], 'pt_client_id' => $c['pt_client_id'],
            'last_sync_at' => $c['last_sync_at'] ? gmdate('c', strtotime($c['last_sync_at'] . ' UTC')) : null,
            'last_sync_error' => $c['last_sync_error'],
        ];
    }
    return $out;
}

function club_courts(int $clubId): array
{
    return array_map(fn($r) => ['id' => (int) $r['id'], 'pt_resource_id' => $r['pt_resource_id'], 'name' => $r['name'], 'kind' => $r['kind'], 'active' => (bool) $r['active']],
        all("SELECT * FROM courts WHERE club_id=? ORDER BY sort, id", [$clubId]));
}

/** Guarda las pistas enviadas desde el panel: [{id?, name, kind, pt_resource_id, active}] */
function save_courts(int $clubId, array $list): void
{
    $keep = [];
    foreach (array_slice($list, 0, 40) as $i => $c) {
        if (!is_array($c)) continue;
        $row = [
            'name' => s('name', 80, $c) ?: 'Pista ' . ($i + 1),
            'kind' => in_array($c['kind'] ?? '', ['cubierta', 'descubierta', 'panorámica', 'individual'], true) ? $c['kind'] : 'cubierta',
            'pt_resource_id' => s('pt_resource_id', 80, $c),
            'active' => empty($c['active']) ? 0 : 1,
            'sort' => $i,
        ];
        $id = (int) ($c['id'] ?? 0);
        if ($id && one("SELECT id FROM courts WHERE id=? AND club_id=?", [$id, $clubId])) {
            update('courts', $id, $row);
        } else {
            $id = insert('courts', $row + ['club_id' => $clubId]);
        }
        $keep[] = $id;
    }
    $keep = $keep ?: [0];
    q("DELETE FROM courts WHERE club_id=? AND id NOT IN (" . implode(',', array_map('intval', $keep)) . ")", [$clubId]);
}

/** Campos de club editables por el propio club. */
function club_fields_from_body(): array
{
    $b = body();
    $f = [];
    foreach (['name' => 160, 'city' => 120, 'phone' => 40] as $k => $max) if (array_key_exists($k, $b)) $f[$k] = s($k, $max);
    if (isset($f['name']) && $f['name'] === '') unset($f['name']);
    if (array_key_exists('color_accent', $b)) $f['color_accent'] = color_or(s('color_accent', 7), '#E4F53B');
    if (array_key_exists('color_bg', $b)) $f['color_bg'] = color_or(s('color_bg', 7), '#1652F0');
    foreach (['url_booking', 'url_whatsapp', 'url_instagram', 'url_maps', 'url_web', 'url_tournaments'] as $k) {
        if (array_key_exists($k, $b)) $f[$k] = url_or_empty(s($k, 255));
    }
    foreach (['open_time', 'close_time'] as $k) {
        if (array_key_exists($k, $b) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', s($k, 5))) $f[$k] = s($k, 5);
    }
    if (array_key_exists('slot_minutes', $b)) $f['slot_minutes'] = in_array((int) $b['slot_minutes'], [60, 90, 120], true) ? (int) $b['slot_minutes'] : 90;
    if (array_key_exists('public_page', $b)) $f['public_page'] = empty($b['public_page']) ? 0 : 1;
    return $f;
}

/** Guarda las claves de Playtomic (el secreto solo si se envía uno nuevo). */
function playtomic_fields_from_body(): array
{
    $b = body();
    $f = [];
    if (array_key_exists('pt_tenant_id', $b)) $f['pt_tenant_id'] = s('pt_tenant_id', 80);
    if (array_key_exists('pt_client_id', $b)) $f['pt_client_id'] = s('pt_client_id', 190);
    $secret = s('pt_secret', 500);
    if ($secret !== '') $f['pt_secret_enc'] = encrypt_secret($secret);
    if (!empty($b['pt_clear'])) $f = ['pt_tenant_id' => '', 'pt_client_id' => '', 'pt_secret_enc' => null];
    return $f;
}

/** Sube el logo (PNG, JPG, WEBP o SVG no; máx. 2 MB) a public_html/media/logos y devuelve la ruta pública. */
function save_logo(int $clubId): string
{
    $f = $_FILES['logo'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail('No se recibió el logo');
    if ($f['size'] > 2 * 1024 * 1024) fail('El logo no puede pasar de 2 MB');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) fail('Formato no válido: usa PNG, JPG o WEBP');
    $dir = media_dir() . '/logos';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = "club{$clubId}-" . bin2hex(random_bytes(4)) . ".$ext";
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) fail('No se pudo guardar el logo', 500);
    $old = one("SELECT logo FROM clubs WHERE id=?", [$clubId])['logo'] ?? '';
    if ($old && str_starts_with($old, '/media/logos/')) @unlink(media_dir() . '/logos/' . basename($old));
    q("UPDATE clubs SET logo=? WHERE id=?", ["/media/logos/$name", $clubId]);
    return "/media/logos/$name";
}

function media_dir(): string
{
    return rtrim((string) cfg('media_dir', defined('PP_WEB') ? PP_WEB . '/media' : dirname(PP_ROOT) . '/public_html/media'), '/');
}

function packs_this_month(int $clubId): int
{
    return (int) (one("SELECT COUNT(*) n FROM packs WHERE club_id=? AND created_at >= ?", [$clubId, gmdate('Y-m-01 00:00:00')])['n'] ?? 0);
}

function plan_pack_limit(string $plan): ?int
{
    $p = cfg("plans.$plan");
    return is_array($p) ? ($p['packs'] ?? null) : 5;
}

function unique_slug(string $name, int $exceptId = 0): string
{
    $base = slugify($name);
    $slug = $base;
    for ($i = 2; one("SELECT id FROM clubs WHERE slug=? AND id<>?", [$slug, $exceptId]); $i++) $slug = "$base-$i";
    return $slug;
}

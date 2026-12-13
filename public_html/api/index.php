<?php
// PadelPromos · API (una sola entrada: /api/?a=accion)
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
define('PP_WEB', dirname(__DIR__));
require pp_app_dir(dirname(__DIR__, 2)) . '/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$a = preg_replace('/[^a-z_]/', '', $_GET['a'] ?? '');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
start_session();
if ($post && !in_array($a, ['lead', 'link_click', 'wallet_ws'], true)) csrf_check();

try {
    switch ($a) {

        // ───────────── Público ─────────────
        case 'me':
            $out = ['csrf' => $_SESSION['csrf'], 'admin' => null, 'club' => null];
            if (!empty($_SESSION['admin'])) $out['admin'] = one("SELECT id, email, name FROM admins WHERE id=?", [$_SESSION['admin']]);
            if (!empty($_SESSION['club'])) {
                $u = one("SELECT u.id, u.email, u.name, c.name club FROM club_users u JOIN clubs c ON c.id=u.club_id WHERE u.id=?", [$_SESSION['club']]);
                $out['club'] = $u;
            }
            json_out($out);

        case 'lead':
            if (!$post) fail('Método no permitido', 405);
            if (s('web', 50) !== '') json_out(['ok' => true]); // campo trampa para bots
            if (too_many_attempts('lead:' . client_ip())) fail('Hemos recibido varias solicitudes. Te contactamos pronto.', 429);
            $name = s('name', 120);
            $email = s('email', 190);
            $phone = s('phone', 40);
            if ($name === '' || ($phone === '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) fail('Déjanos tu nombre y un teléfono o email.');
            note_attempt('lead:' . client_ip());
            $id = insert('leads', ['name' => $name, 'club' => s('club', 160), 'city' => s('city', 120), 'phone' => $phone,
                'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '', 'platform' => s('platform', 40), 'message' => s('message', 2000)]);
            if ($to = cfg('lead_notify')) {
                $rows = ['Nombre' => $name, 'Club' => s('club', 160), 'Ciudad' => s('city', 120), 'Teléfono' => $phone, 'Email' => $email, 'Plataforma' => s('platform', 40)];
                $html = '<p><b>Nueva solicitud de demo</b></p><p>' . implode('<br>', array_map(fn($k, $v) => $k . ': ' . htmlspecialchars($v, ENT_QUOTES), array_keys($rows), $rows))
                    . '</p><p>' . nl2br(htmlspecialchars(s('message', 2000), ENT_QUOTES)) . '</p>';
                send_mail((string) $to, 'Nueva solicitud de demo: ' . s('club', 160), $html, filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null);
            }
            json_out(['ok' => true, 'id' => $id]);

        case 'public_club':
            $c = one("SELECT * FROM clubs WHERE slug=? AND public_page=1 AND status IN ('activo','prueba')", [s('slug', 80, $_GET)]);
            if (!$c) fail('Club no encontrado', 404);
            $c = pt_sync_if_due($c);
            $days = array_slice(next_days(2), 0, 2);
            foreach ($days as &$d) $d['gaps'] = pt_enabled($c) ? free_gaps($c, $d['date']) : manual_gaps($c, $d['date']);
            unset($d);
            $manual = !pt_enabled($c) && array_filter(array_column($days, 'gaps'));
            $page = link_page($c);
            if (empty($_GET['r'])) link_hit((int) $c['id']); // visita (las recargas automáticas no cuentan)
            json_out(['club' => club_public($c), 'live' => pt_enabled($c), 'manual' => (bool) $manual, 'days' => $days,
                'page' => $page, 'links' => array_map(fn($l) => ['id' => $l['id'], 'title' => $l['title'], 'url' => $l['url'], 'icon' => $l['icon'], 'highlight' => $l['highlight']],
                    club_links((int) $c['id'], true)),
                'updated' => $c['last_sync_at'] ? gmdate('c', strtotime($c['last_sync_at'] . ' UTC')) : null]);

        case 'link_click':
            // Lo envía la página del club con sendBeacon al pulsar un enlace (sin sesión ni CSRF: solo suma un clic).
            if (!$post) fail('Método no permitido', 405);
            $c = one("SELECT id FROM clubs WHERE slug=? AND public_page=1", [s('slug', 80)]);
            if ($c && (int) s('l', 12) > 0) link_hit((int) $c['id'], (int) s('l', 12));
            json_out(['ok' => true]);

        case 'wallet_ws':
            // Servicio web de Apple Wallet: /wallet/v1/... (lo usan los iPhone, no el navegador)
            wallet_web_service(preg_replace('~^v1/~', '', (string) ($_GET['p'] ?? '')));

        case 'wallet_pass':
            // Descarga del pase de Apple Wallet de una tarjeta (/api/?a=wallet_pass&code=…)
            $m = loyalty_by_code(s('code', 80, $_GET));
            if (!$m || !one("SELECT id FROM clubs WHERE id=? AND status IN ('activo','prueba')", [$m['club_id']])) fail('Tarjeta no encontrada', 404);
            wallet_send_pass($m);

        case 'card':
            // Tarjeta de fidelización /t/CÓDIGO. Si quien la abre tiene la sesión del panel de ese club, puede sumar y canjear.
            $m = loyalty_by_code(s('code', 80, $_GET));
            if (!$m) fail('Tarjeta no encontrada', 404);
            $c = one("SELECT * FROM clubs WHERE id=? AND status IN ('activo','prueba')", [$m['club_id']]);
            if (!$c) fail('Tarjeta no disponible', 404);
            $prog = loyalty_program($c);
            $staff = card_staff($c);
            $pub = loyalty_member_out($m);
            $out = ['club' => club_public($c), 'program' => ['name' => $prog['name'], 'unit' => $prog['unit'], 'per_visit' => $prog['per_visit'], 'enabled' => $prog['enabled'],
                    'terms' => $prog['terms'], 'rewards' => array_values(array_filter($prog['rewards'], fn($r) => $r['active']))],
                'member' => ['id' => $pub['id'], 'code' => $pub['code'], 'name' => $pub['name'], 'points' => $pub['points'], 'visits' => $pub['visits'],
                    'redeemed' => $pub['redeemed'], 'url' => $pub['url'], 'created_at' => $pub['created_at'], 'last_visit_at' => $pub['last_visit_at']],
                'events' => array_map(fn($e) => array_diff_key($e, ['by' => 1, 'note' => 1]), loyalty_events((int) $m['id'], 10)),
                'staff' => $staff ? ['name' => $staff['name'] ?: $staff['email']] : null, 'wallet' => wallet_enabled()];
            if ($staff) $out['csrf'] = $_SESSION['csrf'];
            json_out($out);

        case 'story_day':
            // Enlace del email de cada mañana: abre la story del día sin iniciar sesión (enlace firmado y con caducidad).
            $tk = story_token_check(s('t', 200, $_GET));
            if (!$tk) fail('Este enlace ha caducado. Abre tu panel para crear la story de hoy.', 410);
            [$id, $date] = $tk;
            $c = one("SELECT * FROM clubs WHERE id=? AND status IN ('activo','prueba')", [$id]);
            if (!$c) fail('Club no encontrado', 404);
            $m = morning_get($c);
            json_out(['club' => club_public($c), 'date' => $date, 'day' => day_label($date), 'style' => $m['style'], 'gaps' => day_gaps($c, $date)]);

        // ───────────── Acceso ─────────────
        case 'login':
            $kind = s('kind', 10) === 'admin' ? 'admin' : 'club';
            login($kind, s('email', 190), (string) (body()['password'] ?? ''));
            json_out(['ok' => true, 'csrf' => $_SESSION['csrf']]);

        case 'logout':
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            json_out(['ok' => true, 'csrf' => $_SESSION['csrf']]);

        // ───────────── Panel del club ─────────────
        case 'club':
            ['user' => $u, 'club' => $c] = require_club();
            $limit = plan_pack_limit($c['plan']);
            json_out(['user' => $u, 'club' => club_public($c, true), 'courts' => club_courts((int) $c['id']), 'days' => next_days(7),
                'plan' => cfg("plans.{$c['plan']}.name", $c['plan']), 'packs_used' => packs_this_month((int) $c['id']), 'packs_limit' => $limit,
                'ai' => cfg('anthropic_api_key') !== '', 'morning' => morning_get($c)]);

        case 'morning_save':
            ['club' => $c] = require_club();
            json_out(['ok' => true, 'morning' => morning_save($c, body())]);

        case 'morning_test':
            ['club' => $c] = require_club();
            $k = 'morning_test:' . $c['id'];
            if (too_many_attempts($k)) fail('Ya has enviado varias pruebas. Espera 15 minutos.', 429);
            note_attempt($k);
            $r = morning_send($c, true);
            if (!$r['ok']) fail($r['error']);
            json_out(['ok' => true, 'sent' => $r['sent'], 'to' => morning_recipients($c)]);

        case 'club_save':
            ['club' => $c] = require_club();
            update('clubs', (int) $c['id'], club_fields_from_body());
            if (isset(body()['courts']) && is_array(body()['courts'])) save_courts((int) $c['id'], body()['courts']);
            $c = one("SELECT * FROM clubs WHERE id=?", [$c['id']]);
            json_out(['ok' => true, 'club' => club_public($c, true), 'courts' => club_courts((int) $c['id'])]);

        case 'club_logo':
            ['club' => $c] = require_club();
            json_out(['ok' => true, 'logo' => save_logo((int) $c['id'])]);

        case 'club_playtomic':
            ['club' => $c] = require_club();
            update('clubs', (int) $c['id'], playtomic_fields_from_body());
            $c = one("SELECT * FROM clubs WHERE id=?", [$c['id']]);
            $res = pt_enabled($c) ? pt_sync_club($c) : ['ok' => true, 'skipped' => true];
            $c = one("SELECT * FROM clubs WHERE id=?", [$c['id']]);
            json_out(['result' => $res, 'club' => club_public($c, true), 'courts' => club_courts((int) $c['id'])]);

        case 'slots':
            ['club' => $c] = require_club();
            $date = s('date', 10, $_GET);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = next_days(1)[0]['date'];
            $c = pt_sync_if_due($c);
            json_out(['date' => $date, 'live' => pt_enabled($c), 'gaps' => pt_enabled($c) ? free_gaps($c, $date) : manual_gaps($c, $date),
                'last_sync_at' => $c['last_sync_at'] ? gmdate('c', strtotime($c['last_sync_at'] . ' UTC')) : null,
                'last_sync_error' => $c['last_sync_error']]);

        // Huecos a mano / captura (clubs sin la API de Playtomic)
        case 'manual_get':
            ['club' => $c] = require_club();
            json_out(manual_day($c, valid_day(s('date', 10, $_GET))));

        case 'manual_save':
            ['club' => $c] = require_club();
            $date = valid_day(s('date', 10));
            manual_save_day($c, $date, (array) (body()['cells'] ?? []));
            json_out(['ok' => true, 'cells' => manual_cells((int) $c['id'], $date), 'gaps' => manual_gaps($c, $date)]);

        case 'manual_template':
            ['club' => $c] = require_club();
            $date = valid_day(s('date', 10));
            $cells = save_template_cells($c, weekday_of($date), (array) (body()['cells'] ?? []));
            json_out(['ok' => true, 'saved' => count($cells)]);

        case 'capture_read':
            ['club' => $c] = require_club();
            $date = valid_day(s('date', 10, $_POST));
            $f = $_FILES['captura'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail('No se recibió la captura');
            if ($f['size'] > 5 * 1024 * 1024) fail('La captura no puede pasar de 5 MB');
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) fail('Sube la captura en PNG, JPG o WEBP');
            $r = capture_to_cells($c, $date, base64_encode((string) file_get_contents($f['tmp_name'])), $mime);
            @unlink($f['tmp_name']); // la imagen no se guarda
            json_out($r + ['reads_left' => capture_reads_left((int) $c['id'])]);

        case 'sync_now':
            ['club' => $c] = require_club();
            if (!pt_enabled($c)) fail('Conecta antes tu Playtomic en «Mi club».');
            if ($c['last_sync_at'] && time() - strtotime($c['last_sync_at'] . ' UTC') < 60) json_out(['result' => ['ok' => true, 'recent' => true]]);
            json_out(['result' => pt_sync_club($c)]);

        case 'pack_generate':
            ['club' => $c] = require_club();
            $limit = plan_pack_limit($c['plan']);
            if ($limit !== null && packs_this_month((int) $c['id']) >= $limit) fail("Has usado los $limit packs de este mes de tu plan. Pásate a Club para tenerlos ilimitados.", 402);
            $t = [];
            foreach (['nombre' => 160, 'fechas' => 120, 'categorias' => 300, 'precio' => 120, 'premios' => 400, 'patrocinadores' => 300, 'enlace' => 300, 'extra' => 800] as $k => $max) $t[$k] = s($k, $max);
            if ($t['nombre'] === '' || $t['fechas'] === '') fail('Pon al menos el nombre del torneo y las fechas.');
            $tones = ['cercano', 'profesional', 'deportivo', 'urgente', 'premium', 'juvenil'];
            $tone = in_array(s('tono', 20), $tones, true) ? s('tono', 20) : 'cercano';
            $pieces = array_filter((array) (body()['piezas'] ?? []), 'is_string');
            $out = ai_pack($c, $t, $pieces, $tone);
            $id = insert('packs', ['club_id' => $c['id'], 'title' => $t['nombre'], 'input_json' => json_encode($t + ['tono' => $tone], JSON_UNESCAPED_UNICODE), 'output_json' => json_encode($out, JSON_UNESCAPED_UNICODE)]);
            json_out(['id' => $id, 'pack' => $out]);

        case 'packs':
            ['club' => $c] = require_club();
            $rows = all("SELECT id, title, input_json, output_json, created_at FROM packs WHERE club_id=? ORDER BY id DESC LIMIT 20", [$c['id']]);
            json_out(['packs' => array_map(fn($r) => ['id' => (int) $r['id'], 'title' => $r['title'], 'input' => json_decode($r['input_json'], true),
                'pack' => json_decode($r['output_json'], true), 'created_at' => gmdate('c', strtotime($r['created_at'] . ' UTC'))], $rows)]);

        case 'poster_read':
            require_club();
            $f = $_FILES['cartel'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail('No se recibió el cartel');
            if ($f['size'] > 8 * 1024 * 1024) fail('El cartel no puede pasar de 8 MB');
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'application/pdf'], true)) fail('Sube el cartel en JPG, PNG, WEBP o PDF');
            json_out(['fields' => ai_read_poster(base64_encode((string) file_get_contents($f['tmp_name'])), $mime)]);

        // Multienlace (página /c/slug)
        case 'links_get':
            ['club' => $c] = require_club();
            json_out(['page' => link_page($c), 'links' => club_links((int) $c['id']), 'stats' => link_stats((int) $c['id'], 30),
                'url' => rtrim((string) cfg('app_url', ''), '/') . '/c/' . $c['slug'], 'public_page' => (bool) $c['public_page']]);

        case 'links_save':
            ['club' => $c] = require_club();
            links_save($c, body());
            if (array_key_exists('public_page', body())) update('clubs', (int) $c['id'], ['public_page' => empty(body()['public_page']) ? 0 : 1]);
            json_out(['ok' => true, 'page' => link_page($c), 'links' => club_links((int) $c['id'])]);

        // Fidelización
        case 'loyalty_get':
            ['club' => $c] = require_club();
            json_out(['program' => loyalty_program($c), 'stats' => loyalty_stats($c), 'recent' => loyalty_recent($c)]);

        case 'loyalty_program_save':
            ['club' => $c] = require_club();
            json_out(['ok' => true, 'program' => loyalty_program_save($c, body())]);

        case 'loyalty_members':
            ['club' => $c] = require_club();
            json_out(loyalty_members($c, s('q', 80, $_GET), 50, (int) ($_GET['offset'] ?? 0), s('order', 10, $_GET)));

        case 'loyalty_member':
            ['club' => $c] = require_club();
            $m = loyalty_member($c, (int) ($_GET['id'] ?? 0));
            json_out(['member' => loyalty_member_out($m), 'events' => loyalty_events((int) $m['id'], 50)]);

        case 'loyalty_find':
            ['club' => $c] = require_club();
            $m = loyalty_by_code(s('code', 200, $_GET));
            if (!$m) fail('No hay ninguna tarjeta con ese código.', 404);
            if ((int) $m['club_id'] !== (int) $c['id']) fail('Esa tarjeta es de otro club.', 403);
            json_out(['member' => loyalty_member_out($m)]);

        case 'loyalty_member_save':
            ['user' => $u, 'club' => $c] = require_club();
            json_out(['ok' => true, 'member' => loyalty_member_save($c, body() + ['_by' => staff_name($u)])]);

        case 'loyalty_member_delete':
            ['club' => $c] = require_club();
            $m = loyalty_member($c, (int) (body()['id'] ?? 0));
            q("DELETE FROM loyalty_members WHERE id=?", [$m['id']]);
            json_out(['ok' => true]);

        case 'loyalty_add':
            ['user' => $u, 'club' => $c] = require_club();
            $pts = isset(body()['points']) && body()['points'] !== '' ? (int) body()['points'] : null;
            $m = loyalty_add($c, (int) (body()['id'] ?? 0), $pts, s('note', 200), staff_name($u), !empty(body()['force']));
            json_out(['ok' => true, 'member' => $m]);

        case 'loyalty_redeem':
            ['user' => $u, 'club' => $c] = require_club();
            json_out(['ok' => true, 'member' => loyalty_redeem($c, (int) (body()['id'] ?? 0), (int) (body()['reward_id'] ?? 0), staff_name($u))]);

        case 'loyalty_adjust':
            ['user' => $u, 'club' => $c] = require_club();
            $pts = max(-100000, min(100000, (int) (body()['points'] ?? 0)));
            if ($pts === 0) fail('Pon cuántos quieres sumar o quitar.');
            loyalty_member($c, (int) (body()['id'] ?? 0));
            json_out(['ok' => true, 'member' => loyalty_move($c, (int) body()['id'], 'ajuste', $pts, '', s('note', 200) ?: 'Ajuste manual', staff_name($u))]);

        case 'loyalty_csv':
            ['club' => $c] = require_club();
            loyalty_csv($c);

        case 'password_change':
            ['user' => $u] = require_club();
            if (!$u['id']) fail('Solo el usuario del club puede cambiar su contraseña');
            $row = one("SELECT pass_hash FROM club_users WHERE id=?", [$u['id']]);
            if (!password_verify((string) (body()['current'] ?? ''), $row['pass_hash'])) fail('La contraseña actual no es correcta');
            $new = (string) (body()['new'] ?? '');
            if (mb_strlen($new) < 8) fail('La nueva contraseña necesita al menos 8 caracteres');
            q("UPDATE club_users SET pass_hash=? WHERE id=?", [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            json_out(['ok' => true]);

        // ───────────── Administración ─────────────
        case 'admin_summary':
            require_admin();
            $clubs = all("SELECT plan, status, last_sync_error, pt_tenant_id FROM clubs");
            $mrr = 0;
            $count = ['activo' => 0, 'prueba' => 0, 'pausado' => 0, 'baja' => 0];
            $syncErr = 0;
            $pt = 0;
            foreach ($clubs as $c) {
                $count[$c['status']] = ($count[$c['status']] ?? 0) + 1;
                if ($c['status'] === 'activo') $mrr += (int) cfg("plans.{$c['plan']}.price", 0);
                if ($c['pt_tenant_id'] !== '') $pt++;
                if ($c['last_sync_error'] !== '') $syncErr++;
            }
            json_out(['clubs' => $count, 'mrr' => $mrr, 'playtomic' => $pt, 'sync_errors' => $syncErr,
                'leads_new' => (int) one("SELECT COUNT(*) n FROM leads WHERE status='nuevo'")['n'],
                'packs_month' => (int) one("SELECT COUNT(*) n FROM packs WHERE created_at >= ?", [gmdate('Y-m-01 00:00:00')])['n'],
                'loyalty_members' => (function () { loyalty_tables(); return (int) one("SELECT COUNT(*) n FROM loyalty_members")['n']; })(),
                'plans' => cfg('plans'),
                'recent_leads' => all("SELECT id, name, club, city, created_at, status FROM leads ORDER BY id DESC LIMIT 5")]);

        case 'admin_clubs':
            require_admin();
            $rows = all("SELECT c.*, (SELECT COUNT(*) FROM courts WHERE club_id=c.id) courts, (SELECT COUNT(*) FROM club_users WHERE club_id=c.id) users,
                         (SELECT COUNT(*) FROM packs WHERE club_id=c.id AND created_at >= ?) packs FROM clubs c ORDER BY c.name", [gmdate('Y-m-01 00:00:00')]);
            json_out(['clubs' => array_map(fn($c) => club_public($c, true) + ['courts' => (int) $c['courts'], 'users' => (int) $c['users'], 'packs_month' => (int) $c['packs'], 'notes' => (string) $c['notes']], $rows)]);

        case 'admin_club':
            require_admin();
            $c = one("SELECT * FROM clubs WHERE id=?", [(int) ($_GET['id'] ?? 0)]);
            if (!$c) fail('Club no encontrado', 404);
            json_out(['club' => club_public($c, true) + ['notes' => (string) $c['notes']], 'courts' => club_courts((int) $c['id']),
                'users' => all("SELECT id, email, name, last_login FROM club_users WHERE club_id=?", [$c['id']])]);

        case 'admin_club_save':
            require_admin();
            $id = (int) (body()['id'] ?? 0);
            $f = club_fields_from_body() + playtomic_fields_from_body();
            if (array_key_exists('email', body())) $f['email'] = filter_var(s('email', 190), FILTER_VALIDATE_EMAIL) ? s('email', 190) : '';
            if (in_array(s('plan', 20), array_keys(cfg('plans')), true)) $f['plan'] = s('plan', 20);
            if (in_array(s('status', 20), ['activo', 'prueba', 'pausado', 'baja'], true)) $f['status'] = s('status', 20);
            if (array_key_exists('trial_until', body())) $f['trial_until'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', s('trial_until', 10)) ? s('trial_until', 10) : null;
            if (array_key_exists('notes', body())) $f['notes'] = s('notes', 4000);
            if ($id) {
                if (!one("SELECT id FROM clubs WHERE id=?", [$id])) fail('Club no encontrado', 404);
                if (isset($f['name']) && !empty(body()['regen_slug'])) $f['slug'] = unique_slug($f['name'], $id);
                update('clubs', $id, $f);
            } else {
                if (empty($f['name'])) fail('Pon el nombre del club');
                $f['slug'] = unique_slug($f['name']);
                $f += ['status' => 'prueba', 'plan' => 'prueba', 'trial_until' => date('Y-m-d', strtotime('+14 days'))];
                $id = insert('clubs', $f);
            }
            if (isset(body()['courts']) && is_array(body()['courts'])) save_courts($id, body()['courts']);
            $c = one("SELECT * FROM clubs WHERE id=?", [$id]);
            json_out(['ok' => true, 'club' => club_public($c, true) + ['notes' => (string) $c['notes']], 'courts' => club_courts($id)]);

        case 'admin_club_delete':
            require_admin();
            $id = (int) (body()['id'] ?? 0);
            $c = one("SELECT logo FROM clubs WHERE id=?", [$id]);
            if (!$c) fail('Club no encontrado', 404);
            if ($c['logo'] && str_starts_with($c['logo'], '/media/logos/')) @unlink(media_dir() . '/logos/' . basename($c['logo']));
            q("DELETE FROM clubs WHERE id=?", [$id]);
            json_out(['ok' => true]);

        case 'admin_club_logo':
            require_admin();
            json_out(['ok' => true, 'logo' => save_logo((int) ($_GET['id'] ?? 0))]);

        case 'admin_club_user':
            require_admin();
            $clubId = (int) (body()['club_id'] ?? 0);
            if (!one("SELECT id FROM clubs WHERE id=?", [$clubId])) fail('Club no encontrado', 404);
            $email = mb_strtolower(s('email', 190));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Email no válido');
            $pass = random_password();
            $u = one("SELECT id, club_id FROM club_users WHERE email=?", [$email]);
            if ($u && (int) $u['club_id'] !== $clubId) fail('Ese email ya tiene acceso a otro club');
            if ($u) q("UPDATE club_users SET pass_hash=?, name=? WHERE id=?", [password_hash($pass, PASSWORD_DEFAULT), s('name', 120), $u['id']]);
            else insert('club_users', ['club_id' => $clubId, 'email' => $email, 'name' => s('name', 120), 'pass_hash' => password_hash($pass, PASSWORD_DEFAULT)]);
            json_out(['ok' => true, 'email' => $email, 'password' => $pass]);

        case 'admin_club_user_delete':
            require_admin();
            q("DELETE FROM club_users WHERE id=?", [(int) (body()['id'] ?? 0)]);
            json_out(['ok' => true]);

        case 'admin_club_sync':
            require_admin();
            $c = one("SELECT * FROM clubs WHERE id=?", [(int) (body()['id'] ?? 0)]);
            if (!$c) fail('Club no encontrado', 404);
            if (!pt_enabled($c)) fail('Este club no tiene claves de Playtomic');
            $res = pt_sync_club($c);
            json_out(['result' => $res, 'courts' => club_courts((int) $c['id'])]);

        case 'admin_leads':
            require_admin();
            json_out(['leads' => all("SELECT * FROM leads ORDER BY id DESC LIMIT 300")]);

        case 'admin_lead_status':
            require_admin();
            $st = s('status', 20);
            if (!in_array($st, ['nuevo', 'contactado', 'demo', 'cliente', 'descartado'], true)) fail('Estado no válido');
            q("UPDATE leads SET status=? WHERE id=?", [$st, (int) (body()['id'] ?? 0)]);
            json_out(['ok' => true]);

        // Apple Wallet (una configuración para toda la plataforma)
        case 'admin_wallet':
            require_admin();
            json_out(wallet_status());

        case 'admin_wallet_csr':
            $adm = require_admin();
            $csr = wallet_make_csr((string) $adm['email']);
            json_out(['ok' => true, 'csr' => $csr, 'status' => wallet_status()]);

        case 'admin_wallet_cert':
            require_admin();
            $f = $_FILES['cert'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 20000) fail('Sube el archivo pass.cer que descargaste de Apple');
            $raw = (string) file_get_contents($f['tmp_name']);
            @unlink($f['tmp_name']);
            json_out(['ok' => true, 'status' => wallet_install_cert($raw)]);

        case 'admin_wallet_remove':
            require_admin();
            wallet_remove();
            json_out(['ok' => true, 'status' => wallet_status()]);

        case 'admin_password':
            $a = require_admin();
            $row = one("SELECT pass_hash FROM admins WHERE id=?", [$a['id']]);
            if (!password_verify((string) (body()['current'] ?? ''), $row['pass_hash'])) fail('La contraseña actual no es correcta');
            $new = (string) (body()['new'] ?? '');
            if (mb_strlen($new) < 10) fail('La nueva contraseña necesita al menos 10 caracteres');
            q("UPDATE admins SET pass_hash=? WHERE id=?", [password_hash($new, PASSWORD_DEFAULT), $a['id']]);
            json_out(['ok' => true]);

        default:
            fail('Acción desconocida', 404);
    }
} catch (PDOException $e) {
    error_log('PadelPromos DB: ' . $e->getMessage());
    fail('Error de base de datos', 500);
}

/** Nombre de quien hace la acción, para el historial de la tarjeta. */
function staff_name(array $u): string
{
    return $u['id'] ? ($u['name'] ?: $u['email']) : 'Administrador';
}

/** Usuario del panel con sesión abierta en el club de la tarjeta (o el admin), o null. */
function card_staff(array $club): ?array
{
    if (!empty($_SESSION['club'])) {
        $u = one("SELECT id, club_id, email, name FROM club_users WHERE id=?", [$_SESSION['club']]);
        if ($u && (int) $u['club_id'] === (int) $club['id']) return $u;
    }
    if (!empty($_SESSION['admin'])) {
        $a = one("SELECT id, email, name FROM admins WHERE id=?", [$_SESSION['admin']]);
        if ($a) return ['id' => 0, 'email' => $a['email'], 'name' => 'Administrador'];
    }
    return null;
}

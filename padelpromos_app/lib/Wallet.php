<?php
declare(strict_types=1);

// Apple Wallet: la tarjeta de socio como pase de la app Cartera (.pkpass) y su servicio web,
// para que el saldo se actualice solo en el iPhone cuando recepción suma o canjea.
//
// Puesta en marcha (desde /admin/ → Apple Wallet, sin terminal ni Mac):
//  1) El servidor genera la clave privada y la solicitud de certificado (CSR). La clave no sale nunca del servidor.
//  2) En developer.apple.com se crea un Pass Type ID, se sube el CSR y se descarga pass.cer.
//  3) Se sube pass.cer en el admin. El Pass Type ID y el Team ID se leen del propio certificado.
// Archivos en padelpromos_app/wallet/ (fuera de la web): key.pem, cert.pem, wwdr.pem.

const WALLET_WWDR_URL = 'https://www.apple.com/certificateauthority/AppleWWDRCAG4.cer';

function wallet_dir(): string
{
    $d = PP_ROOT . '/wallet';
    if (!is_dir($d)) { mkdir($d, 0700, true); @file_put_contents("$d/.htaccess", "Require all denied\n"); }
    return $d;
}

function wallet_tables(): void
{
    static $done = false;
    if ($done) return;
    foreach (["
        CREATE TABLE IF NOT EXISTS app_settings (
          k VARCHAR(80) NOT NULL PRIMARY KEY,
          v TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS wallet_registrations (
          device_id VARCHAR(120) NOT NULL,
          serial CHAR(10) NOT NULL,
          push_token VARCHAR(200) NOT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (device_id, serial),
          KEY (serial)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", "
        CREATE TABLE IF NOT EXISTS wallet_updates (
          serial CHAR(10) NOT NULL PRIMARY KEY,
          updated_at INT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"] as $sql) db()->exec($sql);
    $done = true;
}

function setting(string $k, ?string $default = null): ?string
{
    wallet_tables();
    $r = one("SELECT v FROM app_settings WHERE k=?", [$k]);
    return $r ? $r['v'] : $default;
}

function setting_set(string $k, ?string $v): void
{
    wallet_tables();
    q("INSERT INTO app_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v=VALUES(v)", [$k, $v]);
}

function wallet_files(): array
{
    $d = wallet_dir();
    return ['key' => "$d/key.pem", 'cert' => "$d/cert.pem", 'wwdr' => "$d/wwdr.pem", 'csr' => "$d/request.csr"];
}

/** Listo para emitir pases. */
function wallet_enabled(): bool
{
    $f = wallet_files();
    return is_file($f['key']) && is_file($f['cert']) && is_file($f['wwdr']) && setting('wallet_pass_type_id') && setting('wallet_team_id') && extension_loaded('zip');
}

function wallet_status(): array
{
    $f = wallet_files();
    $cert = is_file($f['cert']) ? openssl_x509_parse((string) file_get_contents($f['cert'])) : null;
    wallet_tables();
    return [
        'enabled' => wallet_enabled(),
        'pass_type_id' => setting('wallet_pass_type_id', ''), 'team_id' => setting('wallet_team_id', ''),
        'has_key' => is_file($f['key']), 'has_csr' => is_file($f['csr']), 'has_cert' => (bool) $cert, 'has_wwdr' => is_file($f['wwdr']),
        'cert_name' => $cert['subject']['O'] ?? '', 'cert_expires' => $cert ? gmdate('Y-m-d', (int) $cert['validTo_time_t']) : null,
        'checks' => ['openssl' => function_exists('openssl_cms_sign'), 'zip' => extension_loaded('zip'), 'gd' => function_exists('imagecreatetruecolor'),
            'http2' => defined('CURL_VERSION_HTTP2') && (curl_version()['features'] & CURL_VERSION_HTTP2) > 0],
        'passes' => (int) one("SELECT COUNT(DISTINCT serial) n FROM wallet_registrations")['n'],
        'devices' => (int) one("SELECT COUNT(DISTINCT device_id) n FROM wallet_registrations")['n'],
        'web_service' => rtrim((string) cfg('app_url', ''), '/') . '/wallet/',
    ];
}

/** Paso 1: clave privada (se queda en el servidor) + solicitud de certificado para subir a Apple. */
function wallet_make_csr(string $email): string
{
    $f = wallet_files();
    if (is_file($f['cert'])) fail('Ya hay un certificado instalado. Bórralo antes de generar otra solicitud.');
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if (!$key) fail('El servidor no ha podido generar la clave (OpenSSL).', 500);
    $dn = ['commonName' => 'PadelPromos Wallet', 'emailAddress' => $email ?: 'hola@padelpromos.es', 'countryName' => 'ES', 'organizationName' => 'PadelPromos'];
    $csr = openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']);
    if (!$csr || !openssl_csr_export($csr, $csrPem) || !openssl_pkey_export($key, $keyPem)) fail('No se pudo generar la solicitud de certificado.', 500);
    file_put_contents($f['key'], $keyPem);
    @chmod($f['key'], 0600);
    file_put_contents($f['csr'], $csrPem);
    return $csrPem;
}

function wallet_der_to_pem(string $data): string
{
    if (str_contains($data, '-----BEGIN CERTIFICATE-----')) return $data;
    return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($data), 64, "\n") . "-----END CERTIFICATE-----\n";
}

/** Paso 3: instala pass.cer descargado de Apple; lee de él el Pass Type ID y el Team ID; baja el certificado intermedio de Apple. */
function wallet_install_cert(string $raw): array
{
    $f = wallet_files();
    if (!is_file($f['key'])) fail('Primero genera la solicitud (paso 1): el certificado tiene que corresponder a esa clave.');
    $pem = wallet_der_to_pem($raw);
    $x = @openssl_x509_read($pem);
    if (!$x) fail('Ese archivo no es un certificado. Sube el pass.cer que descargaste de Apple.');
    if (!openssl_x509_check_private_key($x, (string) file_get_contents($f['key']))) fail('Ese certificado no corresponde a la solicitud generada aquí. Crea el certificado en Apple con el último archivo .certSigningRequest descargado de este panel.');
    $info = openssl_x509_parse($x);
    $uid = $info['subject']['UID'] ?? '';
    $team = $info['subject']['OU'] ?? '';
    if (!str_starts_with($uid, 'pass.')) fail('Este certificado no es de tipo «Pass Type ID». En Apple elige Identifiers → Pass Type IDs y crea el certificado desde ahí.');
    if ($info['validTo_time_t'] < time()) fail('El certificado está caducado.');
    $ch = curl_init(WALLET_WWDR_URL);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 20]);
    $wwdr = curl_exec($ch);
    if (!$wwdr || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200 || !@openssl_x509_read(wallet_der_to_pem($wwdr))) fail('No se pudo descargar el certificado intermedio de Apple (WWDR G4). Inténtalo en un rato.', 502);
    file_put_contents($f['wwdr'], wallet_der_to_pem($wwdr));
    file_put_contents($f['cert'], $pem);
    setting_set('wallet_pass_type_id', $uid);
    setting_set('wallet_team_id', is_array($team) ? (string) reset($team) : (string) $team);
    @unlink($f['csr']);
    return wallet_status();
}

function wallet_remove(): void
{
    foreach (wallet_files() as $p) @unlink($p);
    setting_set('wallet_pass_type_id', null);
    setting_set('wallet_team_id', null);
}

function wallet_auth_token(string $serial): string
{
    return substr(hash_hmac('sha256', 'wallet:' . $serial, (string) cfg('app_key', '')), 0, 40);
}

function wallet_rgb(string $hex): string
{
    $n = hexdec(ltrim($hex, '#'));
    return sprintf('rgb(%d, %d, %d)', ($n >> 16) & 255, ($n >> 8) & 255, $n & 255);
}

function wallet_is_light(string $hex): bool
{
    $n = hexdec(ltrim($hex, '#'));
    $l = fn($c) => ($c /= 255) <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4;
    return .2126 * $l(($n >> 16) & 255) + .7152 * $l(($n >> 8) & 255) + .0722 * $l($n & 255) > .36;
}

/** Imagen cuadrada del club (logo en círculo blanco, o iniciales) en PNG, con fondo transparente o de color. */
function wallet_badge(array $club, int $size, bool $fill): string
{
    $im = imagecreatetruecolor($size, $size);
    imagesavealpha($im, true);
    imagealphablending($im, true);
    $n = hexdec(ltrim($club['color_bg'], '#'));
    $bg = imagecolorallocate($im, ($n >> 16) & 255, ($n >> 8) & 255, $n & 255);
    imagefill($im, 0, 0, $fill ? $bg : imagecolorallocatealpha($im, 0, 0, 0, 127));
    $white = imagecolorallocate($im, 255, 255, 255);
    $d = $fill ? (int) round($size * .84) : $size - 2;
    imagefilledellipse($im, intdiv($size, 2), intdiv($size, 2), $d, $d, $white);
    $logo = null;
    if (!empty($club['logo']) && str_starts_with($club['logo'], '/media/logos/')) {
        $path = media_dir() . '/logos/' . basename($club['logo']);
        if (is_file($path)) $logo = @imagecreatefromstring((string) file_get_contents($path)) ?: null;
    }
    if ($logo) {
        $box = $d * .66;
        $k = min($box / imagesx($logo), $box / imagesy($logo));
        $w = (int) round(imagesx($logo) * $k);
        $h = (int) round(imagesy($logo) * $k);
        imagecopyresampled($im, $logo, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
    } else {
        $txt = mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', $club['name']) ?: 'PP', 0, 2));
        $font = 5;
        $scale = max(1, (int) floor($d * .42 / imagefontheight($font)));
        $tw = imagefontwidth($font) * strlen($txt);
        $th = imagefontheight($font);
        $t = imagecreatetruecolor($tw, $th);
        imagesavealpha($t, true);
        imagefill($t, 0, 0, imagecolorallocatealpha($t, 0, 0, 0, 127));
        imagestring($t, $font, 0, 0, $txt, imagecolorallocate($t, ($n >> 16) & 255, ($n >> 8) & 255, $n & 255));
        imagecopyresized($im, $t, intdiv($size - $tw * $scale, 2), intdiv($size - $th * $scale, 2), 0, 0, $tw * $scale, $th * $scale, $tw, $th);
    }
    ob_start();
    imagepng($im);
    return (string) ob_get_clean();
}

/** pass.json de la tarjeta de un socio. */
function wallet_pass_json(array $m, array $club, array $prog): array
{
    $unit = $prog['unit'];
    $one = ['sellos' => 'sello', 'puntos' => 'punto', 'visitas' => 'visita'][$unit] ?? $unit;
    $pts = (int) $m['points'];
    $rewards = array_values(array_filter($prog['rewards'], fn($r) => $r['active']));
    usort($rewards, fn($a, $b) => $a['cost'] <=> $b['cost']);
    $next = null;
    foreach ($rewards as $r) if ($pts < $r['cost']) { $next = $r; break; }
    $ready = array_values(array_filter($rewards, fn($r) => $pts >= $r['cost']));
    $goal = $ready ? '¡Ya puedes canjear ' . $ready[count($ready) - 1]['name'] . '!' : ($next ? 'Te faltan ' . ($next['cost'] - $pts) . ' para ' . $next['name'] : '');
    $light = wallet_is_light($club['color_bg']);
    $url = loyalty_card_url($m['code']);
    $back = [['key' => 'card', 'label' => 'Tu tarjeta online', 'value' => $url, 'attributedValue' => "<a href=\"$url\">Ver saldo e historial</a>"]];
    foreach ($rewards as $r) $back[] = ['key' => 'rw' . $r['id'], 'label' => 'Premio', 'value' => "{$r['cost']} $unit = {$r['name']}"];
    if ($prog['terms'] !== '') $back[] = ['key' => 'terms', 'label' => 'Condiciones', 'value' => $prog['terms']];
    if ($club['phone'] !== '') $back[] = ['key' => 'phone', 'label' => 'Teléfono del club', 'value' => $club['phone']];
    $back[] = ['key' => 'page', 'label' => $club['name'], 'value' => rtrim((string) cfg('app_url', ''), '/') . '/c/' . $club['slug']];
    return [
        'formatVersion' => 1,
        'passTypeIdentifier' => setting('wallet_pass_type_id'),
        'teamIdentifier' => setting('wallet_team_id'),
        'serialNumber' => $m['code'],
        'authenticationToken' => wallet_auth_token($m['code']),
        'webServiceURL' => rtrim((string) cfg('app_url', ''), '/') . '/wallet/',
        'organizationName' => $club['name'],
        'description' => $prog['name'] . ' · ' . $club['name'],
        'logoText' => $club['name'],
        'backgroundColor' => wallet_rgb($club['color_bg']),
        'foregroundColor' => $light ? 'rgb(11, 22, 48)' : 'rgb(255, 255, 255)',
        'labelColor' => $light ? 'rgb(11, 22, 48)' : wallet_rgb($club['color_accent']),
        'sharingProhibited' => true,
        'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => $url, 'messageEncoding' => 'iso-8859-1', 'altText' => substr($m['code'], 0, 5) . ' ' . substr($m['code'], 5)]],
        'storeCard' => [
            'headerFields' => [['key' => 'points', 'label' => mb_strtoupper($unit), 'value' => $pts, 'changeMessage' => "Ahora tienes %@ $unit"]],
            'primaryFields' => [['key' => 'name', 'label' => mb_strtoupper($prog['name']), 'value' => $m['name']]],
            'secondaryFields' => $goal !== '' ? [['key' => 'goal', 'label' => 'PRÓXIMO PREMIO', 'value' => $goal, 'changeMessage' => '%@']] : [],
            'auxiliaryFields' => [['key' => 'visits', 'label' => 'VISITAS', 'value' => (int) $m['visits']]],
            'backFields' => $back,
        ],
    ];
}

/** Genera el .pkpass firmado (zip con pass.json, imágenes, manifest.json y signature). */
function wallet_build(array $m): string
{
    if (!wallet_enabled()) fail('Apple Wallet todavía no está configurado.', 503);
    $club = one("SELECT * FROM clubs WHERE id=?", [$m['club_id']]);
    $prog = loyalty_program($club);
    $files = ['pass.json' => json_encode(wallet_pass_json($m, $club, $prog), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    if (function_exists('imagecreatetruecolor')) {
        foreach (['' => 1, '@2x' => 2, '@3x' => 3] as $sfx => $k) {
            $files["icon$sfx.png"] = wallet_badge($club, 29 * $k, true);
            $files["logo$sfx.png"] = wallet_badge($club, 50 * $k, false);
        }
    } else {
        // Sin GD: icono mínimo válido (1×1) para que Cartera acepte el pase.
        $files['icon.png'] = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }
    $files['manifest.json'] = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES);
    $f = wallet_files();
    $tmpIn = tempnam(sys_get_temp_dir(), 'ppm');
    $tmpOut = tempnam(sys_get_temp_dir(), 'pps');
    file_put_contents($tmpIn, $files['manifest.json']);
    $ok = openssl_cms_sign($tmpIn, $tmpOut, (string) file_get_contents($f['cert']), (string) file_get_contents($f['key']), null,
        OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, $f['wwdr']);
    $files['signature'] = (string) file_get_contents($tmpOut);
    @unlink($tmpIn); @unlink($tmpOut);
    if (!$ok || $files['signature'] === '') { error_log('Wallet: ' . openssl_error_string()); fail('No se pudo firmar el pase.', 500); }
    $zipPath = tempnam(sys_get_temp_dir(), 'ppz');
    $z = new ZipArchive();
    $z->open($zipPath, ZipArchive::OVERWRITE);
    foreach ($files as $name => $data) $z->addFromString($name, $data);
    $z->close();
    $out = (string) file_get_contents($zipPath);
    @unlink($zipPath);
    return $out;
}

function wallet_send_pass(array $m): never
{
    $data = wallet_build($m);
    wallet_tables();
    $u = one("SELECT updated_at FROM wallet_updates WHERE serial=?", [$m['code']]);
    header('Content-Type: application/vnd.apple.pkpass');
    header('Content-Disposition: attachment; filename="tarjeta.pkpass"');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $u ? (int) $u['updated_at'] : time()) . ' GMT');
    header('Cache-Control: no-store');
    echo $data;
    exit;
}

/** Tras cualquier cambio de saldo: marca el pase como actualizado y avisa a los iPhone que lo tienen. Nunca rompe la acción. */
function wallet_touch(string $serial): void
{
    try {
        wallet_tables();
        q("INSERT INTO wallet_updates (serial, updated_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE updated_at=VALUES(updated_at)", [$serial, time()]);
        if (!wallet_enabled()) return;
        $tokens = array_column(all("SELECT DISTINCT push_token FROM wallet_registrations WHERE serial=?", [$serial]), 'push_token');
        if ($tokens) wallet_push($tokens);
    } catch (Throwable $e) {
        error_log('Wallet touch: ' . $e->getMessage());
    }
}

/** Aviso vacío a APNs (HTTP/2 con el certificado del pase): el iPhone pide entonces el pase nuevo. */
function wallet_push(array $tokens): void
{
    $f = wallet_files();
    $mh = curl_multi_init();
    $hs = [];
    foreach (array_slice($tokens, 0, 50) as $t) {
        if (!preg_match('/^[0-9a-fA-F]{32,200}$/', $t)) continue;
        $ch = curl_init("https://api.push.apple.com/3/device/$t");
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0, CURLOPT_SSLCERT => $f['cert'], CURLOPT_SSLKEY => $f['key'],
            CURLOPT_HTTPHEADER => ['apns-topic: ' . setting('wallet_pass_type_id'), 'apns-push-type: background', 'apns-priority: 5'],
        ]);
        curl_multi_add_handle($mh, $ch);
        $hs[$t] = $ch;
    }
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1); } while ($running && $st === CURLM_OK);
    foreach ($hs as $t => $ch) {
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($code === 410 || $code === 400) q("DELETE FROM wallet_registrations WHERE push_token=?", [$t]); // el iPhone ya no tiene el pase
        elseif ($code !== 200) error_log("Wallet push $code: " . curl_multi_getcontent($ch) . ' ' . curl_error($ch));
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
}

/** Servicio web de Apple Wallet (https://developer.apple.com/documentation/walletpasses/adding-a-web-service-to-update-passes). */
function wallet_web_service(string $path): never
{
    wallet_tables();
    $method = $_SERVER['REQUEST_METHOD'];
    $passType = (string) setting('wallet_pass_type_id', '');
    $p = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? '') : '');
    $authOk = fn(string $serial) => hash_equals(wallet_auth_token($serial), (string) preg_replace('/^ApplePass\s+/i', '', (string) $auth));
    $done = function (int $code, ?array $json = null): never {
        http_response_code($code);
        if ($json !== null) { header('Content-Type: application/json'); echo json_encode($json); }
        exit;
    };

    if (($p[0] ?? '') === 'log' && $method === 'POST') {
        $b = json_decode((string) file_get_contents('php://input'), true);
        foreach (array_slice((array) ($b['logs'] ?? []), 0, 10) as $l) error_log('Wallet log: ' . mb_substr((string) $l, 0, 300));
        $done(200);
    }
    // devices/{device}/registrations/{passType}[/{serial}]
    if (($p[0] ?? '') === 'devices' && ($p[2] ?? '') === 'registrations' && ($p[3] ?? '') === $passType) {
        $device = mb_substr((string) $p[1], 0, 120);
        if (isset($p[4])) {
            $serial = (string) $p[4];
            if (!$authOk($serial)) $done(401);
            if ($method === 'POST') {
                $b = json_decode((string) file_get_contents('php://input'), true);
                $token = (string) ($b['pushToken'] ?? '');
                if ($token === '' || !one("SELECT id FROM loyalty_members WHERE code=?", [$serial])) $done(400);
                $exists = one("SELECT 1 x FROM wallet_registrations WHERE device_id=? AND serial=?", [$device, $serial]);
                q("INSERT INTO wallet_registrations (device_id, serial, push_token) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE push_token=VALUES(push_token)", [$device, $serial, mb_substr($token, 0, 200)]);
                $done($exists ? 200 : 201);
            }
            if ($method === 'DELETE') { q("DELETE FROM wallet_registrations WHERE device_id=? AND serial=?", [$device, $serial]); $done(200); }
            $done(405);
        }
        if ($method === 'GET') {
            $since = isset($_GET['passesUpdatedSince']) ? (int) $_GET['passesUpdatedSince'] : -1; // sin fecha: todas
            $rows = all("SELECT r.serial, COALESCE(u.updated_at, 0) t FROM wallet_registrations r LEFT JOIN wallet_updates u ON u.serial=r.serial WHERE r.device_id=?", [$device]);
            $list = array_values(array_filter($rows, fn($r) => (int) $r['t'] > $since));
            if (!$list) $done(204);
            $done(200, ['serialNumbers' => array_column($list, 'serial'), 'lastUpdated' => (string) max(array_map(fn($r) => (int) $r['t'], $list))]);
        }
        $done(405);
    }
    // passes/{passType}/{serial}
    if (($p[0] ?? '') === 'passes' && ($p[1] ?? '') === $passType && isset($p[2]) && $method === 'GET') {
        $serial = (string) $p[2];
        if (!$authOk($serial)) $done(401);
        $m = one("SELECT * FROM loyalty_members WHERE code=?", [$serial]);
        if (!$m) $done(404);
        $u = one("SELECT updated_at FROM wallet_updates WHERE serial=?", [$serial]);
        $ims = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '') ?: 0;
        if ($u && $ims && (int) $u['updated_at'] <= $ims) $done(304);
        wallet_send_pass($m);
    }
    $done(404);
}

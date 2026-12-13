<?php
// PadelPromos · arranque común (API, cron e instalador)
declare(strict_types=1);

const PP_ROOT = __DIR__;

if (!is_file(PP_ROOT . '/config.php')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Falta padelpromos_app/config.php (copia config.sample.php).']);
    exit;
}

$GLOBALS['PP_CFG'] = require PP_ROOT . '/config.php';
date_default_timezone_set(cfg('timezone', 'Europe/Madrid'));

require PP_ROOT . '/vendor/autoload.php';
foreach (['Db', 'Http', 'Auth', 'Crypto', 'Playtomic', 'Slots', 'Ai', 'Clubs', 'Manual', 'Morning', 'Mail', 'Links', 'Loyalty', 'Wallet'] as $f) {
    require PP_ROOT . "/lib/$f.php";
}

function cfg(string $key, mixed $default = null): mixed
{
    $v = $GLOBALS['PP_CFG'];
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

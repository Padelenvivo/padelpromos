<?php
// PadelPromos · lectura periódica de Playtomic y envío de la story de cada mañana.
// cPanel → Trabajos de cron → cada 10 minutos:
//   php /home/USUARIO/padelpromos_app/cron/sync.php >/dev/null 2>&1
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__) . '/bootstrap.php';

$every = (int) cfg('sync_every_minutes', 10);
$clubs = all("SELECT * FROM clubs WHERE status IN ('activo','prueba') AND pt_tenant_id<>'' AND pt_client_id<>'' AND pt_secret_enc IS NOT NULL
              AND (last_sync_at IS NULL OR last_sync_at < UTC_TIMESTAMP() - INTERVAL ? MINUTE)", [max(1, $every - 1)]);
foreach ($clubs as $c) {
    $r = pt_sync_club($c);
    echo date('Y-m-d H:i') . " {$c['slug']}: " . ($r['ok'] ? "ok ({$r['bookings']} reservas)" : "ERROR {$r['error']}") . "\n";
}

// Pruebas caducadas → pausado
q("UPDATE clubs SET status='pausado' WHERE status='prueba' AND trial_until IS NOT NULL AND trial_until < CURDATE()");

// Story de cada mañana por email (a la hora que elija cada club)
try { morning_run(); } catch (Throwable $e) { error_log('PadelPromos mañana: ' . $e->getMessage()); }

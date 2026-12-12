<?php
// PadelPromos · configuración
// 1) Copia este archivo como config.php (en la misma carpeta, FUERA de public_html).
// 2) Rellena los datos. Este archivo nunca se sube a GitHub ni se pega en ningún chat.
return [
    // Base de datos creada en cPanel → Bases de datos MySQL
    'db' => [
        'host' => 'localhost',
        'name' => 'USUARIO_padelpromos',
        'user' => 'USUARIO_ppuser',
        'pass' => '',
    ],

    // Dirección pública de la web, sin barra final
    'app_url' => 'https://padelpromos.es',

    // Clave interna para cifrar las claves de Playtomic de cada club.
    // Pon 40+ caracteres aleatorios y NO la cambies después (las claves guardadas dejarían de leerse).
    'app_key' => '',

    // Código de un solo uso para install.php (crear tablas y el primer administrador).
    'setup_token' => '',

    // IA de Claude (console.anthropic.com → API keys) para el generador de torneos y la lectura de carteles
    'anthropic_api_key' => '',
    'anthropic_model' => 'claude-opus-5-5',

    'timezone' => 'Europe/Madrid',

    // Avisos de nuevas solicitudes de demo (vacío = no enviar email)
    'lead_notify' => 'hola@padelpromos.es',
    'mail_from' => 'hola@padelpromos.es',

    // Envío de emails. Muchos hostings desactivan mail() de PHP: usa un buzón del propio hosting por SMTP
    // (cPanel → Cuentas de correo; pon aquí la contraseña de ese buzón) o, si lo prefieres, una clave de Brevo.
    'smtp' => ['host' => 'mail.padelpromos.es', 'port' => 465, 'user' => 'hola@padelpromos.es', 'pass' => ''],
    'brevo_api_key' => '',

    // Planes: precio mensual (para el resumen del admin) y packs de torneo al mes (null = ilimitados)
    'plans' => [
        'prueba'  => ['name' => 'Prueba 14 días', 'price' => 0,  'packs' => 5],
        'club'    => ['name' => 'Club',    'price' => 15, 'packs' => null],
        'pro'     => ['name' => 'Pro',     'price' => 25, 'packs' => null],
        'agencia' => ['name' => 'Agencia', 'price' => 39, 'packs' => null],
    ],

    // Minutos entre lecturas de Playtomic de cada club
    'sync_every_minutes' => 10,
];

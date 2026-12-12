<?php
declare(strict_types=1);

// Cifrado AES-256-GCM para las claves de Playtomic guardadas en la base de datos.

function pp_key(): string
{
    $k = (string) cfg('app_key', '');
    if (strlen($k) < 32) throw new RuntimeException('Configura app_key (32+ caracteres) en config.php');
    return hash('sha256', $k, true);
}

function encrypt_secret(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', pp_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return 'v1:' . base64_encode($iv . $tag . $ct);
}

function decrypt_secret(?string $enc): string
{
    if (!$enc || !str_starts_with($enc, 'v1:')) return '';
    $raw = base64_decode(substr($enc, 3), true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', pp_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

function random_password(int $len = 12): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $abc[random_int(0, strlen($abc) - 1)];
    return $out;
}

<?php
declare(strict_types=1);

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $msg, int $status = 400): never
{
    json_out(['error' => $msg], $status);
}

/** Cuerpo JSON de la petición (o $_POST si viene como formulario). */
function body(): array
{
    static $b = null;
    if ($b !== null) return $b;
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ct, 'application/json')) {
        $raw = file_get_contents('php://input') ?: '';
        if (strlen($raw) > 2_000_000) fail('Petición demasiado grande', 413);
        $b = json_decode($raw, true);
        if (!is_array($b)) $b = [];
    } else {
        $b = $_POST;
    }
    return $b;
}

/** Texto limpio de la petición, recortado a $max caracteres. */
function s(string $key, int $max = 200, ?array $src = null): string
{
    $v = ($src ?? body())[$key] ?? '';
    if (!is_scalar($v)) return '';
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $v) ?? '');
    return mb_substr($v, 0, $max);
}

function color_or(string $v, string $default): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : $default;
}

function url_or_empty(string $v): string
{
    if ($v === '') return '';
    if (!preg_match('~^https?://~i', $v)) $v = 'https://' . $v;
    return filter_var($v, FILTER_VALIDATE_URL) ? mb_substr($v, 0, 255) : '';
}

function slugify(string $v): string
{
    $v = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v) ?: $v;
    $v = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $v) ?? '');
    return trim(substr($v, 0, 70), '-') ?: 'club';
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

<?php
declare(strict_types=1);

// Envío de emails. Muchos hostings desactivan mail() de PHP, así que hay dos vías mejores:
//  1) SMTP con un buzón del propio hosting (config 'smtp' con la contraseña del buzón).
//  2) La API de Brevo (config 'brevo_api_key').
// Si no hay ninguna, se usa mail() solo si el hosting la permite.

function smtp_cfg(): ?array
{
    $s = cfg('smtp');
    if (!is_array($s) || empty($s['host']) || empty($s['user']) || (string) ($s['pass'] ?? '') === '') return null;
    return ['host' => (string) $s['host'], 'port' => (int) ($s['port'] ?? 465), 'user' => (string) $s['user'], 'pass' => (string) $s['pass'],
        'secure' => in_array($s['secure'] ?? '', ['ssl', 'tls', 'none'], true) ? $s['secure'] : ((int) ($s['port'] ?? 465) === 465 ? 'ssl' : 'tls')];
}

function mail_ready(): bool
{
    return smtp_cfg() !== null || (string) cfg('brevo_api_key', '') !== '' || function_exists('mail');
}

/** Envía un email HTML. Devuelve true si el servidor de correo lo aceptó. */
function send_mail(string $to, string $subject, string $html, ?string $replyTo = null): bool
{
    $from = (string) cfg('mail_from', '');
    if ($replyTo && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $replyTo = null;
    if ($s = smtp_cfg()) {
        try { smtp_send($s, $from ?: $s['user'], $to, $subject, $html, $replyTo); return true; }
        catch (Throwable $e) { error_log('PadelPromos email (SMTP): ' . $e->getMessage()); return false; }
    }
    $key = (string) cfg('brevo_api_key', '');
    if ($key !== '') {
        $payload = ['sender' => ['name' => 'PadelPromos', 'email' => $from], 'to' => [['email' => $to]], 'subject' => $subject, 'htmlContent' => $html];
        if ($replyTo) $payload['replyTo'] = ['email' => $replyTo];
        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . $key],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 300) return true;
        error_log('PadelPromos email (Brevo ' . $code . '): ' . ($err ?: mb_substr((string) $res, 0, 300)));
        return false;
    }
    if (function_exists('mail')) {
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\n"
            . ($from ? "From: PadelPromos <$from>\r\n" : '') . ($replyTo ? "Reply-To: $replyTo\r\n" : '');
        return @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $html, $headers);
    }
    error_log('PadelPromos email: no hay forma de enviar (configura smtp o brevo_api_key en config.php).');
    return false;
}

/** Cliente SMTP mínimo (SSL en el 465 o STARTTLS en el 587) con AUTH LOGIN. Lanza una excepción si algo falla. */
function smtp_send(array $s, string $from, string $to, string $subject, string $html, ?string $replyTo): void
{
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $s['host']]]);
    $remote = ($s['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $s['host'] . ':' . $s['port'];
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("No se pudo conectar con $remote: $errstr");
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): array {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return [(int) substr($out, 0, 3), trim($out)];
    };
    // $label: lo que sale en el registro si falla (nunca el usuario, la contraseña ni el contenido).
    $cmd = function (string $c, array $ok, ?string $label = null) use ($fp, $read): string {
        fwrite($fp, $c . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $ok, true)) throw new RuntimeException('SMTP ' . ($label ?? $c) . " → $code " . mb_substr($msg, 0, 200));
        return $msg;
    };
    try {
        [$code, $msg] = $read();
        if ($code !== 220) throw new RuntimeException("SMTP saludo → $msg");
        $host = parse_url((string) cfg('app_url', ''), PHP_URL_HOST) ?: 'localhost';
        $cmd("EHLO $host", [250]);
        if ($s['secure'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('No se pudo activar TLS');
            $cmd("EHLO $host", [250]);
        }
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($s['user']), [334], 'usuario');
        $cmd(base64_encode($s['pass']), [235], 'contraseña (¿es correcta?)');
        $cmd("MAIL FROM:<$from>", [250]);
        $cmd("RCPT TO:<$to>", [250, 251]);
        $cmd('DATA', [354]);
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . mb_encode_mimeheader('PadelPromos', 'UTF-8') . " <$from>",
            "To: <$to>",
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n"),
            'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domain>",
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        if ($replyTo) $headers[] = "Reply-To: <$replyTo>";
        $data = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($html), 76, "\r\n")) . "\r\n.";
        $cmd($data, [250], 'envío del mensaje');
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

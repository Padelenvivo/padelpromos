<?php
declare(strict_types=1);

// Envío de emails. Muchos hostings desactivan mail() de PHP, así que se usa la API de Brevo
// si hay brevo_api_key en config.php; si no, mail() solo si el hosting la permite.

function mail_ready(): bool
{
    return (string) cfg('brevo_api_key', '') !== '' || function_exists('mail');
}

/** Envía un email HTML. Devuelve true si el proveedor lo aceptó. */
function send_mail(string $to, string $subject, string $html, ?string $replyTo = null): bool
{
    $from = (string) cfg('mail_from', '');
    $key = (string) cfg('brevo_api_key', '');
    if ($key !== '') {
        $payload = ['sender' => ['name' => 'PadelPromos', 'email' => $from], 'to' => [['email' => $to]], 'subject' => $subject, 'htmlContent' => $html];
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $payload['replyTo'] = ['email' => $replyTo];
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
    error_log('PadelPromos email: no hay forma de enviar (pon brevo_api_key en config.php).');
    return false;
}

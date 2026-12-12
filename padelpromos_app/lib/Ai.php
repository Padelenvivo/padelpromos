<?php
declare(strict_types=1);

use Anthropic\Client;

// IA de Claude: pack de comunicación de torneos y lectura de carteles.
// Usa la llamada beta para activar el reintento automático en otro modelo si el elegido rechaza la petición.

function ai_client(): Client
{
    $key = (string) cfg('anthropic_api_key', '');
    if ($key === '') fail('La IA no está configurada todavía (falta anthropic_api_key en config.php).', 503);
    return new Client(apiKey: $key, baseUrl: cfg('anthropic_base_url') ?: null, requestOptions: ['timeout' => 120]);
}

/** Llama a Claude pidiendo JSON con el esquema dado y devuelve el array decodificado. */
function ai_json(array $content, array $schema, string $system, string $effort = 'medium', int $maxTokens = 16000): array
{
    try {
        $msg = ai_client()->beta->messages->create(
            model: (string) cfg('anthropic_model', 'claude-opus-5-5'),
            maxTokens: $maxTokens,
            system: $system,
            messages: [['role' => 'user', 'content' => $content]],
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            betas: ['server-side-fallback-2026-07-01'],
            fallbacks: 'default',
        );
    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        error_log('PadelPromos IA: ' . $e->getMessage());
        $t = method_exists($e, 'getType') ? $e->getType() : '';
        fail(in_array($t, ['rate_limit_error', 'overloaded_error'], true)
            ? 'La IA está muy solicitada ahora mismo. Prueba en un minuto.'
            : 'No se pudo generar el contenido. Inténtalo de nuevo.', 502);
    } catch (\Throwable $e) {
        error_log('PadelPromos IA: ' . $e->getMessage());
        fail('No se pudo conectar con la IA. Inténtalo de nuevo.', 502);
    }
    if ($msg->stopReason === 'refusal') fail('La IA no ha podido generar este contenido. Revisa los datos del torneo.', 422);
    if ($msg->stopReason === 'max_tokens') fail('La respuesta salió incompleta. Prueba con menos contenidos a la vez.', 502);
    foreach ($msg->content as $block) {
        if ($block->type === 'text') {
            $data = json_decode($block->text, true);
            if (is_array($data)) return $data;
        }
    }
    fail('La IA devolvió una respuesta que no se pudo leer. Inténtalo de nuevo.', 502);
}

const PACK_PIECES = [
    'instagram'      => 'Post de Instagram para abrir inscripciones (texto completo con emojis moderados y 6-10 hashtags al final)',
    'whatsapp'       => 'Mensaje para el grupo de WhatsApp del club (directo, con el enlace de inscripción si lo hay)',
    'story'          => 'Texto corto para la story de apertura (máximo 3 líneas, muy visual)',
    'ultimas_plazas' => 'Recordatorio de últimas plazas (urgencia creíble, sin inventar cifras de plazas)',
    'cuadros'        => 'Post de cuadros publicados / arranca el torneo',
    'campeones'      => 'Post de campeones (deja [Pareja] y [Categoría] para rellenar)',
    'reel'           => 'Guion de reel de 15-25 s: escenas numeradas con plano y texto en pantalla',
    'agradecimiento' => 'Agradecimiento final a jugadores, patrocinadores y staff',
];

function ai_pack(array $club, array $t, array $pieces, string $tone): array
{
    $pieces = array_values(array_intersect(array_keys(PACK_PIECES), $pieces)) ?: array_keys(PACK_PIECES);
    $props = [];
    foreach ($pieces as $p) $props[$p] = ['type' => 'string', 'description' => PACK_PIECES[$p]];
    $schema = ['type' => 'object', 'properties' => $props, 'required' => $pieces, 'additionalProperties' => false];

    $lines = [];
    foreach ([
        'Club' => $club['name'] . ($club['city'] ? " ({$club['city']})" : ''),
        'Torneo' => $t['nombre'], 'Fechas' => $t['fechas'], 'Categorías' => $t['categorias'],
        'Precio' => $t['precio'], 'Premios' => $t['premios'], 'Patrocinadores' => $t['patrocinadores'],
        'Enlace de inscripción' => $t['enlace'], 'Teléfono del club' => $club['phone'], 'Más información' => $t['extra'],
    ] as $k => $v) if ($v !== '') $lines[] = "$k: $v";

    $system = "Eres el community manager de un club de pádel en España. Escribes en español de España, natural y cercano, "
        . "como lo haría alguien del club, nunca como un anuncio genérico. Usa solo los datos que te dan: no inventes premios, "
        . "plazas, horarios, precios ni patrocinadores. Si falta un dato, redacta sin él. Cada texto debe poder copiarse y publicarse tal cual.";
    $user = "Datos del torneo:\n" . implode("\n", $lines) . "\n\nTono: $tone.\nEscribe cada pieza del pack.";
    return ai_json([['type' => 'text', 'text' => $user]], $schema, $system);
}

/** Lee un cartel (imagen o PDF en base64) y devuelve los campos del torneo. */
function ai_read_poster(string $b64, string $mime): array
{
    $schema = ['type' => 'object', 'additionalProperties' => false,
        'required' => ['nombre', 'fechas', 'categorias', 'precio', 'premios', 'patrocinadores', 'enlace', 'extra'],
        'properties' => array_fill_keys(['nombre', 'fechas', 'categorias', 'precio', 'premios', 'patrocinadores', 'enlace', 'extra'], ['type' => 'string'])];
    $file = $mime === 'application/pdf'
        ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]]
        : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]];
    return ai_json(
        [$file, ['type' => 'text', 'text' => 'Extrae los datos de este cartel de torneo de pádel. Deja vacío ("") lo que no aparezca. En "fechas" pon el texto de fechas tal como se entiende (por ejemplo "14 y 15 de junio"). En "extra" resume en una línea cualquier otro dato útil (sede, horario, regalos).']],
        $schema,
        'Extraes datos de carteles de torneos de pádel con exactitud. Nunca inventes datos que no estén en el cartel.',
        'low',
        4000
    );
}

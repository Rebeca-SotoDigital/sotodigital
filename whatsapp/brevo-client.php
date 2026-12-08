<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/campaign-leads.php';

function sotoBrevoPerfilLead(array $lead): array
{
    $web = trim((string)($lead['sitio_web'] ?? ''));
    if ($web !== '' && !preg_match('~^https?://~i', $web)) $web = 'https://' . $web;
    $host = filter_var($web, FILTER_VALIDATE_URL) ? parse_url($web, PHP_URL_HOST) : null;
    $objetivo = (string)($lead['objetivo'] ?? '');
    $categoriaObjetivo = match (true) {
        preg_match('/\b(?:ventas?|vender|compras?)\b/iu', $objetivo) === 1 => 'ventas',
        preg_match('/\b(?:consultas?|llamadas?|contactos?|reservas?|citas?)\b/iu', $objetivo) === 1 => 'consultas',
        preg_match('/visibilidad|dar a conocer|aparecer|atraer clientes/iu', $objetivo) === 1 => 'visibilidad',
        default => 'orientacion',
    };
    $contacto = [
        'name' => (string)($lead['nombre'] ?? ''), 'surname' => (string)($lead['apellidos'] ?? ''),
        'company' => (string)($lead['negocio'] ?? ''), 'email' => (string)($lead['email'] ?? ''),
        'website' => is_string($host) && str_contains($host, '.') ? $web : '',
        'phone' => campaign_brevo_phone((string)($lead['telefono_contacto'] ?? '')),
        'message' => (string)($lead['necesidad'] ?? ''), 'objective' => $categoriaObjetivo,
    ];
    return $contacto + campaign_score($contacto);
}

/** Ambas entradas de WhatsApp usan la misma ficha de contacto. */
function sotoBrevoGuardarContacto(array $config, array $lead, ?callable $http = null, bool $incluirLista = true): int
{
    $perfil = sotoBrevoPerfilLead($lead);
    $email = trim($perfil['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email de lead inválido');
    $lista = (int)($config['brevo_list_id'] ?? 0);
    if ($incluirLista && $lista !== 6) throw new RuntimeException('La lista de leads de Brevo debe ser la 6');

    $http ??= 'campaign_http';
    $headers = ['api-key: ' . $config['brevo_api_key']];
    $url = 'https://api.brevo.com/v3/contacts';
    $schema = campaign_brevo_schema($http, $headers);
    if ($schema === null) throw new RuntimeException('Metadatos de contacto Brevo no disponibles');
    $resumen = mb_substr($perfil['message'], 0, 240);
    $fecha = substr((string)($lead['creado_en'] ?? ''), 0, 10);
    $valores = [
        'FIRSTNAME' => $perfil['name'], 'LASTNAME' => $perfil['surname'], 'EMPRESA' => $perfil['company'],
        'WEB_CLIENTE' => $perfil['website'], 'ORIGEN' => 'WhatsApp', 'MENSAJE_LEAD' => $perfil['message'],
        'PUNTUACION' => $perfil['score'], 'POTENCIAL' => $perfil['category'], 'VERSION_PUNTUACION' => $perfil['score_version'],
        'IA_NECESIDADES' => $resumen, 'RESUMEN_IA' => $resumen,
        'FECHA_ALTA_LEAD' => $fecha, 'FECHA_RGPD' => $fecha,
        'RGPD_ACEPTADO' => ($lead['consentimiento'] ?? false) === true,
    ];
    if (!$valores['RGPD_ACEPTADO']) unset($valores['RGPD_ACEPTADO']);
    $atributos = campaign_brevo_attributes($valores, $schema);
    if ($perfil['phone'] !== '') {
        foreach (['SMS', 'WHATSAPP'] as $campo) if (isset($schema[$campo])) $atributos[$campo] = $perfil['phone'];
    }

    $existing = brevo_contact_lookup($email, $perfil['phone'], $headers, $http, true);
    if ($existing['status'] === 404) {
        $payload = ['email' => $email, 'attributes' => $atributos, 'updateEnabled' => false];
        if ($incluirLista) $payload['listIds'] = [$lista];
        $created = $http($url, $headers, $payload, 10, 'POST');
        if ($created['status'] === 201 && !empty($created['body']['id'])) return (int)$created['body']['id'];
        // A parallel worker may have created the contact after our lookup.
        if (!(in_array($created['status'], [400, 409], true) && ($created['body']['code'] ?? null) === 'duplicate_parameter')) {
            brevo_opportunity_log('whatsapp_contact_create', $created['status']);
            throw new RuntimeException('Brevo contact creation pending');
        }
        $existing = brevo_contact_lookup($email, $perfil['phone'], $headers, $http, true);
    }

    $contacto = $existing['body'];
    $id = (int)($contacto['id'] ?? 0);
    if ($existing['status'] !== 200 || $id < 1) throw new RuntimeException('No se pudo verificar el contacto en Brevo');
    $actuales = $contacto['attributes'] ?? [];
    if (!empty($contacto['email']) && strcasecmp($contacto['email'], $email) !== 0) {
        // A match by phone does not authorize replacing existing identifiers or identity fields.
        $atributos = array_filter($atributos, static fn($valor, $campo) => empty($actuales[$campo]), ARRAY_FILTER_USE_BOTH);
    }
    $cambios = array_filter($atributos, static fn($valor, $campo) => ($actuales[$campo] ?? null) !== $valor, ARRAY_FILTER_USE_BOTH);
    $payload = $cambios ? ['attributes' => $cambios] : [];
    if ($incluirLista && is_array($contacto['listIds'] ?? null) &&
        !in_array($lista, array_map('intval', $contacto['listIds']), true) &&
        !in_array($lista, array_map('intval', $contacto['listUnsubscribed'] ?? []), true)) {
        $payload['listIds'] = [$lista];
    }
    if ($payload) {
        $result = $http($url . '/' . $id . '?identifierType=contact_id', $headers, $payload, 10, 'PUT');
        if ($result['status'] < 200 || $result['status'] >= 300) {
            brevo_opportunity_log('whatsapp_contact_update', $result['status']);
            throw new RuntimeException('Brevo contact update failed');
        }
    }
    return $id;
}

function sotoBrevoCorreosLead(array $config, array $lead): array
{
    $perfil = sotoBrevoPerfilLead($lead);
    $row = [
        'channel' => 'whatsapp', 'service' => ($lead['servicio'] ?? '') ?: 'Orientación comercial',
        'brevo_contact_id' => $lead['brevo_contact_id'] ?? null, 'ai_summary' => $perfil['message'], 'ai_next_step' => '',
    ];
    $perfil['name'] = trim($perfil['name'] . ' ' . $perfil['surname']);
    $perfil['business_context'] = array_intersect_key($lead, array_flip(['actividad', 'ubicacion', 'objetivo']));
    return campaign_email_messages($row, $perfil, $perfil, $config['lead_notification_email']);
}

function sotoBrevoEnviarCorreoLead(array $config, array $lead, string $tipo, ?callable $http = null): string
{
    $http ??= 'campaign_http';
    $mensaje = sotoBrevoCorreosLead($config, $lead)[$tipo];
    $payload = campaign_email_payload($mensaje, $config['brevo_sender_email'], 'whatsapp-' . $lead['id'] . '-' . $tipo);
    $result = $http('https://api.brevo.com/v3/smtp/email', ['api-key: ' . $config['brevo_api_key']], $payload, 10, 'POST');
    if ($result['status'] !== 201 || !is_string($result['body']['messageId'] ?? null)) {
        brevo_opportunity_log('whatsapp_' . $tipo, $result['status']);
        throw new RuntimeException('Brevo no confirmó el correo');
    }
    return $result['body']['messageId'];
}

/** Read-only view for the authenticated Arsys diagnostic. */
function sotoBrevoDiagnosticar(string $key, ?string $dealId = null, ?callable $http = null): array
{
    if ($key === '') return ['estado' => 'falta_credencial'];
    $http ??= 'campaign_http';
    $get = static fn(string $ruta): array => $http('https://api.brevo.com/v3/' . $ruta, ['api-key: ' . $key], [], 5, 'GET');
    $schema = $get('contacts/attributes');
    $workflows = $get('automation/workflows?name=SD-01');
    $salida = [
        'http_atributos_contacto' => $schema['status'], 'http_automatizaciones' => $workflows['status'],
        'atributos_contacto' => [], 'sd_01' => [],
    ];
    foreach ($schema['body']['attributes'] ?? [] as $field) {
        if (in_array($field['name'] ?? '', ['FIRSTNAME', 'LASTNAME', 'SMS', 'WHATSAPP', 'ORIGEN', 'PUNTUACION', 'POTENCIAL', 'IA_NECESIDADES'], true)) {
            $salida['atributos_contacto'][] = array_intersect_key($field, array_flip(['name', 'type', 'category']));
        }
    }
    foreach (array_slice($workflows['body']['workflows'] ?? [], 0, 3) as $workflow) {
        $id = (int)($workflow['id'] ?? 0);
        if ($id < 1) continue;
        $detalle = $get('automation/workflows/' . $id);
        $body = $detalle['body'];
        $salida['sd_01'][] = [
            'id' => $id, 'estado' => $body['status'] ?? $workflow['status'] ?? null, 'http' => $detalle['status'],
            'disparadores' => array_map(static fn(array $trigger) => array_intersect_key($trigger,
                array_flip(['id', 'type', 'event_name', 'incomplete', 'reentry'])), $body['triggers'] ?? []),
            'acciones' => array_column($body['steps'] ?? [], 'type'),
        ];
    }
    if ($dealId !== null) {
        $tasks = $get('crm/tasks?' . http_build_query(['filter' => ['deals' => $dealId]]));
        $salida['http_tareas_ultima_oportunidad'] = $tasks['status'];
        $salida['tareas_ultima_oportunidad'] = is_array($tasks['body']['items'] ?? null) ? count($tasks['body']['items']) : null;
    }
    return $salida;
}

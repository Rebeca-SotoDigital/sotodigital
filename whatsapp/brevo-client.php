<?php
declare(strict_types=1);

/** Cliente HTTP mínimo para la API v3 de Brevo. Nunca registra claves ni datos personales. */
function sotoBrevoRequest(string $apiKey, string $endpoint, array $payload): array
{
    $ch = curl_init('https://api.brevo.com/v3/' . ltrim($endpoint, '/'));
    if ($ch === false) {
        throw new RuntimeException('No se pudo iniciar cURL');
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'api-key: ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    try {
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false) {
            throw new RuntimeException('Fallo de transporte de Brevo');
        }
        return ['status' => $status, 'body' => (string) $body];
    } finally {
        curl_close($ch);
    }
}

function sotoBrevoGuardarContacto(array $config, array $lead, ?callable $http = null): void
{
    $email = trim((string) ($lead['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email de lead inválido');
    if ((int) ($config['brevo_list_id'] ?? 0) !== 6) throw new RuntimeException('La lista de leads de Brevo debe ser la 6');

    require_once __DIR__ . '/../includes/campaign-leads.php';
    $http ??= 'campaign_http';
    $headers = ['api-key: ' . $config['brevo_api_key']];
    $url = 'https://api.brevo.com/v3/contacts';
    $phone = campaign_brevo_phone((string) ($lead['telefono_contacto'] ?? $lead['telefono_whatsapp'] ?? ''));
    $existing = brevo_contact_lookup($email, $phone, $headers, $http, true);
    if ($existing['status'] === 404) {
        $attributes = ['FNAME' => (string) $lead['nombre'], 'ORIGEN' => 4];
        if ($phone !== '') $attributes['WHATSAPP'] = $phone;
        $created = $http($url, $headers, [
            'email' => $email, 'attributes' => $attributes, 'listIds' => [6],
            'updateEnabled' => false, 'emailBlacklisted' => true,
        ], 10, 'POST');
        if ($created['status'] === 201) return;
        if (!in_array($created['status'], [400, 409], true) ||
            ($created['body']['code'] ?? null) !== 'duplicate_parameter') {
            brevo_opportunity_log('whatsapp_contact_create', $created['status']);
            throw new RuntimeException('Brevo contact creation failed');
        }
        // The opportunity worker may have created the contact in parallel.
        $existing = brevo_contact_lookup($email, $phone, $headers, $http, true);
    }

    $contact = $existing['body'];
    if ($existing['status'] !== 200 || empty($contact['id']) || !is_array($contact['listIds'] ?? null) ||
        !is_array($contact['listUnsubscribed'] ?? [])) {
        throw new RuntimeException('No se pudo verificar el contacto existente en Brevo');
    }
    if (in_array(6, array_map('intval', $contact['listIds']), true) ||
        in_array(6, array_map('intval', $contact['listUnsubscribed'] ?? []), true)) return;

    // Preserve all existing attributes, primary email and marketing preferences.
    $result = $http($url . '/' . (int) $contact['id'] . '?identifierType=contact_id', $headers, ['listIds' => [6]], 10, 'PUT');
    if ($result['status'] !== 204) {
        brevo_opportunity_log('whatsapp_contact_update', $result['status']);
        throw new RuntimeException('Brevo contact update failed');
    }
}

function sotoBrevoAvisarLead(array $config, array $lead): string
{
    $escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $campos = [
        'Nombre' => (string) ($lead['nombre'] ?? ''),
        'Negocio' => (string) ($lead['negocio'] ?? ''),
        'Email' => (string) ($lead['email'] ?? ''),
        'Teléfono de contacto' => (string) ($lead['telefono_contacto'] ?? 'Pendiente de confirmar'),
        'Necesidad' => (string) ($lead['necesidad'] ?? ''),
        'Solicitud' => (string) ($lead['solicitud_id'] ?? $lead['id'] ?? ''),
        'Fecha' => (string) ($lead['creado_en'] ?? ''),
        'Origen' => 'WhatsApp',
    ];
    foreach (['actividad' => 'Actividad', 'ubicacion' => 'Ubicación', 'sitio_web' => 'Web actual', 'servicio' => 'Servicio solicitado',
        'objetivo' => 'Objetivo'] as $campo => $etiqueta) {
        if (isset($lead[$campo])) $campos[$etiqueta] = (string)$lead[$campo];
    }
    $html = '<html><body><h2>Nuevo lead confirmado — Soto Digital</h2><table cellpadding="8" border="1" cellspacing="0">';
    $texto = "Nuevo lead confirmado — Soto Digital\n\n";
    foreach ($campos as $etiqueta => $valor) {
        $html .= '<tr><th align="left">' . $escape($etiqueta) . '</th><td>' . nl2br($escape($valor)) . '</td></tr>';
        $texto .= $etiqueta . ': ' . $valor . "\n";
    }
    $html .= '</table><p>Notificación interna: no se ha enviado ninguna propuesta automáticamente.</p></body></html>';
    $result = sotoBrevoRequest(
        (string) $config['brevo_api_key'],
        'smtp/email',
        [
            'sender' => ['name' => 'Soto Digital - Agente IA', 'email' => (string) $config['brevo_sender_email']],
            'to' => [['email' => (string) $config['lead_notification_email']]],
            'subject' => 'Nuevo lead WhatsApp IA | ' . mb_substr((string) $lead['negocio'], 0, 100),
            'htmlContent' => $html,
            'textContent' => $texto,
        ]
    );
    $response = json_decode($result['body'], true);
    if ($result['status'] !== 201 || !is_array($response) || !is_string($response['messageId'] ?? null)) {
        throw new RuntimeException('Brevo no confirmó el aviso (HTTP ' . $result['status'] . ')');
    }
    return $response['messageId'];
}

<?php
declare(strict_types=1);

define('CAMPAIGN_TEST_HARNESS', true);
require_once __DIR__ . '/../../includes/campaign-worker.php';
require_once __DIR__ . '/../../whatsapp/queue-worker.php';
require_once __DIR__ . '/../../whatsapp/brevo-opportunities.php';
require_once __DIR__ . '/../../whatsapp/lead-notifier.php';
require_once __DIR__ . '/brevo-schema-fixture.php';

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$transport = static function (string $url, array $headers, array $payload, int $timeout, string $method): array {
    $file = getenv('SOTO_OPPORTUNITY_TEST_DIR') . '/mock.json';
    $mock = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $response = static fn(int $status, array $body = []) => ['status' => $status, 'body' => $body];

    if (str_contains($url, '/siteverify')) {
        return $response(200, ['success' => $payload['response'] === 'valid', 'action' => 'proposal', 'hostname' => 'fixture.invalid']);
    }
    if (str_contains($url, '/smtp/email')) {
        $mock['emails']++;
        $mock['sent_mail'][] = $payload;
        file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
        return $response(201, ['messageId' => 'email-' . $mock['emails']]);
    }
    if ($method === 'GET' && str_ends_with($url, '/contacts/attributes')) {
        $schema = array_values(array_filter(campaign_brevo_test_schema(), static fn($attribute) => $attribute['name'] !== 'POTENCIAL'));
        foreach (['LASTNAME', 'SMS', 'WHATSAPP'] as $name) $schema[] = ['name' => $name, 'type' => 'text', 'category' => 'normal'];
        $schema[] = ['name' => 'POTENCIAL', 'type' => 'category', 'category' => 'category', 'enumeration' => [
            ['value' => 11, 'label' => 'Frío'], ['value' => 12, 'label' => 'Templado'], ['value' => 13, 'label' => 'Caliente'],
        ]];
        return $response(200, ['attributes' => $schema]);
    }
    if ($method === 'GET' && str_contains($url, '/automation/workflows?')) {
        return $response(200, ['workflows' => [['id' => 101, 'status' => 'active']]]);
    }
    if ($method === 'GET' && str_ends_with($url, '/automation/workflows/101')) {
        return $response(200, ['status' => 'active', 'triggers' => [['type' => 'deal_created', 'reentry' => ['allowed' => false]]],
            'steps' => [['type' => 'create_task']]]);
    }
    if ($method === 'GET' && str_contains($url, '/crm/tasks?')) {
        return $response(200, ['items' => []]);
    }
    if ($method === 'GET' && str_contains($url, '/contacts/')) {
        $identifier = rawurldecode(basename((string)parse_url($url, PHP_URL_PATH)));
        if ($identifier === 'merceria@example.invalid' || $identifier === '+34611222333') {
            $contact = $mock['contacts']['merceria@example.invalid'] ?? null;
            return $contact ? $response(200, $contact) : $response(404);
        }
        return $response(200, ['id' => 42]);
    }
    if ($method === 'POST' && str_ends_with($url, '/v3/contacts')) {
        check($payload['email'] === 'merceria@example.invalid' && !isset($mock['contacts'][$payload['email']]),
            'Unexpected or duplicate contact creation');
        check(!array_key_exists('emailBlacklisted', $payload) && !isset($payload['attributes']['FNAME']), 'Contact creation blacklisted the email or used the wrong name attribute');
        $mock['contacts'][$payload['email']] = ['id' => 43, 'email' => $payload['email'], 'payload' => $payload,
            'attributes' => $payload['attributes'], 'listIds' => $payload['listIds'] ?? []];
        file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
        return $response(201, ['id' => 43]);
    }
    if ($method === 'PUT' && str_contains($url, '/v3/contacts/')) {
        check(!array_key_exists('emailBlacklisted', $payload) && !array_key_exists('smtpBlacklistSender', $payload),
            'An existing contact’s email preferences were changed');
        if (str_contains($url, '/contacts/43?')) {
            $contact = &$mock['contacts']['merceria@example.invalid'];
            $contact['attributes'] = array_replace($contact['attributes'], $payload['attributes'] ?? []);
            $contact['listIds'] = $payload['listIds'] ?? $contact['listIds'];
            file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
        }
        return $response(204);
    }

    if (str_ends_with($url, '/crm/attributes/deals')) {
        return $response(200, [
            ['label' => 'Servicio solicitado', 'internalName' => 'test_service', 'attributeTypeName' => 'category',
                'attributeOptions' => [['key' => 'test_ads', 'value' => 'Google Ads'], ['key' => 'test_site', 'value' => 'Diseño web']]],
            ['label' => 'Prioridad comercial', 'internalName' => 'test_priority', 'attributeTypeName' => 'category',
                'attributeOptions' => [['key' => 'test_high', 'value' => 'Alta'], ['key' => 'test_medium', 'value' => 'Media'], ['key' => 'test_low', 'value' => 'Baja']]],
            ['label' => 'Próximo seguimiento', 'internalName' => 'test_followup', 'attributeTypeName' => 'date'],
        ]);
    }
    if ($method === 'GET' && str_contains($url, '/v3/companies?')) {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $companyQuery);
        $company = $mock['companies'][$companyQuery['filters']['attributes.name']] ?? null;
        return $response(200, ['items' => $company ? [$company] : []]);
    }
    if ($method === 'POST' && str_ends_with($url, '/v3/companies')) {
        check($payload['linkedContactsIds'] === [42], 'Company was not linked to the known contact');
        $id = 'company-' . (count($mock['companies'] ?? []) + 1);
        $mock['companies'][$payload['name']] = ['id' => $id,
            'attributes' => ['name' => $payload['name']] + $payload['attributes'], 'linkedContactsIds' => $payload['linkedContactsIds']];
        file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
        return $response(201, ['id' => $id]);
    }
    check(str_contains($url, '/crm/deals'), 'Unexpected operation: ' . $url);
    if ($method === 'POST') {
        $id = 'deal-' . (count($mock['posts']) + 1);
        $mock['posts'][] = $payload;
        $mock['deals'][$payload['name']] = ['id' => $id, 'attributes' => $payload['attributes'] + ['deal_name' => $payload['name']]];
        $status = $mock['nextStatus'];
        $mock['nextStatus'] = 201;
        file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
        return $status === 201 ? $response(201, ['id' => $id]) : $response($status);
    }

    if (preg_match('~/crm/deals/(deal-[0-9]+)$~', $url, $match)) {
        foreach ($mock['deals'] as &$item) {
            if ($item['id'] !== $match[1]) continue;
            if ($method === 'GET') return $response(200, $item);
            check($method === 'PATCH', 'Unexpected deal detail action');
            $item['attributes']['deal_name'] = $payload['name'];
            file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
            return $response(204);
        }
        return $response(404);
    }
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
    $name = $query['filters']['attributes.deal_name'];
    $mock['lookups'][] = $name;
    file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
    $item = $mock['visible'] ? ($mock['deals'][$name] ?? null) : null;
    return $response(200, ['items' => $item ? [$item] : []]);
};
$GLOBALS['campaign_test_http'] = $transport;

// Run the real form endpoint in a fresh process, with a pre-issued test session.
if (($argv[1] ?? '') === 'submit') {
    session_save_path(getenv('SOTO_OPPORTUNITY_TEST_DIR'));
    session_id('test-' . $argv[2]);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_ACCEPT'] = 'application/json';
    $_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
    campaign_session();
    $_SESSION['campaign_csrf'] = 'fixture';
    $_SESSION['campaign_submission'] = $argv[2];
    $_POST = [
        'service' => 'google-ads', 'csrf' => 'fixture', 'submission' => $argv[2], 'name' => 'Test interno',
        'email' => 'internal@example.invalid', 'privacy' => '1', 'sector' => 'servicios', 'objective' => 'orientacion',
        'budget' => 'por-definir', 'urgency' => 'explorando', 'cf-turnstile-response' => $argv[3],
    ];
    require __DIR__ . '/../../api/lead.php';
}

$directory = sys_get_temp_dir() . '/soto-opportunities-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
file_put_contents($directory . '/config.php', "<?php return [];");
$settings = [
    'SOTO_CONFIG_FILE' => $directory . '/config.php',
    'SOTO_OPPORTUNITY_TEST_DIR' => $directory,
    'CAMPAIGN_DATA_DIR' => $directory,
    'CAMPAIGN_RATE_SECRET' => 'fixture',
    'CAMPAIGN_ALLOWED_HOSTS' => 'fixture.invalid',
    'CAMPAIGN_PROCESS_ON_SUBMIT' => '1',
    'TURNSTILE_SITE_KEY' => 'fixture',
    'TURNSTILE_SECRET_KEY' => 'fixture',
    'BREVO_API_KEY' => 'xkeysib-test-only',
    'BREVO_LIST_ID' => '0',
    'CAMPAIGN_MAIL_FROM' => 'sender@example.invalid',
    'BREVO_PIPELINE_ID' => 'test-pipeline',
    'BREVO_NEW_STAGE_ID' => 'test-stage',
    'BREVO_OPPORTUNITY_OWNER' => 'test-owner',
    'BREVO_OPPORTUNITY_ORIGIN_ATTRIBUTE' => 'test_deal_origin',
    'BREVO_OPPORTUNITY_COMMERCIAL_DETAILS' => ($argv[1] ?? '') === 'commercial' ? '1' : '0',
    'BREVO_OPPORTUNITY_SERVICE_LABELS' => '{"google-ads":["Google Ads"],"diseno-web":["Página web","Diseño web"]}',
    'BREVO_OPPORTUNITY_WEB_ENABLED' => '0',
    'BREVO_OPPORTUNITY_WEB_START_UTC' => gmdate('Y-m-d\TH:i:s\Z', time() - 60),
    'BREVO_OPPORTUNITY_WEB_ORIGIN_OPTION' => 'test-web',
    'BREVO_OPPORTUNITY_WHATSAPP_ENABLED' => '0',
    'BREVO_OPPORTUNITY_WHATSAPP_START_UTC' => gmdate('Y-m-d\TH:i:s\Z', time() - 60),
    'BREVO_OPPORTUNITY_WHATSAPP_ORIGIN_OPTION' => 'test-whatsapp',
    'SOTO_QUEUE_DIR' => $directory . '/queue',
    'SOTO_EVENTS_DIR' => $directory . '/events',
    'SOTO_JOURNAL_DIR' => $directory . '/journal',
    'SOTO_CONVERSATIONS_DIR' => $directory . '/conversations',
    'SOTO_PIPELINE_DIR' => $directory . '/pipeline',
    'SOTO_LEADS_DIR' => $directory . '/leads',
];
foreach ($settings as $key => $value) putenv($key . '=' . $value);
// campaign_config treats an unset environment variable as a lookup in this empty private config.
putenv('ANTHROPIC_API_KEY');

$readMock = fn() => json_decode(file_get_contents($directory . '/mock.json'), true, 512, JSON_THROW_ON_ERROR);
$writeMock = fn(array $mock) => file_put_contents($directory . '/mock.json', json_encode($mock, JSON_THROW_ON_ERROR));
$submit = static function (string $id, string $token = 'valid'): bool {
    $process = proc_open([PHP_BINARY, __FILE__, 'submit', $id, $token], [1 => ['pipe', 'w']], $pipes);
    $result = json_decode(stream_get_contents($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
    fclose($pipes[1]);
    check(proc_close($process) === 0, 'Form subprocess failed');
    return $result['ok'];
};
$verifyCard = static function (array $card, string $origin, string $name, int $contactId = 42): void {
    check($card['name'] === $name && $card['linkedContactsIds'] === [$contactId], 'Wrong request or contact');
    $core = array_intersect_key($card['attributes'], array_flip(['pipeline', 'deal_stage', 'deal_owner', 'test_deal_origin']));
    check($core === [
        'pipeline' => 'test-pipeline', 'deal_stage' => 'test-stage', 'deal_owner' => 'test-owner',
        'test_deal_origin' => $origin
    ], 'Wrong pipeline, stage, owner or deal origin');
    if (brevo_opportunity_enriched()) {
        check(($card['attributes']['test_priority'] ?? '') === ($origin === 'test-web' ? 'test_low' : 'test_medium'), 'Wrong commercial priority');
        check(preg_match('/^\d{4}-\d{2}-\d{2}$/', $card['attributes']['test_followup'] ?? '') === 1, 'Missing follow-up');
    }
};
try {
    $writeMock(['deals' => [], 'posts' => [], 'lookups' => [], 'nextStatus' => 201, 'visible' => true, 'emails' => 0]);

    $old = str_repeat('a', 32);
    check($submit($old) && !$readMock()['posts'], 'Disabled web channel created a deal');
    $db = campaign_db();
    $db->exec("UPDATE leads SET created_at='2000-01-01T00:00:00+00:00'");
    putenv('BREVO_OPPORTUNITY_WEB_ENABLED=1');
    check(!$submit(str_repeat('b', 32), 'invalid'), 'Antispam accepted invalid token');

    $web = str_repeat('c', 32);
    $writeMock(array_replace($readMock(), ['nextStatus' => 0, 'visible' => false]));
    check($submit($web), 'Ambiguous deal response blocked the form');
    $row = $db->query("SELECT * FROM leads WHERE id='$web'")->fetch(PDO::FETCH_ASSOC);
    check(json_decode($row['payload'], true)['category'] === 'frio' && $row['deal_state'] === 'sending', 'Cold lead missing or not reconciling');
    check($submit($web), 'Form replay failed');
    campaign_run_queue($db);
    check(count($readMock()['posts']) === 1, 'Empty reconciliation duplicated web deal');
    $writeMock(array_replace($readMock(), ['visible' => true]));
    campaign_run_queue($db);
    campaign_run_queue($db);
    $mock = $readMock();
    check(count($mock['posts']) === 1 && count($mock['lookups']) >= 2 && $mock['emails'] === 4, 'Web retries, historical cutoff or existing emails failed');
    check($db->query("SELECT brevo_deal_id FROM leads WHERE id='$web'")->fetchColumn() === 'deal-1', 'Web reconciliation did not persist deal');
    $verifyCard($mock['posts'][0], 'test-web', 'Solicitud Web ' . $web);

    $phone = '34999998888';
    $replyId = $reply = '';
    $sequence = 0;
    $meta = static function (string $to, string $text) use (&$replyId, &$reply, &$sequence): array {
        $reply = $text;
        $replyId = 'wamid.outbound-fixture-' . $sequence;
        return ['http_status' => 200, 'body' => json_encode(['messages' => [['id' => $replyId]]], JSON_THROW_ON_ERROR)];
    };
    $turn = static function (string $text, string $intent, array $fields = [], ?string $context = null, string $topic = 'general', ?string $sender = null) use ($phone, $meta, &$reply, &$sequence): string {
        $reply = '';
        $id = 'wamid.inbound-fixture-' . ++$sequence;
        $message = ['from' => $sender ?? $phone, 'id' => $id, 'text' => ['body' => $text], 'type' => 'text', 'timestamp' => (string)time()];
        if ($context !== null) $message['context'] = ['id' => $context];
        $event = ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [[
            'field' => 'messages', 'value' => ['messages' => [$message]],
        ]]]]];
        check(procesarEventoWebhook($event)['encolados'] === 1, 'Webhook did not queue the message');
        check(procesarEventoWebhook($event)['duplicados'] === 1, 'Webhook accepted the same message twice');
        $extract = static function (array $payload) use ($intent, $topic, $fields): array {
            if (isset($fields['respuesta_conversacional'])) {
                check(str_contains($payload['system'], 'Escucha antes de recomendar servicios.') &&
                    isset($payload['tools'][0]['input_schema']['properties']['ofrece_valoracion']),
                    'The conversational response was not requested with the original WhatsApp instructions');
            }
            return ['content' => [[
                'type' => 'tool_use', 'name' => 'extraer_datos_comerciales',
                'input' => ['intencion' => $intent, 'tema' => $topic] + $fields,
            ]]];
        };
        $result = procesarColaWhatsApp($meta, 1, null, $extract);
        check($result['completados'] === 1, 'Worker did not process the v2 message: ' . $id);
        return $reply;
    };
    $attemptId = 'wamid.inbound-transient-fixture';
    check(sotoEncolarMensajeSeguro('34999996666', $attemptId, 'Hola', (string)time()) === 'encolado', 'Could not queue transient fixture');
    $tempFailure = static function (): never { throw new ExtraccionClaudeTemporal('Fixture'); };
    $result = procesarColaWhatsApp($meta, 1, null, $tempFailure);
    $transientPath = sotoQueueDirectory() . '/' . hash('sha256', $attemptId) . '.json';
    $transientRecord = json_decode(file_get_contents($transientPath), true, 512, JSON_THROW_ON_ERROR);
    check($result['omitidos'] === 1 && $reply === '' && $transientRecord['estado'] === 'pendiente',
        'Temporary classifier failure did not leave the message pending without sending');
    $result = procesarColaWhatsApp($meta, 1, null, static fn() => ['content' => [[
        'type' => 'tool_use', 'name' => 'extraer_datos_comerciales',
        'input' => ['intencion' => 'informacion', 'tema' => 'saludo'],
    ]]]);
    check($result['completados'] === 1, 'Pending message was not processed after the provider recovered');
    $corruptPath = sotoQueueDirectory() . '/' . hash('sha256', 'wamid.corrupt-fixture') . '.json';
    file_put_contents($corruptPath, '{"estado":');
    $badOwner = '34999995555';
    $inconsistentPath = sotoQueueDirectory() . '/' . hash('sha256', 'wamid.inconsistent-fixture') . '.json';
    file_put_contents($inconsistentPath, json_encode(['telefono' => $badOwner, 'message_id' => 'wamid.inconsistent-fixture', 'estado' => 'invalid'], JSON_THROW_ON_ERROR));
    check(sotoEncolarMensajeSeguro($badOwner, 'wamid.blocked-fixture', 'Hola', (string)time()) === 'encolado', 'Could not queue owned fixture');
    $plan = planificarColaWhatsApp();
    check($plan['registros_invalidos'] === 2 && $plan['total_bloqueados'] === 1 && $plan['total_elegibles'] === 0,
        'Invalid records should be reported and block only an identifiable owner');
    check(str_contains($turn('Hola', 'informacion', [], null, 'saludo'), '¿En qué podemos ayudarte?'),
        'Expected a greeting before opening sales advice');
    check(str_contains($turn('Quiero informacion', 'informacion'), '¿Qué necesitas para tu negocio?'),
        'Expected an initial question for an open information request');
    $salesQuestion = $turn('Aumentar mis ventas', 'informacion');
    check(str_contains($salesQuestion, '¿Te compran ahora por la web') && file_get_contents($corruptPath) === '{"estado":',
        'Corrupt queue record interrupted healthy conversations or was modified');
    $salesChannel = $turn('Por web', 'informacion', [], null, 'web');
    check(str_contains($salesChannel, 'Ya vendes por la web') && str_contains($salesChannel, 'completar el pedido'),
        'A short channel answer lost its sales context');
    $purchaseGoal = $turn('Comprar mi producto', 'informacion', [], null, 'web');
    check(str_contains($purchaseGoal, 'comprar directamente en la web') && str_contains($purchaseGoal, '¿Qué producto vendes?') &&
        !str_contains($purchaseGoal, 'Qué te gustaría que hicieran'), 'The purchase objective fell back to the generic web response');
    $productAnswer = $turn('Jabones artesanales', 'informacion', ['actividad' => 'Jabones artesanales'], null, 'web');
    check(str_contains($productAnswer, 'enlace a tu web') && count(glob(leadDirectory() . '/*.json')) === 0,
        'Sales advice did not advance or it registered a request without authorization');
    $reminder = $turn('Ya te lo he dicho', 'informacion');
    check(str_contains($reminder, 'ya me dijiste que quieres aumentar las ventas') && str_contains($reminder, 'enlace a tu web'),
        'The reminder did not use the already stated goal');
    check(str_contains($turn('https://example.invalid', 'informacion', [], null, 'web'), 'Ya tengo el enlace'),
        'The website response was dropped from the active sales conversation');
    check(str_contains($turn('Quiero aparecer en Google para que me llamen para pedir cita', 'informacion'), 'enlace a tu ficha'),
        'A search question repeated a web design question');

    // Keep the remaining lead test isolated from the deliberate bad queue fixtures.
    unlink($corruptPath);
    unlink($inconsistentPath);
    unlink(sotoQueueDirectory() . '/' . hash('sha256', 'wamid.blocked-fixture') . '.json');

    $tractorShop = '34999994444';
    $turn('Hola', 'informacion', topic: 'saludo', sender: $tractorShop);
    $turn('Quiero informacion', 'informacion', sender: $tractorShop);
    $turn('Aumentar mis ventas', 'informacion', sender: $tractorShop);
    $turn('Por web', 'informacion', topic: 'web', sender: $tractorShop);
    check(str_contains($turn('si', 'informacion', sender: $tractorShop), '¿qué producto vendes?'),
        'Affirmative checkout answer did not advance to the product');
    check(str_contains($turn('tractores', 'informacion', ['actividad' => 'tractores'], sender: $tractorShop), 'enlace a tu web'),
        'The one-word product answer did not advance to the website');
    check(str_contains($turn('www.tractores.example', 'informacion', topic: 'web', sender: $tractorShop), 'pocas visitas'),
        'Receiving the website did not start sales guidance');
    check(str_contains($turn('quiero que me orientes', 'informacion', sender: $tractorShop), 'pedidos de los últimos 30 días'),
        'Asking for guidance after sharing the website restarted the conversation');
    check(str_contains($turn('todo eso', 'informacion', sender: $tractorShop), 'panel de tu tienda'),
        'A broad answer did not advance to the first practical step');
    check(str_contains($turn('ayuda y guia', 'informacion', sender: $tractorShop), 'dime qué ves en el panel'),
        'The agent repeated the opening instead of continuing to guide the customer');
    $handoff = $turn('No sé dónde mirar', 'informacion', sender: $tractorShop);
    check(str_contains($handoff, 'Cómo se llama tu negocio') && !str_contains($handoff, 'correo de contacto'),
        'The agent jumped to personal details before finishing the business qualification');
    $serviceQuestion = $turn('Tractores Norte', 'informacion', ['negocio' => 'Tractores Norte'], sender: $tractorShop);
    check(str_contains($serviceQuestion, 'Qué servicio necesitas'),
        'The handoff did not reuse the product, website and goal already shared');
    check(str_contains($turn('Necesito orientación', 'informacion', sender: $tractorShop), 'Qué te está costando'),
        'A customer who does not know which service they need could not finish the qualification');
    $contactQuestion = $turn('Muchas visitas pero muy pocos pedidos', 'informacion',
        ['necesidad' => 'Muchas visitas pero muy pocos pedidos'], sender: $tractorShop);
    check(str_contains($contactQuestion, 'nombre y un correo de contacto'),
        'The handoff did not ask for contact details after completing the business qualification');
    check(!str_contains($turn('Sí', 'informacion', sender: $tractorShop), 'solicitud está registrada'),
        'Accepting a handoff without contact details registered a request');
    check(str_contains($turn('Ana', 'informacion', ['nombre' => 'Ana'], sender: $tractorShop), 'apellidos'),
        'The handoff did not ask for a separate surname');
    $turn('García', 'datos', ['apellidos' => 'García'], sender: $tractorShop);
    check(str_contains($turn('ana@example.invalid', 'informacion', sender: $tractorShop), 'teléfono'),
        'The handoff did not require a telephone number');
    check(str_contains($turn('123', 'informacion', sender: $tractorShop), 'teléfono'), 'The handoff accepted an invalid phone');
    $handoffSummary = $turn('612 000 002', 'informacion', sender: $tractorShop);
    $handoffSummaryId = $replyId;
    check(str_contains($handoffSummary, 'responder a esta consulta') && str_contains($handoffSummary, 'Actividad: tractores') &&
        str_contains($handoffSummary, 'Web actual: www.tractores.example') && str_contains($handoffSummary, 'Objetivo: Aumentar las ventas') &&
        str_contains($handoffSummary, 'Empresa: Tractores Norte') && str_contains($handoffSummary, 'Servicio solicitado: Necesita orientación') &&
        str_contains($handoffSummary, 'Necesidad: Muchas visitas pero muy pocos pedidos'),
        'The handoff omitted the consent request or discarded the context already given');
    $turn('Dame un momento', 'informacion', sender: $tractorShop);
    check(str_contains($turn('Un segundo', 'informacion', sender: $tractorShop), 'Ya tengo tus datos'),
        'The agent repeated a generic response while waiting for authorization');
    check(str_contains($turn('Sí', 'informacion', [], 'wamid.unrelated', sender: $tractorShop), 'responde al último resumen'),
        'An unrelated reply authorized the handoff');

    $existingAdvice = '34999993333';
    guardarTurno($existingAdvice, 'user', 'www.tractores.example');
    guardarTurno($existingAdvice, 'assistant', 'Ya tengo el enlace. Si quieres una propuesta para mejorar las ventas de tu web, puedes pedírmela por aquí.');
    guardarTurno($existingAdvice, 'user', 'todo eso');
    guardarTurno($existingAdvice, 'assistant', '¿Qué necesitas para tu negocio?');
    check(str_contains($turn('ayuda y guia', 'informacion', sender: $existingAdvice), 'pedidos de los últimos 30 días'),
        'The conversation could not resume after the old controller dropped its guidance state');
    $declinedAdvice = '34999992222';
    $turn('Quiero información para Cafetería Río, una cafetería', 'informacion',
        ['negocio' => 'Cafetería Río', 'actividad' => 'una cafetería'], sender: $declinedAdvice);
    check(str_contains($turn('No sé por dónde empezar', 'informacion', sender: $declinedAdvice), 'Tienes página web'),
        'A repeated generic response discarded business details from earlier informational turns');
    check(str_contains($turn('Prefiero seguir por aquí', 'informacion', sender: $declinedAdvice), 'seguimos por aquí') &&
        !str_contains($turn('Quiero información', 'informacion', sender: $declinedAdvice), 'correo de contacto'),
        'The agent continued asking for a handoff after the customer declined');
    $stalledRequest = '34999991111';
    $turn('Quiero presupuesto para gestión de redes', 'propuesta', ['necesidad' => 'gestión de redes'], sender: $stalledRequest);
    check(str_contains($turn('Aún lo estoy pensando', 'datos', sender: $stalledRequest), 'se dedica tu negocio'),
        'The agent repeated the business-name question instead of asking another missing detail');
    check(str_contains($turn('Vendo flores', 'informacion', ['actividad' => 'Vendo flores'], sender: $stalledRequest), 'Tienes página web'),
        'The agent repeated the business-name question after learning about the activity');
    check(str_contains($turn('No', 'informacion', sender: $stalledRequest), 'Qué servicio necesitas'),
        'Having no website cancelled the qualification or skipped to personal details');

    $legacyHandoff = '34999990000';
    $legacyContact = [
        'version' => 2, 'contacto_equipo' => true, 'creado_en' => time(), 'solicitud_id' => str_repeat('d', 32),
        'datos' => ['nombre' => 'Persona de prueba', 'email' => 'legacy@example.invalid',
            'necesidad' => 'Orientación a partir de la consulta de WhatsApp.'],
    ];
    presentarResumenLead($legacyContact, 'pendiente_confirmacion');
    $legacySummaryId = 'wamid.legacy-handoff-summary';
    $legacyContact['envio'] = ['meta_hash' => hash('sha256', $legacySummaryId), 'aceptado_en' => time()];
    pipelineEstado($legacyHandoff, static fn() => ['guardar' => true, 'estado' => $legacyContact, 'resultado' => true]);
    check(str_contains($turn('Sí', 'informacion', [], $legacySummaryId, sender: $legacyHandoff), 'Cómo se llama tu negocio'),
        'A previously sent contact summary bypassed the newly required commercial context');
    check(count(glob(leadDirectory() . '/*.json')) === 0 && count($readMock()['posts']) === 1,
        'Guidance registered a WhatsApp lead or created an opportunity without authorization');

    check(!str_contains($turn('Sí', 'informacion'), 'solicitud está registrada'), 'Bare yes registered an unsolicited request');
    $firstQuestion = $turn('Quiero presupuesto para Página web.', 'propuesta', ['necesidad' => 'página web']);
    check(str_contains($firstQuestion, 'Cómo se llama tu negocio'), 'The qualification skipped the business name');
    $businessQuestion = $turn('Soy Laura de Negocio de prueba. Me dedico a la venta de flores.', 'datos', [
        'nombre' => 'LAURA', 'negocio' => 'Negocio de prueba', 'actividad' => 'venta de flores',
    ]);
    check(str_contains($businessQuestion, 'Tienes página web') && !str_contains($businessQuestion, 'se dedica'),
        'The qualification skipped the website or repeated the business activity');
    check(str_contains($turn('No', 'informacion'), 'Qué servicio necesitas'), 'No website must continue to service qualification');
    check(str_contains($turn('Diseño web', 'datos', ['servicio' => 'Diseño web']), 'más visibilidad'), 'The qualification skipped the objective');
    check(str_contains($turn('Más visibilidad', 'datos', ['objetivo' => 'Más visibilidad']), 'apellidos'), 'The qualification repeated the name');
    $turn('Pérez', 'datos', ['apellidos' => 'Pérez']);
    $turn('internal@example.invalid', 'informacion');
    $first = $turn('612 000 003', 'informacion');
    check(str_contains($first, 'autorizas que los usemos') && str_contains($first, 'Actividad: venta de flores') &&
        str_contains($first, 'Web actual: Sin web') && str_contains($first, 'Servicio solicitado: Diseño web') &&
        str_contains($first, 'Objetivo: Más visibilidad'), 'Authorization summary lost business qualification');
    $summaryId = $replyId;
    check(str_contains($turn('Sí', 'informacion', [], 'wamid.unrelated'), 'responde al último resumen'), 'Wrong quoted message authorized a request');
    check(str_contains($turn('Sí', 'informacion', [], $summaryId), 'solicitud está registrada'), 'Correct quoted authorization did not save the lead');
    check(count(glob(leadDirectory() . '/*.json')) === 1, 'Expected one request');
    procesarOportunidadWhatsApp();
    check(count($readMock()['posts']) === 1, 'Disabled WhatsApp channel created a deal');

    $historical = guardarLead('34999997777', [
        'nombre' => 'Histórica', 'negocio' => 'Negocio histórico', 'email' => 'historic@example.invalid',
        'necesidad' => 'Solicitud histórica', 'confirmado' => true, 'consentimiento' => true,
    ]);
    $historical['creado_en'] = '2000-01-01T00:00:00+00:00';
    file_put_contents(leadDirectory() . '/' . $historical['id'] . '.json', json_encode($historical, JSON_THROW_ON_ERROR));

    putenv('BREVO_OPPORTUNITY_WHATSAPP_ENABLED=1');
    procesarOportunidadWhatsApp();
    check(str_contains($turn('Sí', 'informacion', [], $summaryId), 'solicitud está registrada'), 'Repeated confirmation failed');
    check(count(glob(leadDirectory() . '/*.json')) === 2, 'Repeated confirmation duplicated a lead');
    $second = $turn('Quiero un presupuesto para Campaña publicitaria. Soy Laura Pérez, sin nombre, vendo plantas, sin web; necesito orientación y quiero reservas. internal@example.invalid, teléfono 612 000 003', 'propuesta', [
        'nombre' => 'Laura', 'apellidos' => 'Pérez', 'telefono_contacto' => '612 000 003', 'negocio' => 'sin nombre', 'actividad' => 'vendo plantas', 'sitio_web' => 'sin web',
        'servicio' => 'necesito orientación', 'objetivo' => 'quiero reservas', 'email' => 'internal@example.invalid',
        'necesidad' => 'Campaña publicitaria',
    ]);
    check(str_contains($second, 'autorizas que los usemos'), 'Same contact could not start a second request');
    check(str_contains($turn('Sí', 'informacion', [], $replyId), 'solicitud está registrada'), 'Second distinct confirmation failed');
    $writeMock(array_replace($readMock(), ['nextStatus' => 503, 'visible' => false]));
    procesarOportunidadWhatsApp();
    $queue = new PDO('sqlite:' . leadDirectory() . '/brevo-opportunities.sqlite');
    $queue->exec("UPDATE opportunities SET attempted_at=0 WHERE state='sending'");
    procesarOportunidadWhatsApp();
    check(count($readMock()['posts']) === 3, 'Uncertain WhatsApp response duplicated the deal');
    $writeMock(array_replace($readMock(), ['visible' => true]));
    $queue->exec("UPDATE opportunities SET attempted_at=0 WHERE state='sending'");
    procesarOportunidadWhatsApp();
    $queue->exec("UPDATE opportunities SET attempted_at=0 WHERE state='rename'");
    procesarOportunidadWhatsApp();
    $mock = $readMock();
    $ids = $queue->query("SELECT request_id FROM opportunities WHERE state='complete'")->fetchAll(PDO::FETCH_COLUMN);
    check(count($ids) === 2 && count($mock['posts']) === 3 && count(glob(leadDirectory() . '/*.json')) === 3, 'Expected exactly two WhatsApp leads and cards');
    foreach (array_slice($mock['posts'], 1) as $card) {
        $id = substr($card['name'], strlen('Solicitud WhatsApp '));
        check(in_array($id, $ids, true), 'WhatsApp opportunity did not reconcile');
        $verifyCard($card, 'test-whatsapp', 'Solicitud WhatsApp ' . $id);
    }

    if (brevo_opportunity_enriched()) {
        check($mock['deals']['Solicitud Web ' . $web]['attributes']['deal_name'] === 'Test interno | Google Ads', 'Web worker did not rename the deal');
        check($mock['posts'][0]['attributes']['test_service'] === 'test_ads', 'Web worker did not map service');
        $whatsAppNames = array_map(fn($id) => $mock['deals']['Solicitud WhatsApp ' . $id]['attributes']['deal_name'], $ids);
        check(in_array('Negocio de prueba | Diseño web', $whatsAppNames, true) &&
            in_array('Laura Pérez | Consulta comercial', $whatsAppNames, true), 'WhatsApp worker did not map both requests');
    }

    $notifierConfig = [
        'brevo_api_key' => 'fixture', 'brevo_list_id' => 6,
        'brevo_sender_email' => 'sender@example.invalid', 'lead_notification_email' => 'notify@example.invalid',
        'brevo_start_at' => $settings['BREVO_OPPORTUNITY_WHATSAPP_START_UTC'], 'agent_storage_dir' => $directory,
    ];
    $contactRequests = [];
    $contactHttp = static function ($url, $headers, $payload, $timeout, $method) use (&$contactRequests): array {
        $contactRequests[] = [$method, $payload];
        if (str_ends_with($url, '/contacts/attributes')) return ['status' => 200, 'body' => ['attributes' => campaign_brevo_test_schema()]];
        if ($method === 'PUT') return ['status' => 204, 'body' => []];
        return ['status' => 200, 'body' => ['id' => 42, 'listIds' => [], 'listUnsubscribed' => [6], 'emailBlacklisted' => true]];
    };
    sotoBrevoGuardarContacto($notifierConfig, ['nombre' => 'Laura', 'email' => 'internal@example.invalid'], $contactHttp);
    $contactUpdate = $contactRequests[2][1] ?? [];
    check(($contactUpdate['attributes']['FIRSTNAME'] ?? '') === 'Laura' && !isset($contactUpdate['listIds']) &&
        !array_key_exists('emailBlacklisted', $contactUpdate), 'Contact update did not preserve the existing opt-out');

    $contacts = $notices = [];
    $sync = static function ($config, $lead) use (&$contacts): void { $contacts[] = $lead['id']; };
    $notify = static function ($config, $lead) use (&$notices): string {
        check(!empty($lead['actividad']) && !empty($lead['objetivo']), 'Business qualification was lost before notification');
        $notices[] = $lead['id'];
        return 'notice-' . count($notices);
    };
    check(sotoSincronizarUnLead($notifierConfig, $sync, $notify) === 'completado', 'Existing notification failed');
    check(sotoSincronizarUnLead($notifierConfig, $sync, $notify) === 'completado', 'Second notification failed');
    check(sotoSincronizarUnLead($notifierConfig, $sync, $notify) === 'sin_pendientes', 'Existing notification duplicated');
    check(count($notices) === 2 && $contacts === $notices && !array_diff($ids, $notices), 'Existing notifier missed a request');

    $handoffConsent = $turn('Confirmo los datos y autorizo el uso de mis datos para responder a esta consulta',
        'informacion', [], $handoffSummaryId, sender: $tractorShop);
    check(str_contains($handoffConsent, 'te escribirá para continuar la consulta'),
        'The handoff did not register after the customer authorized it');
    check(str_contains($turn('Sí', 'informacion', [], $handoffSummaryId, sender: $tractorShop), 'solicitud está registrada'),
        'The confirmed handoff could not safely be retried');
    procesarOportunidadWhatsApp();
    procesarOportunidadWhatsApp();
    check(count($readMock()['posts']) === 4 && count(glob(leadDirectory() . '/*.json')) === 4,
        'The authorized handoff did not generate exactly one lead and opportunity');
    if (brevo_opportunity_enriched()) {
        $company = $readMock()['companies']['Tractores Norte'] ?? [];
        check(($company['attributes']['domain'] ?? '') === 'tractores.example',
            'The qualified company and website did not reach Brevo');
    }
    check(sotoSincronizarUnLead($notifierConfig, $sync, $notify) === 'completado' &&
        sotoSincronizarUnLead($notifierConfig, $sync, $notify) === 'sin_pendientes' && count($notices) === 3,
        'The authorized handoff did not deliver exactly one team notification');

    $stalledAdvice = '34999995557';
    $stalledDraft = [
        'version' => 2, 'fase' => 'captando', 'contacto_equipo' => true, 'creado_en' => time(),
        'campo_preguntado' => 'servicio', 'datos' => [
            'negocio' => 'merceria aurora', 'actividad' => 'merceria', 'sitio_web' => 'Sin web',
            'necesidad' => 'no entra demasiada gente', 'objetivo' => 'Aumentar las ventas',
        ],
    ];
    pipelineEstado($stalledAdvice, static fn() => ['guardar' => true, 'estado' => $stalledDraft, 'resultado' => true]);
    guardarTurno($stalledAdvice, 'assistant', '¿Qué servicio necesitas: web, publicidad, redes, SEO u otro? Si aún no lo tienes claro, dime «necesito orientación».');
    guardarTurno($stalledAdvice, 'assistant', '¿Tienes algún servicio en mente o quieres que te orientemos sobre cuál te encaja?');
    check(str_contains($turn('no lo se necesito ayuda', 'informacion', sender: $stalledAdvice), 'nombre y un correo de contacto'),
        'A qualified conversation stalled at service selection did not advance to personal contact');
    $stalledService = pipelineEstado($stalledAdvice, static fn(array $state) => [
        'guardar' => false, 'resultado' => $state['datos']['servicio'] ?? null,
    ]);
    check($stalledService === 'Necesita orientación', 'A plain request for help was not saved as guidance');

    $haberdashery = '34999995556';
    $turn('Hola', 'informacion', topic: 'saludo', sender: $haberdashery);
    $turn('Tengo una merceria', 'informacion', ['actividad' => 'merceria'], sender: $haberdashery);
    check(str_contains($turn('quiero asesoramiento', 'informacion', sender: $haberdashery), 'Cómo se llama tu negocio'),
        'The request for advice did not start a consultation');
    check(str_contains($turn('merceria aurora', 'informacion', ['negocio' => 'merceria aurora'], sender: $haberdashery), 'Tienes página web'),
        'Starting the advice request discarded the business activity already shared');
    $turn('la tengo en cadiz', 'informacion', ['ubicacion' => 'cadiz'], sender: $haberdashery);
    $turn('junto al paseo principal', 'informacion', ['ubicacion' => 'junto al paseo principal'], sender: $haberdashery);
    $turn('y no entra demasiada gente', 'informacion', ['necesidad' => 'no entra demasiada gente'], sender: $haberdashery);
    $turn('entonces quiero saber que tengo que hacer para vender mas', 'informacion', sender: $haberdashery);
    check(str_contains($turn('no no tengo web', 'informacion', sender: $haberdashery), 'correo de contacto'),
        'An accent-free sales objective and colloquial no-website answer failed to complete the diagnosis');

    $backlog = ['flkgjler', 'ldkf', 'sjfksjdif', 'rsodidjf', 'necesito que me digas tu', 'vender mas'];
    $queuedIds = [];
    foreach ($backlog as $index => $message) {
        $id = 'wamid.pending-haberdashery-' . $index;
        $queuedIds[] = $id;
        check(sotoEncolarMensajeSeguro($haberdashery, $id, $message, (string)time()) === 'encolado',
            'Could not queue a distinct backlog message');
    }
    $backlogReplies = [];
    $backlogMeta = static function (string $phone, string $text) use (&$backlogReplies): array {
        $backlogReplies[] = $text;
        return ['http_status' => 200, 'body' => json_encode(['messages' => [['id' => 'wamid.outbound-backlog-' . count($backlogReplies)]]], JSON_THROW_ON_ERROR)];
    };
    $backlogExtract = static fn() => ['content' => [[
        'type' => 'tool_use', 'name' => 'extraer_datos_comerciales',
        'input' => ['intencion' => 'informacion', 'tema' => 'general'],
    ]]];
    foreach ($queuedIds as $id) {
        $cycle = procesarColaWhatsApp($backlogMeta, 1, null, $backlogExtract);
        check($cycle['completados'] === 1 && $cycle['revision'] === 0, 'A suppressed message blocked the queue');
    }
    check($backlogReplies === ['Empecemos por tu nombre. ¿Cómo te llamas?'],
        'Distinct pending messages sent repeated prompts with no new information');
    foreach (array_slice($queuedIds, 1) as $id) {
        check(!is_file(sotoJournalDir() . '/' . hash('sha256', $id) . '.json'),
            'A message handled without replying was recorded as an attempted delivery');
    }
    $history = cargarConversacion($haberdashery);
    check(!array_diff($backlog, array_column($history, 'content')), 'Suppressing a reply lost the incoming messages');
    check(planificarColaWhatsApp()['total_elegibles'] === 0, 'Processed backlog entries stayed in the queue');

    $keepGoing = $turn('no lo se necesito ayuda', 'informacion', sender: $haberdashery);
    check($keepGoing === '', 'The worker sent a further reminder after the appropriate next question had already been delivered');
    $turn('Soy Sara López y mi correo es merceria@example.invalid', 'informacion',
        ['nombre' => 'Sara', 'apellidos' => 'López', 'email' => 'merceria@example.invalid'], sender: $haberdashery);
    $shopSummary = $turn('611 222 333', 'informacion', sender: $haberdashery);
    $shopSummaryId = $replyId;
    foreach (['merceria aurora', 'Actividad: merceria', 'Ubicación: cadiz, junto al paseo principal', 'Web actual: Sin web',
        'Objetivo: Aumentar las ventas', 'Necesidad: no entra demasiada gente', 'Servicio solicitado: Necesita orientación'] as $knownFact) {
        check(str_contains($shopSummary, $knownFact), 'The consultation summary lost: ' . $knownFact);
    }
    procesarOportunidadWhatsApp();
    check(!isset($readMock()['contacts']['merceria@example.invalid']) && count($readMock()['posts']) === 4,
        'The business contact was created before consent');
    check(str_contains($turn('Sí', 'informacion', [], $shopSummaryId, sender: $haberdashery), 'solicitud está registrada'),
        'The advice request was not registered after authorization');
    procesarOportunidadWhatsApp();
    procesarOportunidadWhatsApp();
    $mock = $readMock();
    $shopCard = $mock['posts'][4] ?? [];
    check(($mock['contacts']['merceria@example.invalid']['id'] ?? null) === 43 && count($mock['posts']) === 5 &&
        str_starts_with($shopCard['name'] ?? '', 'Solicitud WhatsApp '),
        'The qualified shop did not create exactly one new contact and deal');
    $verifyCard($shopCard, 'test-whatsapp', $shopCard['name'], 43);
    $atributos = $mock['contacts']['merceria@example.invalid']['payload']['attributes'] ?? [];
    check(($atributos['FIRSTNAME'] ?? '') === 'Sara' && ($atributos['LASTNAME'] ?? '') === 'López' &&
        ($atributos['SMS'] ?? '') === '+34611222333' && ($atributos['WHATSAPP'] ?? '') === '+34611222333' &&
        ($atributos['PUNTUACION'] ?? null) === 3 && ($atributos['POTENCIAL'] ?? null) === 11 &&
        ($atributos['IA_NECESIDADES'] ?? '') === 'no entra demasiada gente', 'The new contact omitted its confirmed and scored attributes');
    $shopNotice = static function ($config, $lead): string {
        check(($lead['ubicacion'] ?? '') === 'cadiz, junto al paseo principal' &&
            $lead['necesidad'] === 'no entra demasiada gente', 'The team notification lost the commercial context');
        return sotoBrevoEnviarCorreoLead($config, $lead, 'admin_sent');
    };
    $previousMail = count($mock['sent_mail']);
    check(sotoSincronizarUnLead($notifierConfig, null, $shopNotice) === 'completado' &&
        sotoSincronizarUnLead($notifierConfig, null, $shopNotice) === 'sin_pendientes',
        'The shop consultation did not produce exactly one team notification');
    $messages = array_slice($readMock()['sent_mail'], $previousMail);
    check(count($messages) === 2 && $messages[0]['to'] === [['email' => 'notify@example.invalid']] &&
        str_contains($messages[0]['htmlContent'], 'Abrir contacto en Brevo') &&
        str_contains($messages[0]['htmlContent'], 'contact/index/43') &&
        $messages[1]['to'] === [['email' => 'merceria@example.invalid']] &&
        str_contains($messages[1]['htmlContent'], 'a la mayor brevedad') &&
        $messages[0]['headers']['idempotencyKey'] !== $messages[1]['headers']['idempotencyKey'],
        'The internal notice and customer acknowledgment were not independent and complete');

    $petShop = '34999995558';
    $firstAdvice = 'Antes de orientarte, ¿tu tienda de mascotas tiene presencia online, por ejemplo web o redes sociales?';
    check($turn('Tengo una tienda de mascotas y quiero asesoramiento', 'informacion', [
        'respuesta_conversacional' => $firstAdvice,
    ], sender: $petShop) === $firstAdvice, 'WhatsApp did not use the contextual question from the conversational model');
    $townQuestion = 'Entendido. ¿En qué ciudad o zona tienes la tienda?';
    check($turn('no no tiene', 'informacion', ['actividad' => 'tienda de mascotas', 'respuesta_conversacional' => $townQuestion],
        sender: $petShop) === $townQuestion, 'The continuing dialogue did not recover the customer’s earlier context');
    $goalQuestion = '¿Quieres atraer gente a la tienda física, vender por internet o las dos cosas?';
    check($turn('si en santander', 'informacion', ['ubicacion' => 'santander', 'respuesta_conversacional' => $goalQuestion],
        sender: $petShop) === $goalQuestion, 'The business location did not advance to its goal');
    $socialQuestion = 'Entendido, las dos cosas. ¿Tienes alguna red social activa o partes de cero?';
    check($turn('ambos', 'informacion', ['objetivo' => 'ambos', 'respuesta_conversacional' => $socialQuestion],
        sender: $petShop) === $socialQuestion, 'A short answer did not preserve both sales goals');
    $recommendation = 'Empezaría por una web para tus productos y redes para que los dueños de mascotas de Santander te conozcan.';
    $offer = $turn('no', 'informacion', ['respuesta_conversacional' => $recommendation, 'ofrece_valoracion' => true], sender: $petShop);
    check(str_starts_with($offer, $recommendation) && str_contains($offer, 'valoración personalizada y gratuita'),
        'A complete diagnosis did not offer the personalized assessment after its recommendations');
    $countBeforeAssessment = count(glob(leadDirectory() . '/*.json'));
    $contactPrompt = $turn('si', 'informacion', sender: $petShop);
    check(str_contains($contactPrompt, 'tu nombre y el de tu negocio') && count(glob(leadDirectory() . '/*.json')) === $countBeforeAssessment,
        'Accepting the offer did not enter the contact flow or registered a lead too early');
    $emailPrompt = $turn('Soy Paula Ruiz de Mascotas Norte', 'datos',
        ['nombre' => 'Paula', 'apellidos' => 'Ruiz', 'negocio' => 'Mascotas Norte'], sender: $petShop);
    check(str_contains($emailPrompt, 'correo') && !str_contains($emailPrompt, 'Tienes página web'),
        'Starting the assessment discarded facts gathered in the conversation');
    $turn('mascotas@example.invalid', 'informacion', sender: $petShop);
    $assessment = $turn('612 000 004', 'informacion', sender: $petShop);
    $assessmentId = $replyId;
    check(str_contains($assessment, 'Empresa: Mascotas Norte'), 'Assessment summary lost the business name');
    check(str_contains($assessment, 'Ubicación: santander') && str_contains($assessment, 'Web actual: Sin web') &&
        str_contains($assessment, 'Objetivo: Atraer clientes a la tienda y vender por internet') &&
        str_contains($assessment, 'autorizas que los usemos'), 'Assessment summary lost the context or the consent request');
    check(count(glob(leadDirectory() . '/*.json')) === $countBeforeAssessment, 'Providing contact data alone registered the assessment');
    check(str_contains($turn('si', 'informacion', [], $assessmentId, sender: $petShop), 'solicitud está registrada') &&
        count(glob(leadDirectory() . '/*.json')) === $countBeforeAssessment + 1, 'Assessment did not use the existing final authorization');

    $mailBeforeFailure = count($readMock()['sent_mail']);
    $falloAviso = static fn() => throw new RuntimeException('Simulated uncertain delivery');
    check(sotoSincronizarUnLead($notifierConfig, $sync, $falloAviso) === 'email_revision' &&
        sotoSincronizarUnLead($notifierConfig, $sync, $falloAviso) === 'sin_pendientes',
        'An uncertain team notice did not remain independently in review');
    $mailAfterFailure = array_slice($readMock()['sent_mail'], $mailBeforeFailure);
    check(count($mailAfterFailure) === 1 && $mailAfterFailure[0]['to'] === [['email' => 'mascotas@example.invalid']],
        'An uncertain team notice blocked or duplicated the customer acknowledgment');
    $diagnosticoBrevo = sotoBrevoDiagnosticar('fixture', 'deal-5');
    check(($diagnosticoBrevo['sd_01'][0]['disparadores'][0]['reentry']['allowed'] ?? null) === false &&
        $diagnosticoBrevo['sd_01'][0]['acciones'] === ['create_task'] && $diagnosticoBrevo['tareas_ultima_oportunidad'] === 0,
        'The read-only diagnostic did not distinguish an active workflow from the deal’s task count');

    echo "PASS: real web form and worker, WhatsApp agent confirmation and worker, exact deal mappings, cold lead, cutoff, disabled channels, antispam, existing alerts and ambiguous retries. All providers simulated.\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($directory);
}

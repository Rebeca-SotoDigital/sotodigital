<?php
declare(strict_types=1);

define('CAMPAIGN_TEST_HARNESS', true);
require_once __DIR__ . '/../../includes/campaign-worker.php';
require_once __DIR__ . '/../../whatsapp/queue-worker.php';
require_once __DIR__ . '/../../whatsapp/brevo-opportunities.php';
require_once __DIR__ . '/../../whatsapp/lead-notifier.php';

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
        file_put_contents($file, json_encode($mock, JSON_THROW_ON_ERROR));
        return $response(201);
    }
    if ($method === 'GET' && str_contains($url, '/contacts/')) {
        return $response(200, ['id' => 42]);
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
    if ($method === 'GET' && str_contains($url, '/v3/companies?')) return $response(200, ['items' => []]);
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
$verifyCard = static function (array $card, string $origin, string $name): void {
    check($card['name'] === $name && $card['linkedContactsIds'] === [42], 'Wrong request or contact');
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
    $turn = static function (string $text, string $intent, array $fields = [], ?string $context = null) use ($phone, $meta, &$reply, &$sequence): string {
        $id = 'wamid.inbound-fixture-' . ++$sequence;
        $message = ['from' => $phone, 'id' => $id, 'text' => ['body' => $text], 'type' => 'text', 'timestamp' => (string)time()];
        if ($context !== null) $message['context'] = ['id' => $context];
        $event = ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [[
            'field' => 'messages', 'value' => ['messages' => [$message]],
        ]]]]];
        check(procesarEventoWebhook($event)['encolados'] === 1, 'Webhook did not queue the message');
        check(procesarEventoWebhook($event)['duplicados'] === 1, 'Webhook accepted the same message twice');
        $extract = static fn(array $payload) => ['content' => [[
            'type' => 'tool_use', 'name' => 'extraer_datos_comerciales',
            'input' => ['intencion' => $intent, 'tema' => 'general'] + $fields,
        ]]];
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
    $salesQuestion = $turn('Aumentar mis ventas', 'informacion');
    check(str_contains($salesQuestion, 'Qué vendes') && file_get_contents($corruptPath) === '{"estado":',
        'Corrupt queue record interrupted healthy conversations or was modified');
    check(str_contains($turn('Ya te lo he dicho', 'informacion'), 'ya me dijiste que quieres aumentar las ventas'),
        'The reminder did not use the already stated goal');
    check(str_contains($turn('Quiero aparecer en Google para que me llamen para pedir cita', 'informacion'), 'enlace a tu ficha'),
        'A search question repeated a web design question');

    // Keep the remaining lead test isolated from the deliberate bad queue fixtures.
    unlink($corruptPath);
    unlink($inconsistentPath);
    unlink(sotoQueueDirectory() . '/' . hash('sha256', 'wamid.blocked-fixture') . '.json');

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
    check(str_contains($turn('Más visibilidad', 'datos', ['objetivo' => 'Más visibilidad']), 'A qué correo'), 'The qualification repeated the name');
    $first = $turn('internal@example.invalid', 'informacion');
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
    $second = $turn('Quiero un presupuesto para Campaña publicitaria. Soy Laura, sin nombre, vendo plantas, sin web; necesito orientación y quiero reservas. internal@example.invalid', 'propuesta', [
        'nombre' => 'Laura', 'negocio' => 'sin nombre', 'actividad' => 'vendo plantas', 'sitio_web' => 'sin web',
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
            in_array('Laura | Consulta comercial', $whatsAppNames, true), 'WhatsApp worker did not map both requests');
    }

    $notifierConfig = [
        'brevo_api_key' => 'fixture', 'brevo_list_id' => 6,
        'brevo_sender_email' => 'sender@example.invalid', 'lead_notification_email' => 'notify@example.invalid',
        'brevo_start_at' => $settings['BREVO_OPPORTUNITY_WHATSAPP_START_UTC'], 'agent_storage_dir' => $directory,
    ];
    $contactRequests = [];
    $contactHttp = static function ($url, $headers, $payload, $timeout, $method) use (&$contactRequests): array {
        $contactRequests[] = $method;
        return ['status' => 200, 'body' => ['id' => 42, 'listIds' => [], 'listUnsubscribed' => [6]]];
    };
    sotoBrevoGuardarContacto($notifierConfig, ['nombre' => 'Laura', 'email' => 'internal@example.invalid'], $contactHttp);
    check($contactRequests === ['GET'], 'WhatsApp notifier re-added an unsubscribed contact');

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

    echo "PASS: real web form and worker, WhatsApp agent confirmation and worker, exact deal mappings, cold lead, cutoff, disabled channels, antispam, existing alerts and ambiguous retries. All providers simulated.\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($directory);
}

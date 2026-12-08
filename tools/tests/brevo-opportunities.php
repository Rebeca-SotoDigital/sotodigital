<?php
declare(strict_types=1);

define('CAMPAIGN_TEST_HARNESS', true);
require_once __DIR__ . '/../../includes/campaign-worker.php';
require_once __DIR__ . '/../../whatsapp/conversation-controller.php';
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
    $extract = static fn(string $need) => static fn() => [
        'nombre' => 'Laura', 'negocio' => $need === 'Campaña publicitaria' && brevo_opportunity_enriched() ? '' : 'Negocio de prueba',
        'email' => 'internal@example.invalid',
        'necesidad' => $need, 'solicita_propuesta' => true
    ];
    $propose = static fn(string $need) => responderAlCliente($phone, 'SOLICITAR PROPUESTA', true, $extract($need));
    $confirm = static fn() => responderAlCliente($phone, 'CONFIRMAR PROPUESTA');
    $first = $propose('Página web');
    check($first['estado'] === 'pendiente_confirmacion' && $confirm()['estado'] === 'envio_no_confirmado', 'Agent confirmed without accepted summary');
    check(marcarResumenAceptado($phone, $first['respuesta'], true), 'Meta simulated acceptance failed');
    check($confirm()['estado'] === 'registrado', 'Agent did not save authorized request');
    procesarOportunidadWhatsApp();
    check(count($readMock()['posts']) === 1, 'Disabled WhatsApp channel created a deal');

    $historical = guardarLead('34999997777', $extract('Histórica')() + [
        'confirmado' => true, 'consentimiento' => true
    ], str_repeat('d', 32));
    $historical['creado_en'] = '2000-01-01T00:00:00+00:00';
    file_put_contents(leadDirectory() . '/' . $historical['id'] . '.json', json_encode($historical, JSON_THROW_ON_ERROR));

    // Confirmed leads are the queue, including after a worker restart.
    putenv('BREVO_OPPORTUNITY_WHATSAPP_ENABLED=1');
    procesarOportunidadWhatsApp();
    check($confirm()['estado'] === 'registrado', 'Repeated confirmation failed');
    $second = $propose('Campaña publicitaria');
    check($second['estado'] === 'pendiente_confirmacion', 'Same contact could not start a second request');
    check(marcarResumenAceptado($phone, $second['respuesta'], true), 'Second summary acceptance failed');
    check($confirm()['estado'] === 'registrado', 'Second distinct confirmation failed');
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
    $contacts = $notices = [];
    $sync = static function ($config, $lead) use (&$contacts): void { $contacts[] = $lead['id']; };
    $notify = static function ($config, $lead) use (&$notices): string {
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

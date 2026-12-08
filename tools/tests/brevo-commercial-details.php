<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/brevo-deal-repair.php';

function commercial_check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . '/soto-commercial-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
file_put_contents($directory . '/config.php', '<?php return [];');
putenv('SOTO_CONFIG_FILE=' . $directory . '/config.php');
putenv('CAMPAIGN_DATA_DIR=' . $directory);
putenv('BREVO_OPPORTUNITY_COMMERCIAL_DETAILS=1');
putenv('BREVO_OPPORTUNITY_FOLLOW_UP_DAYS=1');
putenv('BREVO_API_KEY=xkeysib-commercial-fixture');
putenv('BREVO_PIPELINE_ID=fixture-pipeline');
putenv('BREVO_OPPORTUNITY_SERVICE_LABELS={"diseno-web":["Diseño y desarrollo web"]}');

$options = static fn(array $pairs) => array_map(
    static fn(string $label, string $key) => ['value' => $label, 'key' => $key],
    array_keys($pairs), array_values($pairs)
);
$fields = [
    ['label' => 'Servicio solicitado', 'internalName' => 'fixture_service', 'attributeTypeName' => 'multipleChoice',
        'attributeOptions' => $options(['Diseño y desarrollo web' => 'site-7', 'Google Ads' => 'ads-9'])],
    ['label' => 'Prioridad comercial', 'internalName' => 'fixture_priority', 'attributeTypeName' => 'category',
        'attributeOptions' => $options(['Alta' => 'p1', 'Media' => 'p2', 'Baja' => 'p3'])],
    ['label' => 'Próximo seguimiento', 'internalName' => 'fixture_followup', 'attributeTypeName' => 'date'],
];
$config = ['headers' => [], 'attributes' => [
    'pipeline' => 'fixture-pipeline', 'deal_stage' => 'fixture-stage', 'deal_owner' => 'fixture-owner',
    'fixture_origin' => 'fixture-web'
]];
$companyCalls = $dealPosts = $renameCalls = $linkCalls = 0;
$cards = [];
$companies = [['id' => 'existing-company', 'attributes' => ['name' => 'Estudio Ficticio', 'domain' => 'example.invalid'], 'linkedContactsIds' => []]];
$ambiguous = false;
$companyResponseLost = $hideNewCompany = $failRename = false;
$http = static function ($url, $headers, $payload, $timeout = 5, $method = 'POST') use (
    $fields, &$cards, &$companies, &$companyCalls, &$dealPosts, &$renameCalls, &$linkCalls, &$ambiguous, &$companyResponseLost, &$hideNewCompany, &$failRename
) {
    $response = static fn($status, $body = []) => ['status' => $status, 'body' => $body];
    $path = parse_url($url, PHP_URL_PATH);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
    if ($path === '/v3/crm/attributes/deals') return $response(200, $fields);
    if (str_starts_with($path, '/v3/contacts/')) {
        return ($query['identifierType'] ?? '') === 'whatsapp_id' ? $response(200, ['id' => 42]) : $response(404);
    }
    if ($path === '/v3/companies' && $method === 'GET') {
        return $response(200, ['items' => array_values(array_filter($companies, fn($item) =>
            $item['attributes']['name'] === $query['filters']['attributes.name'] &&
            (!$hideNewCompany || $item['id'] !== 'recovered-company')))]);
    }
    if ($path === '/v3/companies' && $method === 'POST') {
        ++$companyCalls;
        $companyId = $companyResponseLost ? 'recovered-company' : 'new-company';
        $companies[] = ['id' => $companyId, 'attributes' => $payload['attributes'] + ['name' => $payload['name']],
            'linkedContactsIds' => $payload['linkedContactsIds']];
        return $companyResponseLost ? $response(0) : $response(201, ['id' => $companyId]);
    }
    if (str_contains($path, '/companies/link-unlink/') && $method === 'PATCH') {
        ++$linkCalls;
        $companies[0]['linkedContactsIds'] = $payload['linkContactIds'];
        return $response(204);
    }
    if ($path === '/v3/crm/deals' && $method === 'GET') {
        return $response(200, ['items' => array_values(array_filter($cards, fn($card) =>
            $card['attributes']['deal_name'] === $query['filters']['attributes.deal_name']))]);
    }
    if ($path === '/v3/crm/deals' && $method === 'POST') {
        $id = 'deal-' . ++$dealPosts;
        $cards[$id] = ['id' => $id, 'attributes' => $payload['attributes'] + ['deal_name' => $payload['name']],
            'linkedContactsIds' => $payload['linkedContactsIds'], 'linkedCompaniesIds' => $payload['linkedCompaniesIds'] ?? []];
        return $ambiguous ? $response(503) : $response(201, ['id' => $id]);
    }
    if ($path === '/v3/crm/tasks' && $method === 'GET') return $response(200, ['items' => []]);
    if (str_starts_with($path, '/v3/crm/deals/')) {
        $id = basename($path);
        if ($method === 'GET') return $response(200, $cards[$id]);
        if ($method === 'PATCH') {
            ++$renameCalls;
            if ($failRename) return $response(503);
            $cards[$id]['attributes']['deal_name'] = $payload['name'];
            return $response(204);
        }
    }
    throw new RuntimeException('Unexpected CRM test action: ' . $path);
};

try {
    $lead = [
        'name' => 'Contacto Ficticio', 'company' => 'Estudio Ficticio', 'website' => 'https://example.invalid',
        'phone' => '+34999000111', 'whatsapp' => true, 'service' => 'diseno-web',
        'request' => 'También nos interesa Google Ads', 'urgency' => 'este-mes', 'objective' => 'consultas',
    ];
    $metadata = brevo_deal_metadata([], $http);
    $details = brevo_opportunity_details($lead, $metadata, new DateTimeImmutable('2026-03-28T23:10:00Z'));
    commercial_check($details['attributes'] === [
        'fixture_service' => ['site-7', 'ads-9'], 'fixture_priority' => 'p2', 'fixture_followup' => '2026-03-30'
    ], 'Wrong services, priority or DST date');
    $single = $metadata;
    $single['servicio solicitado']['attributeTypeName'] = 'category';
    commercial_check(!isset(brevo_opportunity_details($lead, $single, new DateTimeImmutable())['attributes']['fixture_service']),
        'Ambiguous single-choice service must stay empty');
    commercial_check(brevo_opportunity_details(array_replace($lead, ['urgency' => 'ahora']), $metadata, new DateTimeImmutable())['attributes']['fixture_priority'] === 'p1',
        'Clear urgent request must be high');
    commercial_check(brevo_opportunity_details(array_replace($lead, ['urgency' => 'explorando']), $metadata, new DateTimeImmutable())['attributes']['fixture_priority'] === 'p3',
        'Exploratory request must be low');

    commercial_check(brevo_opportunity_details(
        array_replace($lead, ['request' => 'No quiero contratar todavía.']), $metadata, new DateTimeImmutable()
    )['attributes']['fixture_priority'] === 'p2', 'Negated buying intent became high priority');

    $realMetadata = [
        'servicio solicitado' => ['internalName' => 'servicio_solicitado', 'attributeTypeName' => 'single-select',
            'attributeOptions' => $options([
                'Diseño y desarrollo web' => 'diseno_y_desarrollo_web',
                'SEO y posicionamiento web' => 'seo_y_posicionamiento_web',
                'Tienda online' => 'tienda_online',
                'Instagram y Facebook Ads' => 'instagram_y_facebook_ads',
                'Varios servicios' => 'varios_servicios',
            ])],
        'prioridad comercial' => ['internalName' => 'prioridad_comercial', 'attributeTypeName' => 'single-select',
            'attributeOptions' => $options(['Urgente' => 'urgente', 'Alta' => 'alta', 'Media' => 'media', 'Baja' => 'baja'])],
        'próximo seguimiento' => ['internalName' => 'proximo_seguimiento', 'attributeTypeName' => 'date'],
    ];
    $now = new DateTimeImmutable('2026-12-08T12:00:00Z');
    putenv('BREVO_OPPORTUNITY_SERVICE_LABELS');
    $result = static fn(array $request) => brevo_opportunity_details(
        array_replace($lead, $request), $realMetadata, $now
    )['attributes'];
    commercial_check($result(['request' => '']) === [
        'servicio_solicitado' => 'diseno_y_desarrollo_web', 'prioridad_comercial' => 'media',
        'proximo_seguimiento' => '2026-12-09',
    ], 'Real web catalog mapping');
    commercial_check($result(['service' => 'seo', 'request' => ''])['servicio_solicitado'] === 'seo_y_posicionamiento_web',
        'Real SEO catalog mapping');
    commercial_check($result(['service' => '', 'request' => 'Necesito una tienda online y Meta Ads'])['servicio_solicitado'] === 'varios_servicios',
        'Real single-select catalog must use Varios servicios');
    commercial_check(!isset($result(['service' => 'google-ads', 'request' => 'Google Ads'])['servicio_solicitado']),
        'Google Ads must stay unqualified when there is no corresponding Brevo option');
    putenv('BREVO_OPPORTUNITY_SERVICE_LABELS={"diseno-web":["Diseño y desarrollo web"]}');

    $state = 'pending';
    $storedId = null;
    $save = static function (string $newState, ?string $id) use (&$state, &$storedId): void {
        $state = $newState;
        $storedId = $id;
    };
    $contact = static fn() => brevo_opportunity_contact('test@example.invalid', [], $http, true, $lead);
    $ambiguous = true;
    brevo_process_opportunity('Solicitud Web fixture-1', $state, $config, $contact, $save, $http, $lead, $storedId);
    commercial_check($state === 'rename' && $storedId === 'deal-1', 'Ambiguous creation did not recover deal ID');
    brevo_process_opportunity('Solicitud Web fixture-1', $state, $config, $contact, $save, $http, $lead, $storedId);
    brevo_process_opportunity('Solicitud Web fixture-1', $state, $config, $contact, $save, $http, $lead, $storedId);
    commercial_check($dealPosts === 1 && $renameCalls === 1 && $linkCalls === 1 && $companyCalls === 0, 'Duplicate deal, company or link');
    commercial_check($state === 'complete' && $cards[$storedId]['linkedContactsIds'] === [42] &&
        $cards[$storedId]['linkedCompaniesIds'] === ['existing-company'] &&
        $cards[$storedId]['attributes']['deal_name'] === 'Estudio Ficticio | Diseño y desarrollo web + Google Ads', 'Wrong card associations or title');
    commercial_check(!isset($cards[$storedId]['attributes']['amount']), 'Unprovided amount sent to Brevo');

    $unqualified = ['name' => 'Persona Ficticia', 'request' => 'Necesito ayuda', 'whatsapp' => true];
    $state = 'pending';
    $storedId = null;
    $ambiguous = false;
    brevo_process_opportunity('Solicitud WhatsApp fixture-2', $state, $config, $contact, $save, $http, $unqualified, $storedId);
    commercial_check($dealPosts === 2 && $cards[$storedId]['linkedCompaniesIds'] === [] &&
        $cards[$storedId]['attributes']['deal_name'] === 'Persona Ficticia | Consulta comercial' &&
        !isset($cards[$storedId]['attributes']['fixture_service']), 'Unknown service or company should stay unqualified');

    $state = 'pending';
    $storedId = null;
    $other = array_replace($lead, ['company' => 'Otra Empresa Ficticia']);
    brevo_process_opportunity('Solicitud Web fixture-3', $state, $config, $contact, $save, $http, $other, $storedId);
    commercial_check($companyCalls === 1 && $cards[$storedId]['linkedCompaniesIds'] === ['new-company'], 'Company not created or linked');

    $state = 'pending';
    $storedId = null;
    $recoverable = array_replace($lead, ['company' => 'Empresa con respuesta perdida']);
    $companyResponseLost = $hideNewCompany = true;
    $expectedErrors = ['Company creation pending', 'Company creation awaiting reconciliation'];
    foreach ($expectedErrors as $expectedError) {
        try {
            brevo_process_opportunity('Solicitud Web fixture-recovery', $state, $config, $contact, $save, $http, $recoverable, $storedId);
            throw new LogicException('Expected company creation to remain pending');
        } catch (RuntimeException $error) {
            commercial_check($error->getMessage() === $expectedError, 'Unexpected company recovery error');
        }
        commercial_check($state === 'pending' && $storedId === null && $companyCalls === 2 && $dealPosts === 3,
            'Lost company response caused a duplicate company or premature deal');
    }

    $hideNewCompany = $companyResponseLost = false;
    $failRename = true;
    brevo_process_opportunity('Solicitud Web fixture-recovery', $state, $config, $contact, $save, $http, $recoverable, $storedId);
    commercial_check($companyCalls === 2 && $dealPosts === 4 && $state === 'rename' && $storedId === 'deal-4' &&
        $cards[$storedId]['linkedCompaniesIds'] === ['recovered-company'] &&
        $cards[$storedId]['attributes']['deal_name'] === 'Solicitud Web fixture-recovery',
        'Company was not reconciled or deal ID was lost after failed rename');
    $failRename = false;
    brevo_process_opportunity('Solicitud Web fixture-recovery', $state, $config, $contact, $save, $http, $recoverable, $storedId);
    commercial_check($state === 'complete' && $storedId === 'deal-4' && $companyCalls === 2 && $dealPosts === 4 &&
        str_starts_with($cards[$storedId]['attributes']['deal_name'], 'Empresa con respuesta perdida | '),
        'Rename retry must finish the same deal without issuing a new POST');

    $patch = brevo_existing_deal_changes([
        'attributes' => ['deal_name' => 'Nombre validado por ventas', 'fixture_priority' => 'p1', 'amount' => 1000]
    ], $details, 'Solicitud Web fixture-1');
    commercial_check(!isset($patch['name'], $patch['attributes']['fixture_priority'], $patch['attributes']['amount']) &&
        isset($patch['attributes']['fixture_service']), 'Existing sales information should be preserved');
    $requestId = str_repeat('a', 32);
    $db = new PDO('sqlite::memory:');
    campaign_migrate($db);
    campaign_store($db, $requestId, 'diseno-web', [
        'name' => 'Persona Ficticia', 'email' => 'test@example.invalid',
        'phone' => '+34999000111', 'message' => 'Necesito una web', 'urgency' => 'este-mes',
    ], []);
    $db->exec("UPDATE leads SET brevo_deal_id='deal-historical',deal_state='complete'");
    $cards['deal-historical'] = ['id' => 'deal-historical', 'linkedContactsIds' => [42], 'linkedCompaniesIds' => [],
        'attributes' => [
            'deal_name' => 'Solicitud Web ' . $requestId, 'fixture_priority' => 'p1', 'amount' => 1000,
            'pipeline' => 'fixture-pipeline', 'deal_stage' => 'already-advanced', 'created_at' => '2025-03-28T11:00:00Z',
        ]];
    $preview = brevo_web_deal_repair_summary(brevo_web_deal_repair($db, $requestId, $http));
    commercial_check($preview['status'] === 'preview_ready' && $preview['would_update_name'] &&
        $preview['would_fill_attributes'] === ['fixture_service'] && $preview['summary']['contact_matches_original_request'] &&
        $preview['summary']['linked_tasks_in_response'] === 0, 'Existing deal preview must preserve commercial edits and report association and tasks');

    echo "PASS: metadata-driven mapping, multiple services, Madrid follow-up, phone reuse, company links and creation, uncertain POST, safe renaming and repair preview.\n";
} finally {
    foreach (glob($directory . '/*') as $file) unlink($file);
    rmdir($directory);
}

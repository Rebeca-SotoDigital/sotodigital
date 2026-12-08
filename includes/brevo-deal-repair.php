<?php
require_once __DIR__ . '/campaign-leads.php';

/** Read the original lead and the exact existing card. Returned patch stays local. */
function brevo_web_deal_repair(PDO $db, string $requestId, callable $http): array {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $requestId)) throw new InvalidArgumentException('Invalid web request ID');
    $query = $db->prepare('SELECT * FROM leads WHERE id=?');
    $query->execute([$requestId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['status' => 'lead_not_found'];
    if (empty($row['brevo_deal_id'])) return ['status' => 'local_deal_id_missing'];

    $key = campaign_config('BREVO_API_KEY');
    if (!$key) throw new RuntimeException('Brevo configuration unavailable');
    $headers = ['api-key: ' . $key];
    $dealId = (string)$row['brevo_deal_id'];
    $url = 'https://api.brevo.com/v3/crm/deals/' . rawurlencode($dealId);
    $response = $http($url, $headers, [], 10, 'GET');
    if ($response['status'] !== 200 || ($response['body']['id'] ?? null) !== $dealId) {
        return ['status' => 'deal_unavailable', 'http_status' => $response['status']];
    }
    $remote = $response['body'];
    $data = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
    $contact = brevo_contact_lookup($data['email'], campaign_brevo_phone((string)($data['phone'] ?? '')), $headers, $http);
    $contactId = (int)($contact['body']['id'] ?? 0);
    $contactIds = array_map('intval', $remote['linkedContactsIds'] ?? []);
    $companyIds = $remote['linkedCompaniesIds'] ?? [];
    $summary = [
        'contact_links' => count($contactIds), 'company_links' => count($companyIds),
        'contact_matches_original_request' => $contact['status'] === 200 && $contactId > 0 && in_array($contactId, $contactIds, true),
        'pipeline_matches' => ($remote['attributes']['pipeline'] ?? null) === campaign_config('BREVO_PIPELINE_ID'),
        'initial_stage' => ($remote['attributes']['deal_stage'] ?? null) === campaign_config('BREVO_NEW_STAGE_ID'),
    ];
    $tasks = $http('https://api.brevo.com/v3/crm/tasks?' . http_build_query(['filter' => ['deals' => $dealId]]), $headers, [], 10, 'GET');
    $items = $tasks['body']['items'] ?? $tasks['body']['tasks'] ?? null;
    $summary['task_http_status'] = $tasks['status'];
    $summary['linked_tasks_in_response'] = $tasks['status'] === 200 && is_array($items) ? count($items) : null;
    if (!$summary['contact_matches_original_request'] || !$summary['pipeline_matches']) {
        return ['status' => 'association_requires_review', 'summary' => $summary];
    }
    $metadata = brevo_deal_metadata($headers, $http);
    $created = new DateTimeImmutable($remote['attributes']['created_at'] ?? $row['created_at']);
    $details = brevo_opportunity_details(campaign_opportunity_lead($row, $data), $metadata, $created);
    if (!$summary['initial_stage'] || $created->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d') !==
        (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format('Y-m-d')) {
        // Historical or already advanced opportunities deserve a date set by sales.
        unset($details['attributes'][$metadata['próximo seguimiento']['internalName']]);
    }
    $patch = brevo_existing_deal_changes($remote, $details, 'Solicitud Web ' . $requestId);
    return ['status' => $patch ? 'preview_ready' : 'nothing_to_complete', 'summary' => $summary, 'url' => $url, 'headers' => $headers, 'patch' => $patch];
}

/** No names, contact data, task bodies or authorization headers in diagnostics. */
function brevo_web_deal_repair_summary(array $repair): array {
    return array_intersect_key($repair, array_flip(['status', 'summary', 'http_status'])) + [
        'would_update_name' => isset($repair['patch']['name']),
        'would_fill_attributes' => array_keys($repair['patch']['attributes'] ?? []),
    ];
}

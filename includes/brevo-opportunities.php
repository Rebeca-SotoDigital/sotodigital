<?php
require_once __DIR__ . '/campaign-config.php';
require_once __DIR__ . '/brevo-opportunity-details.php';
require_once __DIR__ . '/brevo-opportunity-company.php';

function brevo_opportunity_config(string $channel): ?array {
    $prefix = 'BREVO_OPPORTUNITY_' . strtoupper($channel);
    if (!filter_var(campaign_config($prefix . '_ENABLED', false), FILTER_VALIDATE_BOOLEAN)) return null;

    $cutoff = (string)campaign_config($prefix . '_START_UTC');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $cutoff, new DateTimeZone('UTC'));
    $origin = trim((string)campaign_config('BREVO_OPPORTUNITY_ORIGIN_ATTRIBUTE'));
    $attributes = [
        'pipeline' => trim((string)campaign_config('BREVO_PIPELINE_ID')),
        'deal_stage' => trim((string)campaign_config('BREVO_NEW_STAGE_ID')),
        'deal_owner' => trim((string)campaign_config('BREVO_OPPORTUNITY_OWNER')),
    ];
    $option = trim((string)campaign_config($prefix . '_ORIGIN_OPTION'));
    $key = campaign_config('BREVO_API_KEY');
    if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $cutoff || !$key ||
        $origin === '' || in_array(strtolower($origin), ['deal_name', 'pipeline', 'deal_stage', 'deal_owner'], true) ||
        $option === '' || in_array('', $attributes, true)) {
        throw new RuntimeException('Invalid Brevo opportunity configuration');
    }
    $attributes[$origin] = $option;
    return ['cutoff' => $date, 'attributes' => $attributes, 'headers' => ['api-key: ' . $key]];
}

function brevo_opportunity_enriched(): bool {
    return filter_var(campaign_config('BREVO_OPPORTUNITY_COMMERCIAL_DETAILS', false), FILTER_VALIDATE_BOOLEAN);
}

function brevo_opportunity_log(string $operation, int $status): void {
    error_log(json_encode(['integration' => 'brevo_opportunities', 'operation' => $operation, 'http_status' => $status]));
}

function brevo_opportunity_rejected(int $status): bool {
    return in_array($status, [400, 401, 403, 404, 422, 429], true);
}

function brevo_contact_lookup(string $email, string $phone, array $headers, callable $http, bool $whatsapp = false): array {
    $url = 'https://api.brevo.com/v3/contacts/';
    $lookup = $http($url . rawurlencode($email), $headers, [], 5, 'GET');
    if ($lookup['status'] !== 404 || $phone === '') return $lookup;
    foreach ($whatsapp ? ['whatsapp_id', 'phone_id'] : ['phone_id', 'whatsapp_id'] as $type) {
        $lookup = $http($url . rawurlencode($phone) . '?identifierType=' . $type, $headers, [], 5, 'GET');
        if ($lookup['status'] !== 404) return $lookup;
    }
    return $lookup;
}

function brevo_opportunity_contact(string $email, array $headers, callable $http, bool $create = false, array $lead = []): int {
    $url = 'https://api.brevo.com/v3/contacts';
    $lookup = brevo_contact_lookup($email, $lead['phone'] ?? '', $headers, $http, $lead['whatsapp'] ?? false);
    if ($lookup['status'] === 200) return (int)($lookup['body']['id'] ?? 0);
    if ($lookup['status'] !== 404 || !$create) {
        brevo_opportunity_log('contact_lookup', $lookup['status']);
        return 0;
    }

    $payload = ['email' => $email];
    if (!empty($lead['whatsapp'])) $payload['emailBlacklisted'] = true;
    if (!empty($lead['name'])) $payload['attributes']['FNAME'] = $lead['name'];
    if (!empty($lead['phone'])) {
        $phoneAttribute = !empty($lead['whatsapp']) ? 'WHATSAPP' : 'SMS';
        $payload['attributes'][$phoneAttribute] = $lead['phone'];
    }
    $result = $http($url, $headers, $payload, 5);
    if ($result['status'] === 201) return (int)($result['body']['id'] ?? 0);
    brevo_opportunity_log('contact_create', $result['status']);
    return 0;
}

/** Caller holds its worker lock and persists state before any deal POST. */
function brevo_process_opportunity(string $name, string $state, array $config, callable $contact, callable $save, callable $http, ?array $lead = null, ?string $dealId = null): void {
    $url = 'https://api.brevo.com/v3/crm/deals';
    $headers = $config['headers'];
    $detailsEnabled = $lead !== null && brevo_opportunity_enriched();

    if ($state === 'rename' && $dealId) {
        $dealUrl = $url . '/' . rawurlencode($dealId);
        $remote = $http($dealUrl, $headers, [], 5, 'GET');
        if ($remote['status'] !== 200 || !isset($remote['body']['attributes']['deal_name'])) {
            brevo_opportunity_log('deal_rename_lookup', $remote['status']);
            return;
        }
        if (!$detailsEnabled) return;
        $created = new DateTimeImmutable($remote['body']['attributes']['created_at'] ?? 'now');
        $details = brevo_opportunity_details($lead, brevo_deal_metadata($headers, $http), $created);
        // Keep every populated field, including a commercial name set by a user.
        $patch = brevo_existing_deal_changes($remote['body'], $details, $name);
        if ($patch) {
            $result = $http($dealUrl, $headers, $patch, 5, 'PATCH');
            if ($result['status'] < 200 || $result['status'] >= 300) {
                brevo_opportunity_log('deal_rename', $result['status']);
                return;
            }
        }
        $save('complete', $dealId);
        return;
    }
    if ($state === 'sending') {
        $query = http_build_query(['filters' => ['attributes.deal_name' => $name], 'limit' => 50]);
        $result = $http($url . '?' . $query, $headers, [], 5, 'GET');
        if ($result['status'] !== 200 || !is_array($result['body']['items'] ?? null)) {
            brevo_opportunity_log('deal_reconcile', $result['status']);
            return;
        }
        $matches = array_values(array_filter($result['body']['items'], static fn($item) =>
            ($item['attributes']['deal_name'] ?? null) === $name && !empty($item['id'])));
        if (count($matches) === 1 && count($result['body']['items']) < 50) {
            $save($detailsEnabled ? 'rename' : 'complete', (string)$matches[0]['id']);
        } else {
            // Search can lag behind creation. Never resend an ambiguous POST.
            brevo_opportunity_log('deal_reconcile_unconfirmed', 200);
        }
        return;
    }
    if ($state !== 'pending') return;
    $contactId = $contact();
    if ($contactId < 1) return;

    $payload = ['name' => $name, 'attributes' => $config['attributes'], 'linkedContactsIds' => [$contactId]];
    if ($detailsEnabled) {
        $metadata = brevo_deal_metadata($headers, $http);
        $details = brevo_opportunity_details($lead, $metadata, new DateTimeImmutable());
        if (array_intersect_key($payload['attributes'], $details['attributes'])) {
            throw new RuntimeException('Commercial attributes overlap base deal attributes');
        }
        $payload['attributes'] += $details['attributes'];
        $companyId = brevo_opportunity_company($lead, $contactId, $headers, $http);
        if ($companyId !== null) $payload['linkedCompaniesIds'] = [$companyId];
    }
    if (function_exists('campaign_request_budget') && !campaign_request_budget()) return;

    $save('sending', null);
    $result = $http($url, $headers, $payload, 5);
    $status = $result['status'];
    if ($status >= 200 && $status < 300 && !empty($result['body']['id'])) {
        $createdId = (string)$result['body']['id'];
        $save($detailsEnabled ? 'rename' : 'complete', $createdId);
        if ($detailsEnabled && (!function_exists('campaign_request_budget') || campaign_request_budget())) {
            brevo_process_opportunity($name, 'rename', $config, $contact, $save, $http, $lead, $createdId);
        }
    } elseif (brevo_opportunity_rejected($status)) {
        brevo_opportunity_log('deal_create_rejected', $status);
        $save('pending', null);
    } else {
        brevo_opportunity_log('deal_create_uncertain', $status);
        brevo_process_opportunity($name, 'sending', $config, $contact, $save, $http, $lead);
    }
}

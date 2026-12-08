<?php

/** The same lock and ambiguity marker are shared by both lead workers. */
function brevo_opportunity_company(array $lead, int $contactId, array $headers, callable $http): ?string {
    $name = trim((string)($lead['company'] ?? ''));
    if ($name === '') return null;
    $website = (string)($lead['website'] ?? '');
    $domain = strtolower(preg_replace('/^www\./i', '', (string)parse_url($website, PHP_URL_HOST)));
    $url = 'https://api.brevo.com/v3/companies';
    $directory = realpath((string)campaign_config('CAMPAIGN_DATA_DIR'));
    if (!$directory || !is_writable($directory)) throw new RuntimeException('Company journal unavailable');
    foreach (array_filter([realpath(dirname(__DIR__)), realpath($_SERVER['DOCUMENT_ROOT'] ?? '')]) as $publicRoot) {
        if ($directory === $publicRoot || str_starts_with($directory, $publicRoot . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Company journal must be private');
        }
    }
    $key = hash('sha256', brevo_commercial_label($name));
    $mask = umask(0077);
    $lock = null;
    try {
        $lock = fopen($directory . '/brevo-company-' . $key . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Company synchronization busy');
        $marker = $directory . '/brevo-company-' . $key . '.sending';
        $query = http_build_query(['filters' => ['attributes.name' => $name], 'limit' => 50]);
        $result = $http($url . '?' . $query, $headers, [], 5, 'GET');
        if ($result['status'] !== 200 || !is_array($result['body']['items'] ?? null)) {
            brevo_opportunity_log('company_lookup', $result['status']);
            throw new RuntimeException('Company lookup unavailable');
        }
        $items = $result['body']['items'];
        $matches = array_values(array_filter($items, static function (array $item) use ($name, $domain, $contactId): bool {
            $attributes = $item['attributes'] ?? [];
            if (empty($item['id']) || brevo_commercial_label((string)($attributes['name'] ?? '')) !== brevo_commercial_label($name)) return false;
            $existingDomain = strtolower(preg_replace('/^www\./i', '', (string)($attributes['domain'] ?? '')));
            $linked = array_map('intval', $item['linkedContactsIds'] ?? []);
            if ($domain !== '' && $existingDomain !== '') return $domain === $existingDomain;
            return in_array($contactId, $linked, true);
        }));
        if (count($matches) === 1 && count($items) < 50) {
            $company = $matches[0];
            $id = (string)$company['id'];
            if (is_file($marker)) unlink($marker);
            if (!in_array($contactId, array_map('intval', $company['linkedContactsIds'] ?? []), true)) {
                $link = $http($url . '/link-unlink/' . rawurlencode($id), $headers, ['linkContactIds' => [$contactId]], 5, 'PATCH');
                if ($link['status'] < 200 || $link['status'] >= 300) {
                    brevo_opportunity_log('company_contact_link', $link['status']);
                    throw new RuntimeException('Company contact link pending');
                }
            }
            return $id;
        }
        // A name alone does not establish identity. Leave ambiguous matches for qualification.
        if ($domain === '' || $items) return null;
        if (is_file($marker)) throw new RuntimeException('Company creation awaiting reconciliation');

        if (function_exists('campaign_request_budget') && !campaign_request_budget()) {
            throw new RuntimeException('Company creation deferred');
        }
        $reservation = fopen($marker, 'x');
        if (!$reservation) throw new RuntimeException('Company reservation unavailable');
        fclose($reservation);
        $created = $http($url, $headers, [
            'name' => $name,
            'attributes' => ['domain' => $domain],
            'linkedContactsIds' => [$contactId],
        ], 5);
        if ($created['status'] >= 200 && $created['status'] < 300 && !empty($created['body']['id'])) {
            // Keep the reservation until a lookup can see the new company.
            return (string)$created['body']['id'];
        }
        if (brevo_opportunity_rejected($created['status'])) unlink($marker);
        brevo_opportunity_log('company_create', $created['status']);
        throw new RuntimeException('Company creation pending');
    } finally {
        if (is_resource($lock)) fclose($lock);
        umask($mask);
    }
}

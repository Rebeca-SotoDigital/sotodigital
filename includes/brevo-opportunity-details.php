<?php

function brevo_commercial_label(string $value): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
}

function brevo_deal_metadata(array $headers, callable $http): array {
    $result = $http('https://api.brevo.com/v3/crm/attributes/deals', $headers, [], 5, 'GET');
    if ($result['status'] !== 200 || !is_array($result['body']) || !array_is_list($result['body'])) {
        brevo_opportunity_log('deal_metadata', $result['status']);
        throw new RuntimeException('Brevo deal metadata unavailable');
    }
    $metadata = [];
    foreach ($result['body'] as $entry) {
        if (is_string($entry['label'] ?? null) && is_string($entry['internalName'] ?? null)) {
            $label = brevo_commercial_label($entry['label']);
            if (isset($metadata[$label])) $entry['isValueReadonly'] = true;
            $metadata[$label] = $entry;
        }
    }
    return $metadata;
}

/** Exact displayed labels or explicit aliases. Option keys always come from Brevo. */
function brevo_deal_option_values(array $field, array $aliases): array {
    $keys = $labels = [];
    foreach ($field['attributeOptions'] ?? [] as $option) {
        $label = $option['value'] ?? null;
        $key = $option['key'] ?? null;
        if (is_string($label) && (is_string($key) || is_int($key)) &&
            in_array(brevo_commercial_label($label), $aliases, true)) {
            $keys[] = $key;
            $labels[] = $label;
        }
    }
    return [$keys, $labels];
}

function brevo_opportunity_details(array $lead, array $metadata, DateTimeImmutable $now): array {
    $attributes = [];
    $serviceField = $metadata['servicio solicitado'] ?? [];
    $priorityField = $metadata['prioridad comercial'] ?? [];
    $followUpField = $metadata['próximo seguimiento'] ?? [];
    foreach ([$serviceField, $priorityField, $followUpField] as $field) {
        if (empty($field['internalName']) || !empty($field['isValueReadonly'])) {
            throw new RuntimeException('Missing writable commercial deal attribute');
        }
    }
    $ids = array_column([$serviceField, $priorityField, $followUpField], 'internalName');
    $reserved = ['amount', 'pipeline', 'deal_stage', 'deal_owner', 'deal_name'];
    foreach (['origen de la oportunidad', 'cuota mensual prevista', 'fecha de envío de propuesta'] as $label) {
        if (isset($metadata[$label]['internalName'])) $reserved[] = $metadata[$label]['internalName'];
    }
    if (count(array_unique($ids)) !== 3 || array_intersect($ids, $reserved) ||
        ($followUpField['attributeTypeName'] ?? '') !== 'date') {
        throw new RuntimeException('Unexpected deal attribute schema');
    }

    $services = require __DIR__ . '/campaign-services.php';
    $slug = $lead['service'] ?? '';
    $text = brevo_commercial_label($lead['request'] ?? '');
    $aliases = [];
    $configured = campaign_config('BREVO_OPPORTUNITY_SERVICE_LABELS', []);
    if (is_string($configured)) $configured = json_decode($configured, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($configured)) throw new RuntimeException('Invalid service labels configuration');
    // Catalog labels verified in Brevo. The keys still come from the live schema.
    $catalog = [
        'diseno-web' => ['Diseño y desarrollo web', 'página web', 'sitio web'],
        'seo' => ['SEO y posicionamiento web'],
        'meta-ads' => ['Instagram y Facebook Ads', 'Meta Ads', 'Facebook Ads', 'Instagram Ads'],
        'pantalla-led' => ['Publicidad en pantalla LED'],
    ];
    $matchesText = static function (string $label) use ($text): bool {
        return mb_strlen($label) >= 4 &&
            preg_match('/(?<!\p{L})' . preg_quote($label, '/') . '(?!\p{L})/u', $text) === 1;
    };
    foreach ($services as $key => $definition) {
        if ($key === 'estrategia-digital') continue;
        $labels = array_map('brevo_commercial_label', array_merge(
            [$definition[0], str_replace('-', ' ', $key)],
            $catalog[$key] ?? [],
            (array)($configured[$key] ?? [])
        ));
        if ($slug === $key || array_filter($labels, $matchesText)) {
            $aliases = array_merge($aliases, $labels);
        }
    }
    // A confirmed request can name a Brevo service with no separate web landing.
    foreach ($serviceField['attributeOptions'] ?? [] as $option) {
        if (!is_string($option['value'] ?? null)) continue;
        $label = brevo_commercial_label($option['value']);
        if (!in_array($label, ['varios servicios', 'otros'], true) && $matchesText($label)) $aliases[] = $label;
    }
    [$keys, $labels] = brevo_deal_option_values($serviceField, $aliases);
    $serviceType = strtolower((string)($serviceField['attributeTypeName'] ?? ''));
    $multiple = str_contains($serviceType, 'multi');
    if ($keys && ($multiple || count($keys) === 1)) {
        $attributes[$serviceField['internalName']] = $multiple ? $keys : $keys[0];
    } elseif (count($keys) > 1) {
        [$combinedKeys] = brevo_deal_option_values($serviceField, ['varios servicios']);
        if (count($combinedKeys) === 1) $attributes[$serviceField['internalName']] = $combinedKeys[0];
    }
    $knownService = $slug !== 'estrategia-digital' && isset($services[$slug]) ? $services[$slug][0] : '';
    $serviceName = $labels ? implode(' + ', $labels) : ($knownService ?: 'Consulta comercial');
    if ($serviceType === 'text' && $knownService !== '') $attributes[$serviceField['internalName']] = $knownService;

    $strongIntent = preg_match('/(?:^|[.!?]\s+)(?:quiero contratar|queremos contratar|vamos a contratar|confirmo la contratación)\b/u', $text);
    $urgentAndClear = ($lead['urgency'] ?? '') === 'ahora' &&
        ($lead['objective'] ?? '') !== 'orientacion' && !in_array($slug, ['', 'estrategia-digital'], true);
    $exploratory = ($lead['urgency'] ?? '') === 'explorando' ||
        preg_match('/\b(?:solo estoy explorando|solo estamos explorando|solo quiero información)\b/u', $text);
    $priority = $strongIntent || $urgentAndClear ? 'alta' : ($exploratory ? 'baja' : 'media');
    [$priorityKeys] = brevo_deal_option_values($priorityField, [$priority]);
    if (count($priorityKeys) !== 1) throw new RuntimeException('Unexpected deal priority options');
    $attributes[$priorityField['internalName']] = $priorityKeys[0];

    $days = filter_var(campaign_config('BREVO_OPPORTUNITY_FOLLOW_UP_DAYS', 1), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 365],
    ]);
    if (!$days) throw new RuntimeException('Invalid follow-up period');
    $followUp = $now->setTimezone(new DateTimeZone('Europe/Madrid'))->modify('+' . $days . ' days');
    $attributes[$followUpField['internalName']] = $followUp->format('Y-m-d');

    $party = trim((string)($lead['company'] ?? '')) ?: trim((string)($lead['name'] ?? ''));
    return [
        'name' => mb_substr($party, 0, 100) . ' | ' . mb_substr($serviceName, 0, 100),
        'attributes' => $attributes,
    ];
}

/** Safely supplement an existing card without replacing values entered by sales. */
function brevo_existing_deal_changes(array $remote, array $details, string $technicalName): array {
    $current = $remote['attributes'] ?? [];
    $patch = [];
    if (($current['deal_name'] ?? null) === $technicalName) $patch['name'] = $details['name'];
    foreach ($details['attributes'] as $key => $value) {
        if (!array_key_exists($key, $current) || in_array($current[$key], ['', null, []], true)) {
            $patch['attributes'][$key] = $value;
        }
    }
    return $patch;
}

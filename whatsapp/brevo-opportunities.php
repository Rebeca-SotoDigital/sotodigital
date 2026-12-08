<?php
declare(strict_types=1);

require_once __DIR__ . '/lead-store.php';
require_once __DIR__ . '/brevo-client.php';

/** The confirmed lead files are the durable queue, independent of Meta delivery. */
function procesarOportunidadWhatsApp(?callable $http = null): void
{
    $config = brevo_opportunity_config('whatsapp');
    if (!$config) return;

    $directory = leadDirectory();
    $previousUmask = umask(0077);
    $lock = null;
    try {
        $lock = fopen($directory . '/brevo-worker.lock', 'c');
        if (!$lock) throw new RuntimeException('Brevo worker lock unavailable');
        if (!flock($lock, LOCK_EX | LOCK_NB)) return;

        $db = new PDO('sqlite:' . $directory . '/brevo-opportunities.sqlite');
        $db->exec("CREATE TABLE IF NOT EXISTS opportunities (
            request_id TEXT PRIMARY KEY, state TEXT NOT NULL, deal_id TEXT, attempted_at INTEGER NOT NULL
        )");
        $http ??= 'campaign_http';
        $lookup = $db->prepare('SELECT state, attempted_at, deal_id FROM opportunities WHERE request_id=?');
        $write = $db->prepare('INSERT OR REPLACE INTO opportunities VALUES (?,?,?,?)');
        $next = null;
        foreach (new DirectoryIterator($directory) as $file) {
            if (!$file->isFile() || !preg_match('/\A([a-f0-9]{64})\.json\z/', $file->getFilename(), $match)) continue;
            $id = $match[1];
            $lookup->execute([$id]);
            $previous = $lookup->fetch(PDO::FETCH_ASSOC);
            $state = $previous['state'] ?? 'pending';
            $attemptedAt = (int)($previous['attempted_at'] ?? 0);
            if ($state === 'complete' || $attemptedAt > time() - 300 ||
                ($next !== null && $attemptedAt >= $next['attemptedAt'])) continue;

            $lead = json_decode((string)file_get_contents($file->getPathname()), true);
            if (($lead['id'] ?? '') !== $id || empty($lead['solicitud_id']) ||
                ($lead['confirmado'] ?? false) !== true || ($lead['consentimiento'] ?? false) !== true ||
                !filter_var($lead['email'] ?? '', FILTER_VALIDATE_EMAIL) ||
                !is_string($lead['creado_en'] ?? null)) continue;
            $created = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $lead['creado_en']);
            if (!$created || $created < $config['cutoff']) continue;

            $next = ['id' => $id, 'state' => $state, 'lead' => $lead, 'attemptedAt' => $attemptedAt, 'dealId' => $previous['deal_id'] ?? null];
            if ($attemptedAt === 0) break;
        }
        if ($next === null) return;

        $save = static function (string $state, ?string $dealId) use ($write, $next): void {
            $write->execute([$next['id'], $state, $dealId, time()]);
        };
        $save($next['state'], $next['dealId']);
        $perfil = sotoBrevoPerfilLead($next['lead']);
        $company = trim($perfil['company']);
        if (preg_match('/^(?:sin nombre|aún no tiene nombre|no tiene nombre|no tengo negocio)[.!]?$/iu', $company)) $company = '';
        $lead = [
            'name' => trim($perfil['name'] . ' ' . $perfil['surname']),
            'company' => $company,
            'website' => $perfil['website'],
            'request' => trim($next['lead']['necesidad'] . ' ' . ($next['lead']['servicio'] ?? '')),
            'objective' => (string)($next['lead']['objetivo'] ?? ''),
            'phone' => $perfil['phone'],
            'whatsapp' => true,
        ];
        $contact = static function () use ($next, $http): int {
            return sotoBrevoGuardarContacto(['brevo_api_key' => campaign_config('BREVO_API_KEY')], $next['lead'], $http, false);
        };
        brevo_process_opportunity('Solicitud WhatsApp ' . $next['id'], $next['state'], $config, $contact, $save, $http, $lead, $next['dealId']);
    } finally {
        if (is_resource($lock)) fclose($lock);
        umask($previousUmask);
    }
}

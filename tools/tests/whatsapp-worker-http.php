<?php
declare(strict_types=1);

function whatsapp_http_check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function whatsapp_test_process(array $command): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start PHP');
    $body = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $body, $errors];
}

$root = dirname(__DIR__, 2);
$base = sys_get_temp_dir() . '/soto-http-test-' . bin2hex(random_bytes(6));
mkdir($base, 0700);
mkdir($base . '/public', 0700);
mkdir($base . '/private', 0700);
$public = $base . '/public';
$configPath = $public . '/whatsapp-config.php';
$workerPath = $public . '/worker-agent.php';
$token = str_repeat('fixture-worker-', 3);
$config = [
    'worker_token' => $token,
    'access_token' => 'fake-meta-secret',
    'phone_number_id' => 'fixture-phone',
    'anthropic_api_key' => 'fake-ai-secret',
    'agent_storage_dir' => $base . '/private',
    'agent_enabled' => true,
    'agent_live_send' => true,
];
$save = static fn(array $values) => file_put_contents($configPath, '<?php return ' . var_export($values, true) . ';');

try {
    copy($root . '/whatsapp/worker-agent.php', $workerPath);
    copy($root . '/whatsapp/agent-runtime.php', $public . '/agent-runtime.php');
    file_put_contents($public . '/queue-worker.php', '<?php function procesarColaWhatsApp($sender, $limit) {
        if ($sender !== "enviarWhatsAppMeta" || $limit !== 1) throw new RuntimeException("Unexpected arguments");
        return ["completados" => 1, "revision" => 0];
    }');
    file_put_contents($public . '/brevo-opportunities.php', '<?php function procesarOportunidadWhatsApp() {}');
    $noticeMarker = $base . '/notifier-ran';
    file_put_contents($public . '/lead-notifier.php', '<?php function sotoSincronizarUnLead(array $config): string {
        file_put_contents(' . var_export($noticeMarker, true) . ', "called"); return "completado";
    }');
    $request = static function (string $method, string $sentToken = '', string $diagnostic = '') use ($public, $workerPath): array {
        $code = '$_SERVER["DOCUMENT_ROOT"]=' . var_export($public, true) . ';'
            . '$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
            . '$_SERVER["HTTP_X_SOTO_WORKER_TOKEN"]=' . var_export($sentToken, true) . ';'
            . '$_GET["diagnostic"]=' . var_export($diagnostic, true) . ';'
            . 'register_shutdown_function(static fn() => print("\\nHTTP=" . http_response_code()));'
            . 'require ' . var_export($workerPath, true) . ';';
        [$exit, $output, $logs] = whatsapp_test_process([PHP_BINARY, '-r', $code]);
        whatsapp_http_check($exit === 0, 'Worker subprocess failed');
        [$body, $status] = explode("\nHTTP=", $output, 2);
        foreach (['fixture-worker-', 'fake-meta-secret', 'fake-ai-secret'] as $secret) {
            whatsapp_http_check(!str_contains($body . $logs, $secret), 'Worker leaked credentials');
        }
        return [(int)$status, $body, $logs];
    };

    file_put_contents($configPath, "<?php return [\n'worker_token' => 'fake-worker-secret'\n'agent_enabled' => true,\n];");
    [$exit, , $error] = whatsapp_test_process([PHP_BINARY, $root . '/tools/check-whatsapp-config.php', $configPath]);
    whatsapp_http_check($exit === 1 && str_contains($error, 'línea 3') && !str_contains($error, 'fake-worker-secret'), 'Preflight missed the missing comma');
    [$status] = $request('POST', $token, 'config');
    whatsapp_http_check($status === 503, 'Bad config should fail before diagnostics');

    $save($config);
    [$exit] = whatsapp_test_process([PHP_BINARY, $root . '/tools/check-whatsapp-config.php', $configPath]);
    whatsapp_http_check($exit === 0, 'Valid configuration failed preflight');
    $save(array_replace($config, ['anthropic_api_key' => '', 'worker_token' => 'short-fixture', 'agent_live_send' => 'true']));
    [$exit, , $error] = whatsapp_test_process([PHP_BINARY, $root . '/tools/check-whatsapp-config.php', $configPath]);
    whatsapp_http_check($exit === 1 && str_contains($error, 'anthropic_api_key') &&
        str_contains($error, '32 caracteres') && str_contains($error, 'booleano true') &&
        !str_contains($error, 'short-fixture'), 'Preflight must reject missing keys, short tokens and string booleans');
    $save(array_replace($config, ['agent_storage_dir' => $root . '/whatsapp']));
    [$exit, , $error] = whatsapp_test_process([PHP_BINARY, $root . '/tools/check-whatsapp-config.php', $configPath]);
    whatsapp_http_check($exit === 1 && str_contains($error, 'raíz pública'), 'Local preflight must reject public storage');
    [$exit, , $error] = whatsapp_test_process([PHP_BINARY, $root . '/tools/check-whatsapp-config.php', $configPath, '--remote-path']);
    whatsapp_http_check($exit === 0, 'Remote path mode should defer host filesystem validation');

    [$status] = $request('GET');
    whatsapp_http_check($status === 405, 'GET must not start worker');
    [$status] = $request('POST', 'wrong', 'config');
    whatsapp_http_check($status === 403, 'Diagnostic must require the worker token');

    $save(array_replace($config, ['agent_storage_dir' => $base . '/missing']));
    [$status, $body] = $request('POST', $token, 'config');
    $diagnostic = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    whatsapp_http_check($status === 200 && $diagnostic['modo'] === 'diagnostico_sin_envios' &&
        $diagnostic['configuracion']['carpeta_existe'] === false &&
        $diagnostic['versiones_sha256']['queue-worker.php'] === hash_file('sha256', $public . '/queue-worker.php') &&
        !array_key_exists('whatsapp-config.php', $diagnostic['versiones_sha256']) &&
        !file_exists($base . '/missing'), 'Diagnostic must report missing storage without creating it');
    [$status, $body, $logs] = $request('POST', $token);
    whatsapp_http_check($status === 503 && $body === 'WORKER_UNAVAILABLE: storage_path_not_found' &&
        str_contains($logs, 'storage_path_not_found'), 'Missing folder must cause a useful private error');
    $save(array_replace($config, ['agent_live_send' => false]));
    [$status, , $logs] = $request('POST', $token);
    whatsapp_http_check($status === 503 && str_contains($logs, 'live_send_disabled'), 'Disabled live sends must stop the worker');

    $save($config);
    [$status, $body] = $request('POST', $token);
    whatsapp_http_check($status === 200 && $body === 'OK: 1 completados; 0 en revisión' && !is_file($noticeMarker),
        'Normal job ran the disabled notifier or did not reach the queue');
    $save($config + ['brevo_enabled' => true]);
    [$status] = $request('POST', $token, 'config');
    whatsapp_http_check($status === 200 && !is_file($noticeMarker), 'The protected diagnostic triggered notifications');
    [$status, $body] = $request('POST', $token);
    whatsapp_http_check($status === 200 && $body === 'OK: 1 completados; 0 en revisión' && file_get_contents($noticeMarker) === 'called',
        'Normal WhatsApp cron did not run the enabled notifier');
    $save($config);
    file_put_contents($public . '/queue-worker.php', '<?php function procesarColaWhatsApp($sender, $limit) {
        return ["completados" => 0, "revision" => 0, "ocupado" => true];
    }');
    [$status, $body] = $request('POST', $token);
    whatsapp_http_check($status === 200 && str_contains($body, 'trabajador ocupado'), 'Overlap must not return 503');

    file_put_contents($public . '/queue-worker.php', '<?php function fixtureBrokenWorker( {');
    [$status, $body, $logs] = $request('POST', $token);
    whatsapp_http_check($status === 503 && $body === 'WORKER_UNAVAILABLE: queue_parse_error' &&
        str_contains($logs, 'queue_parse_error'), 'Broken deployed queue PHP should identify the failing stage');

    foreach (['queue-order.php', 'queue-storage.php', 'webhook-event-processor.php'] as $file) {
        copy($root . '/whatsapp/' . $file, $public . '/' . $file);
    }
    $queuePath = $base . '/private/queue';
    $brokenQueuePath = $queuePath . '/' . hash('sha256', 'wamid.diagnostic-fixture') . '.json';
    file_put_contents($brokenQueuePath, '{invalid');
    $leadId = str_repeat('a', 64);
    file_put_contents($base . '/private/leads/' . $leadId . '.json', json_encode([
        'id' => $leadId, 'confirmado' => true, 'consentimiento' => true,
        'creado_en' => '2026-12-08T14:00:00Z', 'email' => 'private-test@example.invalid'
    ], JSON_THROW_ON_ERROR));
    [$status, $body] = $request('POST', $token, 'config');
    $diagnostic = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    whatsapp_http_check($status === 200 && !$diagnostic['salidas']['notificador_activo'] &&
        $diagnostic['salidas']['ultimo_lead_confirmado']['fecha_utc'] === '2026-12-08T14:00:00+00:00' &&
        $diagnostic['cola']['estado'] === 'legible' && $diagnostic['cola']['registros_invalidos'] === 1 &&
        file_get_contents($brokenQueuePath) === '{invalid' &&
        !str_contains($body, 'private-test@example.invalid') && !str_contains($body, $leadId),
        'Delivery diagnostic did not report the last lead privately');
    echo "PASS: WhatsApp preflight, broken PHP config, protected diagnostics, storage checks and normal worker execution.\n";
} finally {
    $contents = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($contents as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($base);
}

<?php
declare(strict_types=1);

/**
 * Ejecutor HTTPS protegido - Soto Digital.
 *
 * Solo acepta POST autenticado.
 * Procesa como máximo un mensaje por invocación.
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=utf-8');
header('X-Soto-Worker-Diagnostic: config-v1');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

$autorizado = false;
$etapa = 'config';
try {
    // Comprobar autorización antes de cargar
    // Claude o procesar conversaciones.
    $config = require __DIR__ . '/whatsapp-config.php';

    if (!is_array($config)) {
        throw new RuntimeException(
            'Configuración inválida'
        );
    }

    $tokenEsperado = $config['worker_token'] ?? null;

    $tokenRecibido =
        $_SERVER['HTTP_X_SOTO_WORKER_TOKEN'] ?? '';

    if (
        !is_string($tokenEsperado) ||
        strlen($tokenEsperado) < 32 ||
        !is_string($tokenRecibido) ||
        !hash_equals($tokenEsperado, $tokenRecibido)
    ) {
        http_response_code(403);
        exit;
    }

    $autorizado = true;
    $etapa = 'diagnostic';
    if (($_SERVER['HTTP_X_SOTO_DIAGNOSTIC'] ?? '') === 'config' || ($_GET['diagnostic'] ?? '') === 'config') {
        $checks = [];
        foreach (['access_token', 'phone_number_id', 'anthropic_api_key', 'agent_storage_dir'] as $name) {
            $value = $config[$name] ?? null;
            $checks[$name . '_presente'] = is_string($value) && trim($value) !== '';
        }
        foreach (['agent_enabled', 'agent_live_send'] as $name) {
            $checks[$name] = ($config[$name] ?? false) === true;
        }

        $storage = $config['agent_storage_dir'] ?? '';
        $absolute = is_string($storage) && str_starts_with($storage, '/');
        $resolved = $absolute ? realpath($storage) : false;
        $checks['ruta_absoluta'] = $absolute;
        $checks['carpeta_existe'] = $resolved !== false && is_dir($resolved);
        $checks['carpeta_escribible'] = $checks['carpeta_existe'] && is_writable($resolved);
        $checks['fuera_de_la_web'] = $checks['carpeta_existe'];
        foreach (array_filter([
            realpath(__DIR__),
            realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')),
        ]) as $publicRoot) {
            if ($resolved === $publicRoot || ($resolved && str_starts_with($resolved, rtrim($publicRoot, '/') . '/'))) {
                $checks['fuera_de_la_web'] = false;
            }
        }

        $queues = [];
        foreach (['queue', 'events', 'journal', 'conversations', 'pipeline', 'leads'] as $folder) {
            $target = $resolved ? $resolved . '/' . $folder : '';
            $queues[$folder] = $checks['carpeta_existe'] && is_dir($target);
        }

        $versiones = [];
        foreach ([
            '.htaccess', 'conversation-controller.php', 'lead-extractor.php', 'lead-confirmation.php',
            'lead-pipeline.php', 'lead-store.php', 'message-guard.php', 'queue-order.php', 'queue-storage.php',
            'queue-worker.php', 'webhook-event-processor.php', 'whatsapp-bridge.php',
            'brevo-client.php', 'brevo-opportunities.php', 'lead-notifier.php', 'run-lead-notifier.php',
            '../includes/brevo-opportunities.php',
        ] as $file) {
            $path = __DIR__ . '/' . $file;
            $versiones[$file] = is_file($path) && is_readable($path) ? (hash_file('sha256', $path) ?: null) : null;
        }

        $salidas = [
            'notificador_activo' => ($config['brevo_enabled'] ?? false) === true,
            'notificador_corte_valido' => strtotime((string)($config['brevo_start_at'] ?? '')) !== false,
            'notificador_campos_faltantes' => [],
            'oportunidades_configuracion' => 'no_disponible',
            'ultimo_lead_confirmado' => null,
        ];
        foreach (['brevo_api_key', 'brevo_sender_email', 'lead_notification_email'] as $name) {
            if (trim((string)($config[$name] ?? '')) === '') $salidas['notificador_campos_faltantes'][] = $name;
        }
        if ((int)($config['brevo_list_id'] ?? 0) !== 6) $salidas['notificador_campos_faltantes'][] = 'brevo_list_id';
        $deals = null;
        try {
            $shared = __DIR__ . '/../includes/brevo-opportunities.php';
            if (is_file($shared)) {
                require_once $shared;
                $deals = brevo_opportunity_config('whatsapp');
                $salidas['oportunidades_configuracion'] = $deals ? 'activa' : 'desactivada';
            }
        } catch (Throwable $e) {
            $salidas['oportunidades_configuracion'] = 'invalida';
        }

        $ultimaOportunidad = null;
        if ($checks['fuera_de_la_web'] && $queues['leads']) {
            $latest = null;
            foreach (new DirectoryIterator($resolved . '/leads') as $file) {
                if (!$file->isFile() || !preg_match('/\A([a-f0-9]{64})\.json\z/', $file->getFilename(), $match)) continue;
                $lead = json_decode((string)file_get_contents($file->getPathname()), true);
                if (($lead['id'] ?? '') !== $match[1] || ($lead['confirmado'] ?? false) !== true ||
                    ($lead['consentimiento'] ?? false) !== true || !is_string($lead['creado_en'] ?? null)) continue;
                $created = strtotime($lead['creado_en']);
                if ($created !== false && ($latest === null || $created > $latest['created'])) {
                    $latest = ['id' => $match[1], 'created' => $created];
                }
            }
            if ($latest !== null) {
                $cutoff = strtotime((string)($config['brevo_start_at'] ?? ''));
                $noticePath = $resolved . '/notifications/' . $latest['id'] . '.json';
                $notice = is_file($noticePath) ? json_decode((string)file_get_contents($noticePath), true) : [];
                $dealState = null;
                try {
                    $dbPath = $resolved . '/leads/brevo-opportunities.sqlite';
                    if (is_file($dbPath)) {
                        $db = new PDO('sqlite:' . $dbPath, null, null, [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
                        $query = $db->prepare('SELECT state, deal_id FROM opportunities WHERE request_id=?');
                        $query->execute([$latest['id']]);
                        $deal = $query->fetch(PDO::FETCH_ASSOC);
                        $dealState = $deal['state'] ?? null;
                        $ultimaOportunidad = $deal['deal_id'] ?? null;
                    }
                } catch (Throwable $e) {
                    $dealState = 'lectura_no_disponible';
                }
                $salidas['ultimo_lead_confirmado'] = [
                    'fecha_utc' => gmdate('c', $latest['created']),
                    'desde_corte_correo' => $cutoff !== false && $latest['created'] >= $cutoff,
                    'desde_corte_oportunidad' => $deals !== null && $latest['created'] >= $deals['cutoff']->getTimestamp(),
                    'estado_correo' => $notice['fase'] ?? null,
                    'estado_correo_equipo' => $notice['aviso'] ?? null,
                    'estado_correo_cliente' => $notice['cliente'] ?? null,
                    'estado_oportunidad' => $dealState,
                ];
            }
        }
        if (($_GET['brevo'] ?? '') === '1') {
            try {
                require_once __DIR__ . '/brevo-client.php';
                $salidas['consulta_brevo'] = sotoBrevoDiagnosticar((string)($config['brevo_api_key'] ?? ''), $ultimaOportunidad);
            } catch (Throwable $e) {
                $salidas['consulta_brevo'] = ['estado' => 'lectura_no_disponible'];
            }
        }

        $cola = ['estado' => 'no_disponible'];
        if ($checks['fuera_de_la_web'] && $queues['queue'] && is_file(__DIR__ . '/queue-order.php')) {
            try {
                require_once __DIR__ . '/queue-order.php';
                $plan = planificarColaWhatsApp($resolved . '/queue');
                $estados = array_count_values(array_column($plan['bloqueados'], 'estado'));
                $cola = [
                    'estado' => 'legible',
                    'elegibles' => $plan['total_elegibles'],
                    'bloqueados' => $plan['total_bloqueados'],
                    'en_revision' => $estados['revision'] ?? 0,
                    'procesando' => $estados['procesando'] ?? 0,
                    'registros_invalidos' => $plan['registros_invalidos'] ?? 0,
                ];
            } catch (Throwable $e) {
                $cola['estado'] = 'lectura_no_disponible';
            }
        }

        // An authenticated diagnostic never starts the agent or changes its storage.
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
        echo json_encode(['modo' => 'diagnostico_sin_envios', 'configuracion' => $checks, 'carpetas_existentes' => $queues, 'versiones_sha256' => $versiones, 'salidas' => $salidas, 'cola' => $cola], JSON_THROW_ON_ERROR);
        exit;
    }

    $etapa = 'startup';
    require_once __DIR__ . '/agent-runtime.php';

    $config = iniciarRuntimeAgente();

    if (($config['agent_live_send'] ?? false) !== true) {
        error_log('SOTO_AGENT_WORKER_ERROR: live_send_disabled');
        http_response_code(503);
        echo 'WORKER_UNAVAILABLE: live_send_disabled';
        exit;
    }

    $etapa = 'queue';
    require_once __DIR__ . '/queue-worker.php';

    $resultado = procesarColaWhatsApp(
        'enviarWhatsAppMeta',
        1
    );

    if (!empty($resultado['ocupado'])) {
        http_response_code(200);
        echo 'OK: trabajador ocupado; este ciclo no ha procesado mensajes';
        exit;
    }

    try {
        require_once __DIR__ . '/brevo-opportunities.php';
        procesarOportunidadWhatsApp();
    } catch (Throwable $e) {
        error_log('{"integration":"brevo_opportunities","operation":"whatsapp_processing_pending"}');
    }

    if (($config['brevo_enabled'] ?? false) === true) {
        try {
            require_once __DIR__ . '/lead-notifier.php';
            sotoSincronizarUnLead($config);
        } catch (Throwable $e) {
            error_log('SOTO_BREVO_RUN_ERROR: ' . get_class($e));
        }
    }

    // Sin nombres, teléfonos ni mensajes
    // en la respuesta HTTP.
    http_response_code(200);

    echo 'OK: ' .
        (int) $resultado['completados'] .
        ' completados; ' .
        (int) $resultado['revision'] .
        ' en revisión';

} catch (Throwable $e) {
    // No publicar detalles internos ni credenciales.
    $configurationErrors = [
        'Configuración privada inválida' => 'invalid_config',
        'Falta configuración: access_token' => 'missing_access_token',
        'Falta configuración: phone_number_id' => 'missing_phone_number_id',
        'Falta configuración: anthropic_api_key' => 'missing_anthropic_api_key',
        'Falta configuración: agent_storage_dir' => 'missing_storage_path',
        'El agente está desactivado' => 'agent_disabled',
        'La ruta privada debe ser absoluta' => 'storage_path_not_absolute',
        'El almacenamiento privado no existe' => 'storage_path_not_found',
        'El almacenamiento debe estar fuera de la web' => 'storage_inside_web',
        'El almacenamiento no permite escritura' => 'storage_not_writable',
        'Directorio privado no escribible' => 'storage_subdirectory_not_writable',
        'No se pudo crear un directorio privado' => 'storage_subdirectory_creation_failed',
        'No se pudo leer la cola' => 'queue_unreadable',
        'No se pudo abrir el bloqueo' => 'queue_lock_unavailable',
        'No se pudo adquirir el bloqueo' => 'queue_lock_failed',
    ];
    $motivo = $configurationErrors[$e->getMessage()] ?? match (true) {
        $e instanceof ParseError => $etapa . '_parse_error',
        default => $etapa . '_failed',
    };
    error_log('SOTO_AGENT_WORKER_ERROR: ' . $motivo . ' (' . get_class($e) . ')');

    http_response_code(503);
    echo 'WORKER_UNAVAILABLE' . ($autorizado ? ': ' . $motivo : '');
}

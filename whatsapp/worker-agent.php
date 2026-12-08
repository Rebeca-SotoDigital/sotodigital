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

        // An authenticated diagnostic never starts the agent or changes its storage.
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
        echo json_encode(['modo' => 'diagnostico_sin_envios', 'configuracion' => $checks, 'carpetas_existentes' => $queues], JSON_THROW_ON_ERROR);
        exit;
    }

    require_once __DIR__ . '/agent-runtime.php';

    $config = iniciarRuntimeAgente();

    if (($config['agent_live_send'] ?? false) !== true) {
        error_log('SOTO_AGENT_WORKER_ERROR: live_send_disabled');
        http_response_code(503);
        exit;
    }

    require_once __DIR__ . '/queue-worker.php';

    $resultado = procesarColaWhatsApp(
        'enviarWhatsAppMeta',
        1
    );

    try {
        require_once __DIR__ . '/brevo-opportunities.php';
        procesarOportunidadWhatsApp();
    } catch (Throwable $e) {
        error_log('{"integration":"brevo_opportunities","operation":"whatsapp_processing_pending"}');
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
    ];
    error_log('SOTO_AGENT_WORKER_ERROR: ' . ($configurationErrors[$e->getMessage()] ?? get_class($e)));

    http_response_code(503);
    echo 'WORKER_UNAVAILABLE';
}

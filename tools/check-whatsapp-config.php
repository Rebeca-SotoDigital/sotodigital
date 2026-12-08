<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// The input must be a trusted PHP configuration file belonging to this project.
$path = $argv[1] ?? '';
$remotePath = ($argv[2] ?? '') === '--remote-path';
if (!is_file($path) || !is_readable($path) || ($argc > 2 && !$remotePath) || $argc > 3) {
    fwrite(STDERR, "Uso: php tools/check-whatsapp-config.php /ruta/whatsapp-config.php [--remote-path]\n");
    exit(2);
}

set_error_handler(static function (): never {
    throw new RuntimeException('Configuration could not be loaded');
});
ob_start();
try {
    $config = require $path;
} catch (ParseError $error) {
    ob_end_clean();
    fwrite(STDERR, 'PHP inválido en la línea ' . $error->getLine() . ".\n");
    exit(1);
} catch (Throwable $error) {
    ob_end_clean();
    fwrite(STDERR, "No se pudo cargar la configuración.\n");
    exit(1);
}
ob_end_clean();
restore_error_handler();

if (!is_array($config)) {
    fwrite(STDERR, "El archivo debe devolver un array.\n");
    exit(1);
}

$errors = [];
foreach (['access_token', 'phone_number_id', 'anthropic_api_key', 'agent_storage_dir', 'worker_token'] as $name) {
    if (!is_string($config[$name] ?? null) || trim($config[$name]) === '') $errors[] = "$name falta o está vacío.";
}
if (is_string($config['worker_token'] ?? null) && strlen($config['worker_token']) < 32) {
    $errors[] = 'worker_token debe tener al menos 32 caracteres.';
}
foreach (['agent_enabled', 'agent_live_send'] as $name) {
    if (($config[$name] ?? false) !== true) $errors[] = "$name debe ser el booleano true para producción.";
}

$storage = $config['agent_storage_dir'] ?? '';
if (!is_string($storage) || !str_starts_with($storage, '/')) {
    $errors[] = 'agent_storage_dir debe ser una ruta absoluta.';
} elseif (!$remotePath) {
    $resolved = realpath($storage);
    if (!$resolved || !is_dir($resolved) || !is_writable($resolved)) {
        $errors[] = 'El almacenamiento debe existir y permitir escritura.';
    } else {
        $documentRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
        $publicRoots = [dirname(__DIR__)];
        if ($documentRoot !== '' && ($physicalRoot = realpath($documentRoot))) $publicRoots[] = $physicalRoot;
        foreach ($publicRoots as $public) {
            if ($resolved === $public || str_starts_with($resolved, rtrim($public, '/') . '/')) {
                $errors[] = 'El almacenamiento debe estar fuera de la raíz pública.';
                break;
            }
        }
    }
}

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}

echo $remotePath
    ? "Configuración válida. Verifica existencia, permisos y ubicación de la ruta en Arsys.\n"
    : "Configuración válida y almacenamiento local comprobado.\n";

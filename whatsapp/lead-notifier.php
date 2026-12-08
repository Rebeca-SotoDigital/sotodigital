<?php
declare(strict_types=1);
require_once __DIR__ . '/brevo-client.php';

/** Estado persistente: nunca reenviar automáticamente una notificación incierta. */
function sotoEstadoNotificacion(string $path, array $estado): void
{
    $tmp = tempnam(dirname($path), '.notify-');
    if ($tmp === false) { throw new RuntimeException('Error creando archivo temporal'); }
    try {
        if (!chmod($tmp, 0600)) { throw new RuntimeException('Error protegiendo la notificación'); }
        $json = json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $handle = fopen($tmp, 'wb');
        if ($handle === false) { throw new RuntimeException('Error abriendo estado de notificación'); }
        try {
            if (fwrite($handle, $json) !== strlen($json) || !fflush($handle) ||
                (function_exists('fsync') && !fsync($handle))) {
                throw new RuntimeException('Error guardando estado de notificación');
            }
        } finally {
            fclose($handle);
        }
        if (!rename($tmp, $path)) { throw new RuntimeException('Error publicando estado de notificación'); }
    } finally {
        if (is_file($tmp)) { unlink($tmp); }
    }
}

/** Procesa como máximo un nuevo lead confirmado, sin tocar la cola de WhatsApp. */
function sotoSincronizarUnLead(array $config, ?callable $contacto = null, ?callable $aviso = null, ?callable $confirmacion = null): string
{
    foreach (['brevo_api_key', 'brevo_sender_email', 'lead_notification_email'] as $campo) {
        if (!is_string($config[$campo] ?? null) || trim($config[$campo]) === '') {
            throw new RuntimeException('Falta configuración privada de Brevo: ' . $campo);
        }
    }
    if (!filter_var($config['brevo_sender_email'], FILTER_VALIDATE_EMAIL)
        || !filter_var($config['lead_notification_email'], FILTER_VALIDATE_EMAIL)
        || (int) ($config['brevo_list_id'] ?? 0) !== 6) {
        throw new RuntimeException('Configuración de Brevo no válida');
    }
    $base = realpath((string) $config['agent_storage_dir']);
    if ($base === false) { throw new RuntimeException('Carpeta privada inexistente'); }
    $leads = $base . '/leads';
    $notificaciones = $base . '/notifications';
    if (!is_dir($notificaciones) && !mkdir($notificaciones, 0700, true) && !is_dir($notificaciones)) {
        throw new RuntimeException('No se pueden crear notificaciones');
    }
    $bloqueo = fopen($notificaciones . '/sync.lock', 'c');
    if ($bloqueo === false) { throw new RuntimeException('No se puede bloquear el sincronizador'); }
    try {
        if (!flock($bloqueo, LOCK_EX | LOCK_NB)) { return 'ocupado'; }
        $archivos = glob($leads . '/*.json') ?: [];
        sort($archivos, SORT_STRING);
        $hayEstadoCorrupto = false;
        foreach ($archivos as $archivo) {
            $lead = json_decode((string) file_get_contents($archivo), true);
            if (!is_array($lead) || ($lead['confirmado'] ?? false) !== true || ($lead['consentimiento'] ?? false) !== true) {
                continue;
            }
            // Los leads de prueba históricos no se distinguen de otros registros
            // del esquema anterior. Solo sincronizar automáticamente el esquema nuevo.
            $cliente = $lead['cliente_id'] ?? null;
            $solicitud = $lead['solicitud_id'] ?? null;
            $evidencia = $lead['evidencia'] ?? null;
            if (!is_string($cliente) || !preg_match('/^[a-f0-9]{64}$/D', $cliente) ||
                !is_string($solicitud) || !preg_match('/^[a-f0-9]{32}$/D', $solicitud) ||
                !is_array($evidencia) || ($lead['creado_en'] ?? null) !== ($evidencia['confirmado_en'] ?? null)) {
                continue;
            }
            $creado = strtotime((string) ($lead['creado_en'] ?? ''));
            $inicio = strtotime((string) ($config['brevo_start_at'] ?? ''));
            if ($creado === false || $inicio === false || $creado < $inicio) { continue; }
            $id = hash('sha256', $cliente . ':' . $solicitud);
            if (($lead['id'] ?? null) !== $id || basename($archivo) !== $id . '.json') { continue; }
            $path = $notificaciones . '/' . $id . '.json';
            $estado = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
            if (!is_array($estado)) {
                $hayEstadoCorrupto = true;
                continue;
            }
            $fase = $estado['fase'] ?? 'nuevo';
            $estado += [
                'contacto' => in_array($fase, ['nuevo', 'contacto_revision'], true) ? 'pendiente' : 'ok',
                'aviso' => match ($fase) {
                    'completado' => 'enviado', 'email_revision' => 'revision', 'email_enviando' => 'enviando', default => 'pendiente',
                },
                'cliente' => ($lead['enviar_confirmacion_cliente'] ?? false) === true ? 'pendiente' : 'omitido',
            ];
            $contactoPendiente = $estado['contacto'] === 'pendiente' && ($estado['contacto_reintentar'] ?? 0) <= time();
            if (!$contactoPendiente && $estado['aviso'] !== 'pendiente' && $estado['cliente'] !== 'pendiente') continue;

            if ($contactoPendiente) {
                // The upsert reconciles by identity before creating, so retrying the contact is safe.
                $estado['contacto_reintentar'] = time() + 300;
                $estado['fase'] = 'contacto_revision';
                sotoEstadoNotificacion($path, $estado);
                try {
                    $contactoId = ($contacto ?? 'sotoBrevoGuardarContacto')($config, $lead);
                    if (is_int($contactoId) && $contactoId > 0) $estado['brevo_contact_id'] = $contactoId;
                    $estado['contacto'] = 'ok';
                    $estado['fase'] = 'contacto_ok';
                } catch (Throwable $e) {
                    error_log('SOTO_BREVO_CONTACT_ERROR: ' . get_class($e));
                }
                sotoEstadoNotificacion($path, $estado);
            }

            $lead['brevo_contact_id'] = $estado['brevo_contact_id'] ?? null;
            foreach (['aviso' => ['admin_sent', $aviso], 'cliente' => ['confirmation_sent', $confirmacion]] as $campo => [$tipo, $enviar]) {
                if ($estado[$campo] !== 'pendiente') continue;
                // Each recipient has independent, durable delivery state.
                $estado[$campo] = 'enviando';
                $estado['fase'] = 'email_enviando';
                sotoEstadoNotificacion($path, $estado);
                try {
                    $messageId = $enviar ? $enviar($config, $lead) : sotoBrevoEnviarCorreoLead($config, $lead, $tipo);
                    $estado[$campo] = 'enviado';
                    $estado[$campo . '_message_id'] = (string)$messageId;
                } catch (Throwable $e) {
                    $estado[$campo] = 'revision';
                    error_log('SOTO_BREVO_EMAIL_ERROR: ' . get_class($e));
                }
                sotoEstadoNotificacion($path, $estado);
            }
            $estado['fase'] = match (true) {
                in_array($estado['aviso'], ['enviando', 'revision'], true),
                in_array($estado['cliente'], ['enviando', 'revision'], true) => 'email_revision',
                $estado['contacto'] !== 'ok' => 'contacto_revision',
                default => 'completado',
            };
            sotoEstadoNotificacion($path, $estado);
            return $estado['fase'];
        }
        return $hayEstadoCorrupto ? 'revision' : 'sin_pendientes';
    } finally {
        flock($bloqueo, LOCK_UN);
        fclose($bloqueo);
    }
}

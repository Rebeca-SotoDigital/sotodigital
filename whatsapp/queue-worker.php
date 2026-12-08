<?php
declare(strict_types=1);

require_once __DIR__ . '/webhook-event-processor.php';
require_once __DIR__ . '/message-guard.php';
require_once __DIR__ . '/conversation-controller.php';
require_once __DIR__ . '/whatsapp-bridge.php';
require_once __DIR__ . '/delivery-worker.php';
require_once __DIR__ . '/queue-order.php';

/**
 * Trabajador manual de cola - Soto Digital.
 *
 * Usa el transportador recibido como argumento.
 * No activa el envío real automáticamente.
 */

function guardarEstadoCola(
    string $archivo,
    array $registro
): void {
    $json = json_encode(
        $registro,
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $temporal = tempnam(
        dirname($archivo),
        '.queue-'
    );

    if ($temporal === false) {
        throw new RuntimeException(
            'No se pudo crear archivo temporal'
        );
    }

    try {
        chmod($temporal, 0600);

        if (file_put_contents($temporal, $json) !== strlen($json)) {
            throw new RuntimeException(
                'No se pudo escribir el estado'
            );
        }

        if (!rename($temporal, $archivo)) {
            throw new RuntimeException(
                'No se pudo actualizar la cola'
            );
        }
    } finally {
        if (is_file($temporal)) {
            unlink($temporal);
        }
    }
}


function procesarColaWhatsApp(
    callable $transportador,
    int $limite = 10,
    ?callable $generadorRespuesta = null,
    ?callable $transporteClaude = null
): array {
    $directorio = sotoQueueDirectory();

    // Evitar dos trabajadores simultáneos.
    $lock = fopen(
        $directorio . '/worker.lock',
        'c'
    );

    if ($lock === false) {
        throw new RuntimeException(
            'No se pudo abrir el bloqueo'
        );
    }

    $resumen = [
        'completados' => 0,
        'revision' => 0,
        'omitidos' => 0
    ];

    if (!flock($lock, LOCK_EX | LOCK_NB, $ocupado)) {
        fclose($lock);
        if ($ocupado) return $resumen + ['ocupado' => true];
        throw new RuntimeException('No se pudo adquirir el bloqueo');
    }

    try {
        // Seleccionar únicamente el primer mensaje no resuelto de cada cliente.
        $plan = planificarColaWhatsApp();
        $invalidos = (int)($plan['registros_invalidos'] ?? 0);
        $resumen['revision'] += $invalidos;
        if ($invalidos > 0) error_log('SOTO_AGENT_QUEUE: invalid_records=' . $invalidos);

        $archivos = $plan['elegibles'];

        // Orden determinista de la tanda.
        // El orden por cliente ya lo ha decidido
        // el planificador.
        sort($archivos, SORT_STRING);


        $procesados = 0;

        foreach ($archivos as $archivo) {
            if ($procesados >= $limite) {
                break;
            }

            $raw = file_get_contents($archivo);
            $registro = json_decode($raw ?: '', true);

            if (!is_array($registro)) {
                // No borrar ni reintentar un archivo
                // corrupto sin revisión.
                $resumen['revision']++;
                continue;
            }

            if (($registro['estado'] ?? '') !== 'pendiente') {
                $resumen['omitidos']++;
                continue;
            }

            $telefono = $registro['telefono'] ?? '';
            $messageId = $registro['message_id'] ?? '';
            $texto = $registro['texto'] ?? '';
            $ordenAmbiguo = isset($plan['orden_ambiguo'][$archivo]);

            $registro['estado'] = 'procesando';
            $registro['intentos'] =
                (int) ($registro['intentos'] ?? 0) + 1;

            guardarEstadoCola($archivo, $registro);
            $procesados++;

            try {

$resultado = procesarMensajeProtegido(
    $telefono,
    $messageId,
    function () use (
        $telefono,
        $messageId,
        $texto,
        $transportador,
        $generadorRespuesta,
        $transporteClaude,
        $registro,
        $ordenAmbiguo
    ): array {
        // 1. Obtener la respuesta comercial.
        try {
            $respuesta = $generadorRespuesta === null
                ? responderAlCliente($telefono, $texto, false, [
                    'message_id' => $messageId,
                    'timestamp_meta' => $registro['timestamp_meta'] ?? null,
                    'context_id' => $registro['context_id'] ?? null,
                    'orden_ambiguo' => $ordenAmbiguo,
                ], $transporteClaude)
                : $generadorRespuesta($telefono, $texto);
        } catch (RegistroSolicitudNoDisponible | AlmacenamientoPipelineNoDisponible | ExtraccionClaudeTemporal $e) {
            if ($generadorRespuesta !== null || $registro['intentos'] >= 3 ||
                file_exists(sotoJournalDir() . '/' . hash('sha256', $messageId) . '.json')) {
                throw $e;
            }
            return ['reintentar_antes_de_envio' => true];
        }

        if (!is_array($respuesta)) {
            throw new RuntimeException(
                'Respuesta del controlador inválida'
            );
        }

        if (($respuesta['estado'] ?? '') === 'sin_novedad') {
            guardarIntercambioConfirmado($telefono, $messageId, $texto, null);
            return ['ok' => true];
        }

        // 2. Registrar etapas y efectuar el envío.
        
$entrega = procesarEntregaConDiario(
    $messageId,
    $telefono,
    $respuesta,
    $transportador
);

// Solo aceptamos el intercambio si Meta ha
// confirmado la aceptación de la solicitud.
if (
    ($entrega['estado'] ?? '') !== 'aceptado'
) {
    throw new RuntimeException(
        'Entrega pendiente de revisión: ' .
        ($entrega['estado'] ?? 'desconocido')
    );
}

// Recuperar el texto exacto generado.
$textoAgente = $respuesta['respuesta'] ?? null;

if (
    !is_string($textoAgente) ||
    trim($textoAgente) === ''
) {
    throw new RuntimeException(
        'No existe respuesta para consolidar'
    );
}

// Guardar cliente + asistente en una sola
// operación de memoria, con protección
// frente a mensajes duplicados.
$resultadoMemoria = guardarIntercambioConfirmado(
    $telefono,
    $messageId,
    $texto,
    $textoAgente
);

if (!in_array(
    $resultadoMemoria,
    ['guardado', 'duplicado'],
    true
)) {
    throw new RuntimeException(
        'No se pudo consolidar la conversación'
    );
}

return ['ok' => true];

    }
);

                $estado = $resultado['estado'] ?? '';
                if ($estado === 'reintento_local') {
                    $registro['estado'] = 'pendiente';
                    $resumen['omitidos']++;
                } elseif ($estado === 'completado') {
                    $registro['estado'] = 'completado';
                    $resumen['completados']++;
                } else {
                    $registro['estado'] = 'revision';
                    $resumen['revision']++;
                }

            } catch (Throwable $e) {
                $registro['estado'] = 'revision';
                $resumen['revision']++;
                error_log('SOTO_AGENT_QUEUE: item_review=' . get_class($e));
            }

            $registro['actualizado_en'] = gmdate('c');

            guardarEstadoCola($archivo, $registro);
        }

        return $resumen;

    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/lead-pipeline.php';

const SOTO_LEAD_PRIVACIDAD = 'https://soto-digital.com/privacidad.php';

final class RegistroSolicitudNoDisponible extends RuntimeException
{
}

function respuestaSolicitud(string $estado, string $mensaje): array
{
    return ['estado' => $estado, 'respuesta' => $mensaje, 'requiere_marcar_envio' => false];
}

function construirResumenLead(array $datos, bool $contactoEquipo = false): string
{
    $telefono = isset($datos['telefono_contacto'])
        ? "\nTeléfono de contacto: {$datos['telefono_contacto']}" : '';
    $empresa = empty($datos['negocio']) ? '' : "\nEmpresa: {$datos['negocio']}";
    $contexto = '';
    foreach (['actividad' => 'Actividad', 'ubicacion' => 'Ubicación', 'sitio_web' => 'Web actual', 'servicio' => 'Servicio solicitado',
        'objetivo' => 'Objetivo'] as $campo => $etiqueta) {
        if (isset($datos[$campo])) $contexto .= "\n{$etiqueta}: {$datos[$campo]}";
    }
    $gestion = $contactoEquipo ? 'responder a tu consulta' : 'gestionar tu propuesta';
    $finalidad = $contactoEquipo ? 'responder a esta consulta' : 'gestionar esta propuesta';
    $nombre = trim($datos['nombre'] . ' ' . (($datos['apellidos'] ?? '') === 'Sin apellidos' ? '' : ($datos['apellidos'] ?? '')));
    return "Revisa los datos de tu solicitud:\n\n" .
        "Nombre: {$nombre}{$empresa}\n" .
        "Correo: {$datos['email']}\nNecesidad: {$datos['necesidad']}{$contexto}{$telefono}\n\n" .
        "El equipo de Soto Digital utilizará estos datos para {$gestion} " .
        (isset($datos['telefono_contacto']) ? "y contactará contigo por correo o teléfono. La autorización se limita a esta solicitud.\n"
            : "y contactará contigo preferentemente por correo. La autorización se limita a esta solicitud.\n") .
        "Política de privacidad: " . SOTO_LEAD_PRIVACIDAD . "\n\n" .
        "¿Confirmas que los datos son correctos y autorizas que los usemos para {$finalidad}? " .
        "Si aceptas ambas cosas, responde «Sí». También puedes corregir un dato o cancelar.";
}

/** Una versión nueva invalida incluso un envío anterior con texto idéntico. */
function presentarResumenLead(array &$state, string $estado): array
{
    $resumen = construirResumenLead($state['datos'], !empty($state['contacto_equipo']));
    $state['fase'] = 'pendiente_confirmacion';
    $state['resumen_version'] = bin2hex(random_bytes(16));
    $state['resumen_hash'] = hash('sha256', $resumen);
    unset($state['envio'], $state['turno_intermedio']);
    return array_replace(respuestaSolicitud($estado, $resumen), [
        'requiere_marcar_envio' => true,
        'resumen_version' => $state['resumen_version'],
    ]);
}

/** Solo se invoca tras HTTP 2xx de Meta con identificador de salida válido. */
function marcarResumenAceptado(
    string $phone,
    string $resumen,
    bool $aceptadoPorMeta,
    ?string $version = null,
    ?string $metaId = null
): bool {
    if (!$aceptadoPorMeta || $version === null || $metaId === null ||
        !str_starts_with($metaId, 'wamid.') || strlen($metaId) < 8 || strlen($metaId) > 512) {
        return false;
    }

    return pipelineEstado($phone, static function (array $state) use ($resumen, $version, $metaId): array {
        if (($state['fase'] ?? '') !== 'pendiente_confirmacion' ||
            ($state['resumen_version'] ?? null) !== $version ||
            !hash_equals($state['resumen_hash'], hash('sha256', $resumen))) {
            return ['guardar' => false, 'resultado' => false];
        }

        $envio = $state['envio'] ?? null;
        $metaHash = hash('sha256', $metaId);
        if ($envio !== null) {
            return ['guardar' => false, 'resultado' => $envio['meta_hash'] === $metaHash];
        }

        $state['envio'] = ['meta_hash' => $metaHash, 'aceptado_en' => time()];
        return ['guardar' => true, 'estado' => $state, 'resultado' => true];
    });
}

function tipoConfirmacionLead(string $texto): ?string
{
    $texto = preg_replace('/[.!]$/u', '', mb_strtolower(trim($texto)));
    if (str_starts_with($texto, '¡')) {
        $texto = substr($texto, strlen('¡'));
    }
    if ($texto === mb_strtolower(SOTO_LEAD_CONFIRMACION)) {
        return 'comando';
    }
    if (in_array($texto, ['sí', 'si', 'correcto', 'confirmo', 'de acuerdo', 'sí, de acuerdo', 'sí, confirmo'], true)) {
        return 'afirmacion';
    }
    $expresa = '/^(?:sí,? )?confirmo(?: los datos| que los datos son correctos)? y autorizo' .
        '(?: el uso de mis datos| que uséis mis datos)?' .
        '(?: para (?:gestionar (?:mi|la|esta) propuesta|responder a (?:mi|la|esta) consulta))?$/u';
    if (preg_match($expresa, $texto)) {
        return 'expresa';
    }
    return null;
}

function evidenciaConfirmacionLead(array $state, array $mensaje, string $tipo, string $texto): ?array
{
    $envio = $state['envio'] ?? null;
    if ($envio === null) {
        return null;
    }
    $contexto = $mensaje['context_id'] ?? null;
    $id = $mensaje['message_id'] ?? null;
    $fecha = $mensaje['timestamp_meta'] ?? null;
    $citaResumen = is_string($contexto) && hash_equals($envio['meta_hash'], hash('sha256', $contexto));
    if (($contexto !== null && !$citaResumen) || (!$citaResumen && (!empty($state['turno_intermedio']) || !empty($mensaje['orden_ambiguo'])))) {
        return null;
    }
    // En WhatsApp el sello temporal tiene resolución de un segundo.
    if ($id !== null && (!$citaResumen || $fecha !== null) &&
        ((!is_string($fecha) || !ctype_digit($fecha)) ||
        (int) $fecha < $envio['aceptado_en'] + ($citaResumen ? 0 : 1) ||
        (int) $fecha > time() + 60)) {
        return null;
    }
    return [
        'version' => $state['resumen_version'],
        'resumen_hash' => $state['resumen_hash'],
        'politica' => SOTO_LEAD_PRIVACIDAD,
        'meta_salida_hash' => $envio['meta_hash'],
        'meta_aceptado_en' => gmdate('c', $envio['aceptado_en']),
        'meta_entrada_hash' => is_string($id) ? hash('sha256', $id) : null,
        'meta_entrada_en' => $fecha !== null ? gmdate('c', (int) $fecha) : null,
        'respuesta_hash' => hash('sha256', $texto),
        'tipo' => $tipo,
        'confirmado_en' => gmdate('c'),
    ];
}

/** Publicación recuperable. La evidencia se guarda en el pipeline antes de escribir el lead. */
function finalizarSolicitudLead(string $phone, ?string $mensajeHash, ?string $solicitudId): array
{
    return pipelineEstado($phone, static function (array $state) use ($phone, $mensajeHash, $solicitudId): array {
        if (!in_array($state['fase'] ?? '', ['confirmando', 'registrado'], true) ||
            !isset($state['solicitud_id'], $state['evidencia']) ||
            ($solicitudId !== null && $state['solicitud_id'] !== $solicitudId) ||
            ($mensajeHash !== null && ($state['ultimo_turno']['id'] ?? null) !== $mensajeHash)) {
            throw new RuntimeException('No hay una confirmación verificable');
        }
        if ($state['fase'] === 'registrado') {
            $lead = recuperarLeadSolicitud($phone, $state['solicitud_id'], $state['evidencia']);
        } else {
            $confirmacionCliente = ($state['confirmacion_cliente'] ?? false) === true;
            $validacion = validarLeadExtraido($state['datos'] + ['solicita_propuesta' => true], true, true, $confirmacionCliente);
            if (!$validacion['valido']) {
                throw new RuntimeException('El borrador confirmado no es válido');
            }
            $lead = guardarLead($phone, $state['datos'] + [
                'confirmado' => true,
                'consentimiento' => true,
                'evidencia' => $state['evidencia'],
                'enviar_confirmacion_cliente' => $confirmacionCliente,
            ], $state['solicitud_id']);
            $state['fase'] = 'registrado';
            $state['lead_id'] = $lead['id'];
            unset($state['datos'], $state['envio'], $state['turno_intermedio']);
            return [
                'guardar' => true,
                'estado' => $state,
                'resultado' => respuestaRegistroLead($lead['id'], !empty($state['contacto_equipo'])),
            ];
        }
        return ['guardar' => false, 'resultado' => respuestaRegistroLead($lead['id'], !empty($state['contacto_equipo']))];
    });
}

function respuestaRegistroLead(string $id, bool $contactoEquipo = false): array
{
    return respuestaSolicitud(
        'registrado',
        $contactoEquipo
            ? 'Gracias. Tu solicitud está registrada. El equipo de Soto Digital te escribirá para continuar la consulta.'
            : 'Gracias. Tu solicitud está registrada. El equipo de Soto Digital revisará tus necesidades ' .
                'para preparar la propuesta y contactará contigo preferentemente por correo.'
    ) + ['lead_id' => $id];
}

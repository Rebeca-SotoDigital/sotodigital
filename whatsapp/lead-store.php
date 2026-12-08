<?php
declare(strict_types=1);

/**
 * Almacenamiento de leads - Soto Digital
 * Versión inicial para pruebas locales.
 */

function camposContextoLead(): array
{
    return ['actividad' => 240, 'ubicacion' => 240, 'sitio_web' => 500, 'servicio' => 240, 'objetivo' => 240];
}

function leadDirectory(): string
{
    $directory = getenv('SOTO_LEADS_DIR');

    if (!$directory) {
        $directory = sys_get_temp_dir()
            . '/soto-digital-leads-dev';
    }

    if (!is_dir($directory)) {
        if (
            !mkdir($directory, 0700, true) &&
            !is_dir($directory)
        ) {
            throw new RuntimeException(
                'No se puede crear el directorio de leads'
            );
        }
    }

    if (!is_writable($directory)) {
        throw new RuntimeException(
            'El directorio no permite escritura'
        );
    }

    return $directory;
}

/**
 * Registra un lead confirmado por el cliente.
 *
 * No llamar a esta función únicamente porque
 * Claude detecte interés comercial.
 */

/**
 * Guarda un lead confirmado e impide duplicados.
 *
 * Las llamadas históricas sin solicitud conservan su identificador previo.
 * La escritura se hace mediante archivo temporal.
 */
function guardarLead(
    string $clienteId,
    array $datos,
    ?string $solicitudId = null
): array {
    if (!preg_match('/^[0-9]{8,16}$/', $clienteId)) {
        throw new InvalidArgumentException(
            'Identificador de cliente no válido'
        );
    }

    if (
        ($datos['confirmado'] ?? false) !== true ||
        ($datos['consentimiento'] ?? false) !== true
    ) {
        throw new InvalidArgumentException(
            'Falta confirmación o consentimiento'
        );
    }

    $nombre = trim((string) ($datos['nombre'] ?? ''));
    $negocio = trim((string) ($datos['negocio'] ?? ''));
    $email = trim((string) ($datos['email'] ?? ''));
    $necesidad = trim((string) ($datos['necesidad'] ?? ''));

    if (
        $nombre === '' ||
        $necesidad === '' ||
        mb_strlen($nombre) > 160 ||
        mb_strlen($negocio) > 200 ||
        mb_strlen($necesidad) > 2000 ||
        strlen($email) > 254 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        throw new InvalidArgumentException(
            'Datos comerciales no válidos'
        );
    }

    $campos = [
        'nombre' => $nombre,
        'negocio' => $negocio,
        'email' => $email,
        'necesidad' => $necesidad
    ];
    $apellidos = trim((string) ($datos['apellidos'] ?? ''));
    if ($apellidos !== '' && $apellidos !== 'Sin apellidos' && strlen($apellidos) <= 160) $campos['apellidos'] = $apellidos;
    if (($datos['enviar_confirmacion_cliente'] ?? false) === true) $campos['enviar_confirmacion_cliente'] = true;

    foreach (camposContextoLead() as $campo => $limite) {
        if (!array_key_exists($campo, $datos)) continue;
        $valor = $datos[$campo];
        if (!is_string($valor) || trim($valor) === '' || strlen($valor) > $limite) {
            throw new InvalidArgumentException('Datos de diagnóstico comercial no válidos');
        }
        $campos[$campo] = $valor;
    }

    $cliente = hash('sha256', $clienteId);
    $hash = $solicitudId === null ? $cliente : identificadorLeadSolicitud($clienteId, $solicitudId);
    $identidad = [];
    if ($solicitudId !== null) {
        if (!is_array($datos['evidencia'] ?? null)) {
            throw new InvalidArgumentException('Falta evidencia de consentimiento');
        }
        $identidad = ['cliente_id' => $cliente, 'solicitud_id' => $solicitudId, 'evidencia' => $datos['evidencia']];
    }
    if (isset($datos['telefono_contacto'])) {
        if (!is_string($datos['telefono_contacto']) ||
            !preg_match('/^\+[1-9][0-9]{7,14}$/D', $datos['telefono_contacto'])) {
            throw new InvalidArgumentException('Teléfono de contacto no válido');
        }
        $campos['telefono_contacto'] = $datos['telefono_contacto'];
    }
    $directory = leadDirectory();
    $path = $directory . '/' . $hash . '.json';
    $lockPath = $directory . '/' . $hash . '.lock';

    $oldUmask = umask(0077);

    try {
        $lock = fopen($lockPath, 'c');
    } finally {
        umask($oldUmask);
    }

    if ($lock === false) {
        throw new RuntimeException(
            'No se pudo abrir el bloqueo del lead'
        );
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException(
                'No se pudo bloquear el lead'
            );
        }

        // Comprobar si el lead ya existe.
        if (file_exists($path)) {
            $raw = file_get_contents($path);

            if ($raw === false || trim($raw) === '') {
                throw new RuntimeException(
                    'Lead existente vacío o ilegible'
                );
            }

            $previous = json_decode(
                $raw,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($previous) ||
                ($previous['id'] ?? null) !== $hash ||
                !is_string($previous['estado'] ?? null) ||
                $previous['estado'] === '' ||
                ($previous['confirmado'] ?? null) !== true ||
                ($previous['consentimiento'] ?? null) !== true
            ) {
                throw new RuntimeException(
                    'Lead existente inconsistente'
                );
            }

            // No reutilizar un lead con datos diferentes.
            foreach ($campos + $identidad as $campo => $valor) {
                if (
                    ($previous[$campo] ?? null) !== $valor
                ) {
                    throw new RuntimeException(
                        'Ya existe un lead con otros datos'
                    );
                }
            }

            // La confirmación repetida recupera
            // exactamente el registro anterior.
            return $previous;
        }

        $lead = array_merge(
            [
                'id' => $hash
            ],
            $campos,
            $identidad,
            [
                'estado' => 'pendiente',
                'canal' => 'whatsapp',
                'confirmado' => true,
                'consentimiento' => true,
                'creado_en' => $identidad['evidencia']['confirmado_en'] ?? gmdate('c')
            ]
        );

        $json = json_encode(
            $lead,
            JSON_UNESCAPED_UNICODE |
            JSON_PRETTY_PRINT |
            JSON_THROW_ON_ERROR
        );

        $temp = tempnam(
            $directory,
            '.lead-'
        );

        if ($temp === false) {
            throw new RuntimeException(
                'No se pudo crear el archivo temporal'
            );
        }

        try {
            if (!chmod($temp, 0600)) {
                throw new RuntimeException(
                    'No se pudieron proteger los permisos'
                );
            }

            $handle = fopen($temp, 'wb');

            if ($handle === false) {
                throw new RuntimeException(
                    'No se pudo abrir el archivo temporal'
                );
            }

            try {
                $length = strlen($json);
                $written = 0;

                while ($written < $length) {
                    $n = fwrite(
                        $handle,
                        substr($json, $written)
                    );

                    if ($n === false || $n === 0) {
                        throw new RuntimeException(
                            'Escritura incompleta del lead'
                        );
                    }

                    $written += $n;
                }

                if (!fflush($handle)) {
                    throw new RuntimeException(
                        'No se pudo vaciar el búfer'
                    );
                }

                if (
                    function_exists('fsync') &&
                    !fsync($handle)
                ) {
                    throw new RuntimeException(
                        'No se pudo sincronizar el lead'
                    );
                }

            } finally {
                fclose($handle);
            }

            if (file_get_contents($temp) !== $json) {
                throw new RuntimeException(
                    'Verificación del lead fallida'
                );
            }

            if (!rename($temp, $path)) {
                throw new RuntimeException(
                    'No se pudo publicar el lead'
                );
            }

        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }

        return $lead;

    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}


function identificadorLeadSolicitud(string $phone, string $solicitudId): string
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $solicitudId)) {
        throw new InvalidArgumentException('Identificador de solicitud no válido');
    }
    return hash('sha256', hash('sha256', $phone) . ':' . $solicitudId);
}

function recuperarLeadSolicitud(string $phone, string $solicitudId, array $evidencia): array
{
    $id = identificadorLeadSolicitud($phone, $solicitudId);
    $path = leadDirectory() . '/' . $id . '.json';
    $raw = is_file($path) ? file_get_contents($path) : false;
    $lead = $raw === false ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($lead) || ($lead['id'] ?? null) !== $id ||
        ($lead['cliente_id'] ?? null) !== hash('sha256', $phone) ||
        ($lead['solicitud_id'] ?? null) !== $solicitudId ||
        ($lead['evidencia'] ?? null) !== $evidencia ||
        ($lead['confirmado'] ?? null) !== true || ($lead['consentimiento'] ?? null) !== true) {
        throw new RuntimeException('El lead confirmado no está disponible');
    }
    return $lead;
}

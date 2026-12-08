<?php
declare(strict_types=1);

require_once __DIR__ . '/conversation-store.php';
require_once __DIR__ . '/lead-confirmation.php';

/** El texto que se envía al cliente se construye en el backend. */
function responderAlCliente(
    string $phone,
    string $texto,
    bool $guardarHistorial = true,
    array $mensaje = [],
    ?callable $transporteClaude = null
): array {
    $texto = trim($texto);
    $limite = $aviso = null;
    if ($texto === '' || mb_strlen($texto) > 2000) {
        // También interrumpe la ventana de consentimiento si había un resumen.
        $limite = $texto === '' ? 'vacio' : 'demasiado_largo';
        $aviso = $texto === '' ? '' : '¿Puedes enviarme un mensaje más corto?';
    }

    $historial = cargarConversacion($phone);
    $id = isset($mensaje['message_id']) ? hash('sha256', $mensaje['message_id']) : null;
    $resultado = pipelineEstado($phone, static function (array $state) use (
        $texto, $mensaje, $id, $historial, $transporteClaude, $limite, $aviso
    ): array {
        if (($state['version'] ?? null) !== 2) {
            $state = [];
        }
        $original = $state;
        if ($id !== null && ($state['ultimo_turno']['id'] ?? null) === $id) {
            return ['guardar' => false, 'resultado' => $state['ultimo_turno']['resultado']];
        }
        if (($state['fase'] ?? '') === 'confirmando') {
            if (($state['evidencia']['meta_entrada_hash'] ?? null) !== $id) {
                throw new RuntimeException('Confirmación anterior pendiente de recuperación');
            }
            return ['guardar' => false, 'resultado' => respuestaSolicitud('confirmando', '') + ['solicitud_id' => $state['solicitud_id']]];
        }

        $resultado = isset($limite)
            ? respuestaSolicitud($limite, $aviso)
            : avanzarSolicitudComercial($state, $texto, $mensaje, $historial, $transporteClaude);
        if (isset($limite) && isset($state['fase'])) {
            $state['turno_intermedio'] = true;
        }

        if ($state === $original && $state === []) {
            return ['guardar' => false, 'resultado' => $resultado];
        }
        $state['version'] = 2;
        if ($resultado['estado'] === 'confirmando') {
            $resultado['solicitud_id'] = $state['solicitud_id'];
        }
        if ($id !== null) {
            // El guard y la cola conservan la deduplicación de los turnos anteriores.
            // Para los resúmenes se reconstruye el texto a partir de los datos.
            $replay = $resultado;
            if ($replay['requiere_marcar_envio']) {
                unset($replay['respuesta']);
            }
            $state['ultimo_turno'] = ['id' => $id, 'resultado' => $replay];
        } else {
            unset($state['ultimo_turno']);
        }
        return ['guardar' => $state !== $original, 'estado' => $state, 'resultado' => $resultado];
    });

    if ($resultado['requiere_marcar_envio'] && !isset($resultado['respuesta'])) {
        $resultado['respuesta'] = pipelineEstado($phone, static function (array $state) use ($resultado): array {
            if (($state['resumen_version'] ?? null) !== $resultado['resumen_version'] || !isset($state['datos'])) {
                throw new RuntimeException('El resumen pendiente ha cambiado');
            }
            return ['guardar' => false, 'resultado' => construirResumenLead($state['datos'])];
        });
    }
    if ($resultado['estado'] === 'confirmando') {
        try {
            $resultado = finalizarSolicitudLead($phone, $id, $resultado['solicitud_id'] ?? null);
        } catch (RuntimeException | JsonException $e) {
            throw new RegistroSolicitudNoDisponible('Registro de solicitud no disponible', 0, $e);
        }
    }

    if ($guardarHistorial && $resultado['respuesta'] !== '') {
        guardarTurno($phone, 'user', $texto);
        guardarTurno($phone, 'assistant', $resultado['respuesta']);
    }
    return $resultado;
}

function preguntaPendienteSolicitud(array &$state): ?array
{
    $preguntas = [
        'negocio' => '¿Cómo se llama tu negocio? Si aún no tiene nombre, puedes decir «sin nombre».',
        'actividad' => '¿A qué se dedica tu negocio?',
        'sitio_web' => '¿Tienes página web? Si tienes, dime la dirección. Si no, dime «no tengo web».',
        'servicio' => '¿Qué servicio necesitas: web, publicidad, redes, SEO u otro? Si aún no lo tienes claro, dime «necesito orientación».',
        'objetivo' => '¿Qué quieres conseguir principalmente: más visibilidad, más contactos, ventas, reservas u otro objetivo?',
        'necesidad' => '¿Qué problema concreto te gustaría resolver con la propuesta?',
        'nombre' => '¿Cuál es tu nombre para preparar la solicitud?',
        'email' => '¿A qué correo podemos enviarte la propuesta?',
    ];
    foreach ($preguntas as $campo => $pregunta) {
        if (!isset($state['datos'][$campo])) {
            $state['campo_preguntado'] = $campo;
            return respuestaSolicitud('incompleto', $pregunta);
        }
    }
    unset($state['campo_preguntado']);
    return null;
}

function completarDiagnosticoPendiente(array &$state): ?array
{
    $pregunta = preguntaPendienteSolicitud($state);
    if ($pregunta !== null) {
        $state['fase'] = 'captando';
        unset($state['envio'], $state['resumen_hash'], $state['resumen_version'], $state['turno_intermedio']);
    }
    return $pregunta;
}

function avanzarSolicitudComercial(
    array &$state,
    string $texto,
    array $mensaje,
    array $historial,
    ?callable $transporteClaude
): array {
    $fase = $state['fase'] ?? '';
    if (in_array($fase, ['captando', 'pendiente_confirmacion'], true) &&
        time() - ($state['creado_en'] ?? 0) >= SOTO_LEAD_TTL) {
        $state = ['fase' => 'caducado'];
        $fase = 'caducado';
    }

    $fecha = $mensaje['timestamp_meta'] ?? null;
    $fechaMeta = is_string($fecha) && ctype_digit($fecha) ? (int) $fecha : null;
    $inicioMeta = $state['iniciado_meta_en'] ?? null;
    if ($fase === 'registrado' && isset($state['evidencia']['meta_entrada_en'])) {
        $inicioMeta = strtotime($state['evidencia']['meta_entrada_en']);
    }
    if ($fechaMeta !== null && $inicioMeta && $fechaMeta < $inicioMeta) {
        $state['turno_intermedio'] = true;
        return respuestaSolicitud('turno_antiguo',
            'Ese mensaje corresponde a un turno anterior. Si quieres cambiar algo, indícamelo de nuevo.');
    }

    $pendiente = $fase === 'pendiente_confirmacion';
    $activo = $pendiente || $fase === 'captando';
    $confirmacion = tipoConfirmacionLead($texto);
    if ($fase === 'captando' && ($state['campo_preguntado'] ?? '') === 'sitio_web' &&
        preg_match('/^(?:sí|si|tengo)[.!]?$/iu', $texto)) {
        return respuestaSolicitud('incompleto', '¿Cuál es la dirección de tu web?');
    }
    if ($confirmacion !== null) {
        if ($pendiente) {
            if ($pregunta = completarDiagnosticoPendiente($state)) return $pregunta;
            $evidencia = evidenciaConfirmacionLead($state, $mensaje, $confirmacion, $texto);
            if ($evidencia !== null) {
                $state['fase'] = 'confirmando';
                $state['evidencia'] = $evidencia;
                return respuestaSolicitud('confirmando', '');
            }
            $state['turno_intermedio'] = true;
            return respuestaSolicitud('envio_no_confirmado',
                'Para dar tu autorización, responde al último resumen de tu solicitud. Si necesitas verlo de nuevo, pídemelo.');
        }
        if ($fase === 'registrado' &&
            (empty($state['turno_intermedio']) || $confirmacion === 'comando') &&
            (!isset($mensaje['context_id']) ||
                hash('sha256', $mensaje['context_id']) === $state['evidencia']['meta_salida_hash'])) {
            return respuestaSolicitud('confirmando', '');
        }
        return respuestaSolicitud($fase === 'caducado' ? 'caducado' : 'sin_confirmacion',
            $fase === 'caducado' ? 'La solicitud ha caducado. Si quieres retomarla, puedes pedir una propuesta nueva.'
                : 'Entendido. Si quieres una propuesta personalizada, cuéntame qué necesitas.');
    }

    $comando = mb_strtolower($texto);
    $correccion = preg_match('/^corregir (nombre|negocio|email|necesidad):\s*(.+)$/ui', $texto, $partes);
    $cancelacion = preg_match('/^(?:cancelar propuesta|cancela (?:mi|la) (?:propuesta|solicitud)|(?:quiero|prefiero) cancelar(?: (?:mi|la) (?:propuesta|solicitud))?)[.!]?$/u', $comando);
    $solicitar = $comando === 'solicitar propuesta';
    $reenviar = preg_match('/^(?:puedes |me puedes )?(?:reenviar|mostrar|revisar|ver|envíame|reenvíame) (?:de nuevo )?(?:el|mi) resumen[?.!]*$/u', $comando);

    if ($cancelacion && !$activo) {
        if ($fase === 'registrado') {
            $state['turno_intermedio'] = true;
        }
        return respuestaSolicitud('sin_borrador', 'No hay una solicitud pendiente que pueda cancelar.');
    }
    if ($pendiente && ($reenviar || $solicitar)) {
        if ($pregunta = completarDiagnosticoPendiente($state)) return $pregunta;
        return presentarResumenLead($state, 'pendiente_confirmacion');
    }

    if ($correccion || $cancelacion || $solicitar) {
        $analisis = ['intencion' => $correccion ? 'corregir' : ($cancelacion ? 'cancelar' : 'propuesta')];
        if ($correccion) {
            $analisis[mb_strtolower($partes[1])] = trim($partes[2]);
        }
    } elseif ($fase === 'captando' && ($state['campo_preguntado'] ?? '') === 'sitio_web' &&
        preg_match('/^(?:no|no tengo (?:página )?web|sin web|aún no)[.!]?$/iu', $texto)) {
        $analisis = ['intencion' => 'datos', 'sitio_web' => 'Sin web'];
    } elseif ($fase === 'captando' && ($state['campo_preguntado'] ?? '') === 'sitio_web' &&
        preg_match('~^(?:https?://)?[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:/\S*)?$~iD', $texto)) {
        $analisis = ['intencion' => 'datos', 'sitio_web' => $texto];
    } else {
        $analisis = extraerLead(
            [...array_slice($historial, -4), ['role' => 'user', 'content' => $texto]],
            $transporteClaude,
            $activo ? $state['datos'] : []
        );
    }
    $intencion = $analisis['intencion'];
    // A standalone email answers the contact question even if classified as general text.
    if ($fase === 'captando' && !isset($state['datos']['email']) &&
        in_array($intencion, ['informacion', 'datos'], true) && filter_var($texto, FILTER_VALIDATE_EMAIL)) {
        $analisis['email'] = $texto;
        $intencion = 'datos';
    }
    if ($pendiente && $intencion === 'resumen') {
        if ($pregunta = completarDiagnosticoPendiente($state)) return $pregunta;
        return presentarResumenLead($state, 'pendiente_confirmacion');
    }
    if ($activo && $intencion === 'cancelar') {
        $state = ['fase' => 'cancelado'];
        return respuestaSolicitud('cancelado', 'He cancelado esta solicitud.');
    }
    if (!$activo && $intencion === 'propuesta') {
        $state = ['fase' => 'captando', 'creado_en' => time(), 'iniciado_meta_en' => $fechaMeta, 'datos' => []];
        $activo = true;
    }
    if (!$activo || !in_array($intencion, ['propuesta', 'datos', 'corregir'], true)) {
        if ($fase === 'registrado' || $pendiente) {
            $state['turno_intermedio'] = true;
        }
        return respuestaInformativaSoto($analisis['tema'] ?? 'general', $texto, $historial);
    }

    $datos = $state['datos'];
    if ($intencion === 'corregir' && ($analisis['quitar_telefono'] ?? false)) {
        unset($datos['telefono_contacto']);
    }
    $invalidos = [];
    foreach (['nombre' => 160, 'negocio' => 200, 'email' => 254, 'necesidad' => 2000,
        'telefono_contacto' => 16] + camposContextoLead() as $campo => $limite) {
        $valor = $analisis[$campo] ?? '';
        if ($valor === '' || ($pendiente && $intencion !== 'corregir' && $campo !== 'telefono_contacto')) {
            continue;
        }
        $valor = trim(preg_replace('/[\s\p{C}]+/u', ' ', $valor));
        $valido = $valor !== '' && strlen($valor) <= $limite && match ($campo) {
            'email' => filter_var($valor, FILTER_VALIDATE_EMAIL) !== false,
            'telefono_contacto' => preg_match('/^\+[1-9][0-9]{7,14}$/D', $valor) === 1,
            default => true,
        };
        if ($valido) {
            $datos[$campo] = $valor;
        } else {
            $invalidos[] = $campo;
        }
    }

    if ($pendiente && $intencion === 'corregir' && ($datos === $state['datos'] || $invalidos !== [])) {
        $state['turno_intermedio'] = true;
        return respuestaSolicitud('correccion_invalida', '¿Qué dato quieres cambiar y cuál es el valor correcto?');
    }

    $state['datos'] = $datos;
    if ($pregunta = completarDiagnosticoPendiente($state)) return $pregunta;

    if ($pendiente && hash('sha256', construirResumenLead($datos)) === $state['resumen_hash']) {
        $state['turno_intermedio'] = true;
        return respuestaSolicitud('esperando_confirmacion',
            'Tu solicitud sigue pendiente. Puedes pedirme que reenvíe el resumen para confirmar o cambiar los datos.');
    }
    $state['solicitud_id'] ??= bin2hex(random_bytes(16));
    if (!$pendiente) {
        $state['creado_en'] = time();
    }
    return presentarResumenLead($state, $pendiente ? 'corregido' : 'pendiente_confirmacion');
}

function respuestaInformativaSoto(string $tema, string $texto = '', array $historial = []): array
{
    // Do not open a proposal from an informational exchange. Use the goal
    // already given to choose the next question instead of repeating the first.
    $recordatorio = preg_match('/^(?:ya (?:te )?lo (?:he dicho|dije)|ya te dije)[.!]*$/iu', $texto) === 1;
    if ($recordatorio) {
        foreach (array_reverse(array_slice($historial, -8)) as $turno) {
            if (($turno['role'] ?? '') === 'user' && objetivoInformativoSoto($turno['content'] ?? '') !== null) {
                $texto = $turno['content'];
                break;
            }
        }
    }

    $objetivo = objetivoInformativoSoto($texto);
    if ($objetivo !== null) {
        [$reconocimiento, $pregunta] = $objetivo;
        $inicio = $recordatorio ? 'Gracias, ya me dijiste que quieres ' : 'Entendido, quieres ';
        return respuestaSolicitud('respuesta_informativa', $inicio . $reconocimiento . '. ' . $pregunta);
    }

    $respuesta = match ($tema) {
        'web' => 'Diseñamos webs corporativas y páginas para captar clientes. ¿Qué te gustaría que hicieran los visitantes al llegar a tu web?',
        'marca' => 'Trabajamos la identidad visual y los materiales de marca. ¿Estás creando una marca desde cero o renovando una existente?',
        'redes' => 'Gestionamos redes sociales con planificación de contenido y seguimiento. ¿En qué canal quieres mejorar tu presencia?',
        'publicidad' => 'Gestionamos campañas de publicidad digital. ¿Buscas más visibilidad, contactos o ventas?',
        'automatizacion' => 'Ayudamos a automatizar tareas repetitivas de marketing y atención al cliente. ¿Qué proceso te gustaría simplificar?',
        'precio' => 'El presupuesto depende del alcance y los objetivos. Si quieres una valoración personalizada, cuéntame qué necesitas.',
        'seguimiento' => 'Para consultar el estado de una propuesta, puedes responder al correo del equipo si ya lo has recibido.',
        'contacto' => 'El equipo prepara las propuestas y las presenta preferentemente por correo. Si hace falta comentarla juntos, se puede valorar una videollamada.',
        'saludo' => '¡Hola! Soy el asistente de Soto Digital. ¿En qué podemos ayudarte?',
        'agradecimiento' => 'Gracias a ti por contactar con Soto Digital.',
        default => 'En Soto Digital podemos ayudarte con tu web, marca, redes, publicidad digital y automatización. ¿Qué necesitas para tu negocio?',
    };
    return respuestaSolicitud('respuesta_claude', $respuesta);
}

function objetivoInformativoSoto(string $texto): ?array
{
    if (preg_match('/\bgoogle\b/iu', $texto) &&
        preg_match('/primer(?:os|as)?|resultados|aparec|posicion|b[uú]squed|buscar|busque|anuncios|publicidad de pago/iu', $texto)) {
        if (preg_match('/llam|tel[eé]fono|citas?|reservas?/iu', $texto)) {
            return ['que te encuentren en Google y te llamen para pedir cita',
                '¿Puedes pasarme la dirección de tu web o el enlace a tu ficha de Google? Si todavía no tienes ninguna, dímelo.'];
        }
        return ['que te encuentren en Google',
            '¿Qué quieres conseguir con más visibilidad: llamadas, citas, visitas al negocio o ventas?'];
    }
    if (preg_match('/(?:aumentar|mejorar|incrementar|subir|tener|conseguir)\s+(?:(?:mis|nuestras|las|más)\s+)*ventas|\bvender más\b/iu', $texto)) {
        return ['aumentar las ventas', '¿Qué vendes y cómo te compran ahora: en tienda, por la web o por WhatsApp?'];
    }
    return null;
}

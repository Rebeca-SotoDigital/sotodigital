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
        $resultado = evitarRepeticionSoto($state, $resultado, $historial, $mensaje);
        if ($resultado['estado'] === 'sin_novedad') {
            // Una pregunta que no se envió no cambia cómo se interpreta el siguiente mensaje.
            $campoMostrado = $original['campo_preguntado'] ?? null;
            if ($campoMostrado !== null && !isset($state['datos'][$campoMostrado])) {
                $state['campo_preguntado'] = $campoMostrado;
            } else {
                unset($state['campo_preguntado']);
            }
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
            return ['guardar' => false, 'resultado' => construirResumenLead($state['datos'], !empty($state['contacto_equipo']))];
        });
    }
    if ($resultado['estado'] === 'confirmando') {
        try {
            $resultado = finalizarSolicitudLead($phone, $id, $resultado['solicitud_id'] ?? null);
        } catch (RuntimeException | JsonException $e) {
            throw new RegistroSolicitudNoDisponible('Registro de solicitud no disponible', 0, $e);
        }
    }

    if ($guardarHistorial && ($resultado['respuesta'] !== '' || $resultado['estado'] === 'sin_novedad')) {
        guardarTurno($phone, 'user', $texto);
        if ($resultado['respuesta'] !== '') guardarTurno($phone, 'assistant', $resultado['respuesta']);
    }
    return $resultado;
}

function preguntaPendienteSolicitud(array &$state, array $recientes = []): ?array
{
    $datos = $state['datos'] ?? [];
    $diagnostico = [
        'negocio' => '¿Cómo se llama tu negocio? Si aún no tiene nombre, puedes decir «sin nombre».',
        'actividad' => '¿A qué se dedica tu negocio?',
        'sitio_web' => '¿Tienes página web? Si tienes, dime la dirección. Si no, dime «no tengo web».',
        'servicio' => '¿Qué servicio necesitas: web, publicidad, redes, SEO u otro? Si aún no lo tienes claro, dime «necesito orientación».',
        'objetivo' => '¿Qué quieres conseguir principalmente: más visibilidad, más contactos, ventas, reservas u otro objetivo?',
        'necesidad' => '¿Qué problema concreto te gustaría resolver con la propuesta?',
    ];
    if (!empty($state['contacto_equipo'])) {
        $diagnostico['necesidad'] = '¿Qué te está costando ahora mismo o qué te gustaría que revisáramos primero?';
        $contacto = [
            'nombre' => isset($datos['email']) ? '¿A nombre de quién dejamos la consulta?'
                : 'Con esto el equipo ya puede revisar tu consulta. ¿Me dejas tu nombre y un correo de contacto?',
            'email' => '¿En qué correo puede escribirte el equipo?',
        ];
    } else {
        $contacto = [
            'nombre' => '¿Cuál es tu nombre para preparar la solicitud?',
            'email' => '¿A qué correo podemos enviarte la propuesta?',
        ];
    }
    $contacto = ['nombre' => $contacto['nombre'], 'apellidos' => '¿Cuáles son tus apellidos? Si prefieres omitirlos, puedes decir «sin apellidos».'] + $contacto;
    $contacto['telefono_contacto'] = '¿Cuál es tu número de teléfono de contacto? Si es de fuera de España, incluye el prefijo internacional.';
    if (!empty($state['valoracion_guiada'])) {
        $diagnostico['negocio'] = isset($datos['nombre']) ? '¿Cómo se llama tu negocio?'
            : 'Para preparar la valoración y responderte por correo, ¿me dices tu nombre y el de tu negocio?';
        $contacto['nombre'] = '¿Cuál es tu nombre para preparar la valoración?';
    }
    $faltantes = array_diff_key($diagnostico, $datos);
    if (!$faltantes) $faltantes = array_slice(array_diff_key($contacto, $datos), 0, 1, true);
    if (!$faltantes) {
        unset($state['campo_preguntado']);
        return null;
    }

    foreach ($faltantes as $campo => $pregunta) {
        if (!in_array(mb_strtolower($pregunta), $recientes, true)) {
            $state['campo_preguntado'] = $campo;
            return respuestaSolicitud('incompleto', $pregunta);
        }
    }

    $alternativas = [
        'negocio' => '¿Con qué nombre conocen tus clientes a tu negocio?',
        'actividad' => '¿Qué vendes o qué servicios ofreces?',
        'sitio_web' => '¿Dónde pueden encontrar tu negocio en internet? Si aún no tienes web, dímelo.',
        'servicio' => '¿Tienes algún servicio en mente o quieres que te orientemos sobre cuál te encaja?',
        'objetivo' => 'Si esto sale bien, ¿qué te gustaría que mejorase en tu negocio?',
        'necesidad' => '¿Qué dificultad te gustaría que resolviéramos primero?',
        'nombre' => 'Empecemos por tu nombre. ¿Cómo te llamas?',
        'email' => '¿Qué dirección de correo prefieres que usemos para responderte?',
        'apellidos' => '¿Qué apellidos quieres que figuren en la solicitud?',
        'telefono_contacto' => '¿A qué teléfono puede llamarte el equipo para continuar esta solicitud?',
    ];
    foreach ($faltantes as $campo => $pregunta) {
        $alternativa = $alternativas[$campo];
        if (!in_array(mb_strtolower($alternativa), $recientes, true)) {
            $state['campo_preguntado'] = $campo;
            return respuestaSolicitud('incompleto', $alternativa);
        }
    }

    if (array_keys($faltantes) === ['servicio']) {
        $state['datos']['servicio'] = 'Por definir con el equipo';
        return preguntaPendienteSolicitud($state, $recientes);
    }
    return respuestaSolicitud('sin_novedad', '');
}

function evitarRepeticionSoto(array &$state, array $resultado, array $historial, array $mensaje): array
{
    if (!in_array($resultado['estado'], ['respuesta_claude', 'respuesta_informativa', 'incompleto'], true) ||
        in_array($resultado['tema'] ?? '', ['saludo', 'agradecimiento'], true)) {
        return $resultado;
    }

    $normalizar = static fn(string $texto): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto));
    $recientes = [];
    foreach ($historial as $turno) {
        if (($turno['role'] ?? '') === 'assistant') $recientes[] = $normalizar($turno['content'] ?? '');
    }
    if (!in_array($normalizar($resultado['respuesta']), $recientes, true)) return $resultado;

    $fase = $state['fase'] ?? '';
    if ($fase === 'pendiente_confirmacion') {
        if ($pregunta = completarDiagnosticoPendiente($state, $recientes)) return $pregunta;
        $aviso = 'Ya tengo tus datos. Si quieres que el equipo te escriba, puedes autorizarlo respondiendo al resumen que te envié.';
        return in_array($normalizar($aviso), $recientes, true) ? respuestaSolicitud('sin_novedad', '')
            : respuestaSolicitud('esperando_confirmacion', $aviso);
    }
    if (!empty($state['contacto_equipo']) && $fase === 'captando') {
        return preguntaPendienteSolicitud($state, $recientes) ?? $resultado;
    }
    if (($state['contacto_rechazado_en'] ?? 0) > time() - SOTO_LEAD_TTL) {
        $aviso = 'Puedo seguir por aquí. Si me cuentas qué parte te genera dudas, la vemos paso a paso.';
        return in_array($normalizar($aviso), $recientes, true) ? respuestaSolicitud('sin_novedad', '')
            : respuestaSolicitud('respuesta_informativa', $aviso);
    }

    $orientacion = $state['orientacion_ventas'] ?? [];
    $contexto = $state['diagnostico_informativo'] ?? [];
    $datos = $state['datos'] ?? [];
    if (($contexto['actualizada_en'] ?? 0) > time() - SOTO_LEAD_TTL) $datos += $contexto['datos'];
    if (($orientacion['actualizada_en'] ?? 0) > time() - SOTO_LEAD_TTL) {
        $datos['objetivo'] ??= 'Aumentar las ventas';
        foreach (['producto' => 'actividad', 'sitio_web' => 'sitio_web'] as $origen => $campo) {
            if (isset($orientacion[$origen])) $datos[$campo] ??= $orientacion[$origen];
        }
    }
    $fecha = $mensaje['timestamp_meta'] ?? null;
    $state = [
        'fase' => 'captando', 'contacto_equipo' => true, 'creado_en' => time(),
        'iniciado_meta_en' => is_string($fecha) && ctype_digit($fecha) ? (int) $fecha : null,
        'datos' => $datos, 'orientacion_ventas' => $orientacion,
    ];

    if ($pregunta = preguntaPendienteSolicitud($state, $recientes)) return $pregunta;
    $state['solicitud_id'] = bin2hex(random_bytes(16));
    return presentarResumenLead($state, 'pendiente_confirmacion');
}

function completarDiagnosticoPendiente(array &$state, array $recientes = []): ?array
{
    $pregunta = preguntaPendienteSolicitud($state, $recientes);
    if ($pregunta !== null) {
        $state['fase'] = 'captando';
        unset($state['envio'], $state['resumen_hash'], $state['resumen_version'], $state['turno_intermedio']);
    }
    return $pregunta;
}

function validarDatosTurnoSoto(array $analisis, array $limites): array
{
    $validos = $invalidos = [];
    foreach ($limites as $campo => $limite) {
        $valor = $analisis[$campo] ?? '';
        if ($valor === '') continue;
        $valor = trim(preg_replace('/[\s\p{C}]+/u', ' ', $valor));
        if ($campo === 'telefono_contacto') $valor = normalizarTelefonoLead($valor);
        $valido = $valor !== '' && strlen($valor) <= $limite && match ($campo) {
            'email' => filter_var($valor, FILTER_VALIDATE_EMAIL) !== false,
            'telefono_contacto' => preg_match('/^\+[1-9][0-9]{7,14}$/D', $valor) === 1,
            default => true,
        };
        if ($valido) $validos[$campo] = $valor;
        else $invalidos[] = $campo;
    }
    return [$validos, $invalidos];
}

function acumularUbicacionSoto(array $nuevos, array $anteriores): array
{
    if (!isset($nuevos['ubicacion'], $anteriores['ubicacion'])) return $nuevos;
    $anterior = mb_strtolower($anteriores['ubicacion']);
    $nuevo = mb_strtolower($nuevos['ubicacion']);
    if (str_contains($nuevo, $anterior)) return $nuevos;
    $ubicacion = str_contains($anterior, $nuevo) ? $anteriores['ubicacion']
        : rtrim($anteriores['ubicacion'], ' .,;') . ', ' . $nuevos['ubicacion'];
    $nuevos['ubicacion'] = strlen($ubicacion) <= camposContextoLead()['ubicacion'] ? $ubicacion : $anteriores['ubicacion'];
    return $nuevos;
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
    $contactoEquipo = $activo && !empty($state['contacto_equipo']);
    $campoPreguntado = $state['campo_preguntado'] ?? '';
    $asesoramiento = preg_match('/^(?:quiero|necesito|busco) (?:asesoramiento|asesor[ií]a)[.!?]*$/iu', $texto) === 1;
    $diagnostico = $state['diagnostico_informativo'] ?? [];
    $datosPrevios = ($diagnostico['actualizada_en'] ?? 0) > time() - SOTO_LEAD_TTL ? $diagnostico['datos'] : [];
    $ultimaRespuesta = '';
    if (!$activo) {
        foreach (array_reverse($historial) as $turno) {
            if (($turno['role'] ?? '') === 'assistant') {
                $ultimaRespuesta = $turno['content'];
                break;
            }
        }
    }
    $oferta = $state['oferta_valoracion'] ?? [];
    $ofertaAnterior = !$activo && isset($datosPrevios['objetivo']) && ($oferta['enviada_en'] ?? 0) > time() - SOTO_LEAD_TTL &&
        ($fechaMeta === null || $fechaMeta >= $oferta['enviada_en']) &&
        ($oferta['respuesta_hash'] ?? '') === hash('sha256', $ultimaRespuesta);
    $aceptaValoracion = $ofertaAnterior &&
        preg_match('/^(?:s[ií](?:,? (?:por favor|me interesa|adelante))?|me interesa(?: la valoraci[oó]n)?|adelante)[.!]*$/iu', $texto);
    if ($ofertaAnterior && preg_match('/^(?:no(?:,? gracias)?|prefiero seguir por aqu[ií])[.!]*$/iu', $texto)) {
        unset($state['oferta_valoracion']);
        $state['contacto_rechazado_en'] = time();
        return respuestaSolicitud('respuesta_informativa', 'De acuerdo. Si te interesa alguna de las ideas, podemos comentarla por aquí.');
    }
    if ($contactoEquipo && ($state['datos']['necesidad'] ?? '') === 'Orientación a partir de la consulta de WhatsApp.') {
        unset($state['datos']['necesidad']);
    }
    if ($contactoEquipo && (preg_match('/^(?:no,? gracias|cancelar|prefiero seguir por aqu[ií]|sigamos por aqu[ií])[.!]?$/iu', $texto) ||
        (($pendiente || in_array($campoPreguntado, ['nombre', 'apellidos', 'email', 'telefono_contacto'], true)) && preg_match('/^no[.!]?$/iu', $texto)))) {
        $state = [
            'fase' => 'cancelado', 'contacto_rechazado_en' => time(),
            'orientacion_ventas' => $state['orientacion_ventas'] ?? [],
        ];
        return respuestaSolicitud('cancelado', 'De acuerdo, seguimos por aquí.');
    }
    $confirmacion = tipoConfirmacionLead($texto);
    $continuaOrientacion = !$activo && $confirmacion === 'afirmacion' &&
        ($state['orientacion_conversacional_en'] ?? 0) > time() - SOTO_LEAD_TTL &&
        ($fase !== 'registrado' || !empty($state['turno_intermedio']));
    if ($fase === 'captando' && $campoPreguntado === 'sitio_web' &&
        preg_match('/^(?:sí|si|tengo)[.!]?$/iu', $texto)) {
        return respuestaSolicitud('incompleto', '¿Cuál es la dirección de tu web?');
    }
    if ($confirmacion !== null && !$aceptaValoracion && !$continuaOrientacion) {
        if ($contactoEquipo && !$pendiente && ($pregunta = preguntaPendienteSolicitud($state))) return $pregunta;
        if (!$activo && ($state['orientacion_ventas']['pregunta'] ?? '') === 'compra') {
            $orientacion = orientarVentasSoto($state, $texto, $historial, []);
            if ($orientacion !== null) {
                if ($fase === 'registrado') $state['turno_intermedio'] = true;
                return $orientacion;
            }
        }
        if ($pendiente) {
            if ($pregunta = completarDiagnosticoPendiente($state)) return $pregunta;
            $evidencia = evidenciaConfirmacionLead($state, $mensaje, $confirmacion, $texto);
            if ($evidencia !== null) {
                $state['fase'] = 'confirmando';
                $state['evidencia'] = $evidencia;
                $state['confirmacion_cliente'] = true;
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
    $correccion = preg_match('/^corregir (nombre|apellidos|negocio|email|necesidad|ubicaci[oó]n|tel[eé]fono):\s*(.+)$/ui', $texto, $partes);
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

    $sinWeb = preg_match('/^(?:(?:no[\s,]+)?no tengo (?:una )?(?:p[aá]gina )?web|sin web)[.!?]*$/iu', $texto);
    if ($aceptaValoracion) {
        $analisis = ['intencion' => 'propuesta'];
    } elseif ($correccion || $cancelacion || $solicitar) {
        $analisis = ['intencion' => $correccion ? 'corregir' : ($cancelacion ? 'cancelar' : 'propuesta')];
        if ($correccion) {
            $campo = strtr(mb_strtolower($partes[1]), ['ó' => 'o', 'é' => 'e']);
            if ($campo === 'telefono') $campo = 'telefono_contacto';
            $analisis[$campo] = trim($partes[2]);
        }
    } elseif ($fase === 'captando' && $campoPreguntado === 'telefono_contacto' && preg_match('/^\+?[0-9\s().-]+$/D', $texto)) {
        $analisis = ['intencion' => 'datos', 'telefono_contacto' => $texto];
    } elseif ($fase === 'captando' && $campoPreguntado === 'apellidos' && preg_match('/^(?:sin apellidos|no tengo apellidos)[.!]?$/iu', $texto)) {
        $analisis = ['intencion' => 'datos', 'apellidos' => 'Sin apellidos'];
    } elseif ($fase === 'captando' && ($sinWeb || ($campoPreguntado === 'sitio_web' &&
        preg_match('/^(?:no|a[uú]n no)[.!]?$/iu', $texto)))) {
        $analisis = ['intencion' => 'datos', 'sitio_web' => 'Sin web'];
    } elseif ($fase === 'captando' && $campoPreguntado === 'sitio_web' &&
        preg_match('~^(?:https?://)?[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:/\S*)?$~iD', $texto)) {
        $analisis = ['intencion' => 'datos', 'sitio_web' => $texto];
    } elseif ($fase === 'captando' && $campoPreguntado === 'negocio' && preg_match('/^sin nombre[.!]?$/iu', $texto)) {
        $analisis = ['intencion' => 'datos', 'negocio' => 'Sin nombre'];
    } else {
        $analisis = extraerLead(
            [...$historial, ['role' => 'user', 'content' => $texto]],
            $transporteClaude,
            $activo ? $state['datos'] : $datosPrevios,
            !$activo
        );
    }
    if (!$activo) {
        if ($sinWeb || (preg_match('/^no(?:[\s,]+no)?(?: (?:tiene|tengo|tenemos))?[.!]?$/iu', $texto) &&
            preg_match('/presencia (?:online|digital)|(?:tienes?|dispone) [^?.]*\bweb\b/iu', $ultimaRespuesta))) {
            $analisis['sitio_web'] = 'Sin web';
        }
        if (preg_match('/^(?:ambos|ambas|las dos(?: cosas)?|los dos)[.!]?$/iu', $texto) &&
            preg_match('/\btienda f[ií]sica\b/iu', $ultimaRespuesta) && preg_match('/\b(?:internet|online|en l[ií]nea)\b/iu', $ultimaRespuesta)) {
            $analisis['objetivo'] = 'Atraer clientes a la tienda y vender por internet';
        }
        if ($asesoramiento) {
            // Una petición de orientación empieza el diagnóstico cuando hay respuesta conversacional.
            $analisis['intencion'] = empty($analisis['respuesta_conversacional']) ? 'propuesta' : 'informacion';
            $analisis['servicio'] = 'Necesita orientación';
        }
    }
    $intencion = $analisis['intencion'];
    $limitesDiagnostico = ['negocio' => 200, 'necesidad' => 2000] + camposContextoLead();
    $limites = ['nombre' => 160, 'apellidos' => 160, 'email' => 254, 'telefono_contacto' => 16] + $limitesDiagnostico;
    $pideAyuda = $quiereVender = false;
    if ($fase === 'captando' && in_array($intencion, ['informacion', 'datos', 'propuesta'], true)) {
        $pideAyuda = preg_match('/\b(?:necesito|quiero|busco)\s+(?:ayuda|orientaci[oó]n|asesoramiento|asesor[ií]a|que me (?:digas|orientes|asesores|ayudes))\b/iu', $texto) === 1;
        $noSabeServicio = $campoPreguntado === 'servicio' &&
            preg_match('/^(?:no (?:lo )?s[eé](?: todav[ií]a)?|no lo tengo claro|ni idea|a[uú]n no)[.!?]*$/iu', $texto);
        if (($pideAyuda || $noSabeServicio) &&
            ($campoPreguntado === 'servicio' || !isset($state['datos']['servicio'])) && empty($analisis['servicio'])) {
            $analisis['servicio'] = 'Necesita orientación';
        }
        $quiereVender = objetivoAumentarVentas($texto);
        if ($quiereVender && !isset($state['datos']['objetivo']) && empty($analisis['objetivo'])) {
            $analisis['objetivo'] = 'Aumentar las ventas';
        }
    }
    // A standalone email answers the contact question even if classified as general text.
    if ($fase === 'captando' && ($contactoEquipo || !isset($state['datos']['email'])) &&
        in_array($intencion, ['informacion', 'datos'], true) && filter_var($texto, FILTER_VALIDATE_EMAIL)) {
        $analisis['email'] = $texto;
        $intencion = 'datos';
    }
    if ($fase === 'captando' && $intencion === 'informacion' &&
        ($pideAyuda || $quiereVender || ($analisis['tema'] ?? '') === 'general' ||
            array_filter(array_intersect_key($analisis, $limites)))) {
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
        if ($aceptaValoracion) {
            $datosPrevios['servicio'] ??= 'Necesita orientación';
            $datosPrevios['necesidad'] ??= $datosPrevios['objetivo'];
        }
        $state = ['fase' => 'captando', 'creado_en' => time(), 'iniciado_meta_en' => $fechaMeta,
            'datos' => $datosPrevios, 'contacto_equipo' => $asesoramiento, 'valoracion_guiada' => $aceptaValoracion];
        $activo = true;
    }
    if (!$activo || !in_array($intencion, ['propuesta', 'datos', 'corregir'], true)) {
        if ($fase === 'registrado' || $pendiente) {
            $state['turno_intermedio'] = true;
        }
        if (!$activo && in_array($intencion, ['informacion', 'datos'], true)) {
            [$diagnostico] = validarDatosTurnoSoto($analisis, $limitesDiagnostico);
            if ($diagnostico) {
                $datosPrevios = acumularUbicacionSoto($diagnostico, $datosPrevios) + $datosPrevios;
                $state['diagnostico_informativo'] = ['datos' => $datosPrevios, 'actualizada_en' => time()];
            }
            if (!empty($analisis['respuesta_conversacional'])) {
                $respuesta = $analisis['respuesta_conversacional'];
                unset($state['oferta_valoracion']);
                if (!empty($analisis['ofrece_valoracion']) &&
                    ($state['contacto_rechazado_en'] ?? 0) <= time() - SOTO_LEAD_TTL) {
                    $preguntas = [
                        'actividad' => '¿A qué se dedica tu negocio?',
                        'ubicacion' => '¿En qué ciudad o zona trabajas?',
                        'sitio_web' => '¿Tu negocio tiene presencia online, por ejemplo una web o redes sociales?',
                        'objetivo' => '¿Qué te gustaría conseguir primero para tu negocio?',
                    ];
                    $faltantes = array_diff_key($preguntas, $datosPrevios);
                    if ($faltantes) {
                        $respuesta .= "\n\n" . reset($faltantes);
                    } else {
                        $respuesta .= "\n\n¿Te gustaría que el equipo de Soto Digital preparara una valoración personalizada y gratuita para tu negocio?";
                        $state['oferta_valoracion'] = ['enviada_en' => time(), 'respuesta_hash' => hash('sha256', $respuesta)];
                    }
                }
                if ($datosPrevios) $state['diagnostico_informativo']['actualizada_en'] = time();
                $state['orientacion_conversacional_en'] = time();
                return respuestaSolicitud('respuesta_claude', $respuesta) + ['tema' => $analisis['tema'] ?? 'general'];
            }
        }
        $orientacion = !$activo ? orientarVentasSoto($state, $texto, $historial, $analisis) : null;
        return $orientacion ?? respuestaInformativaSoto($analisis['tema'] ?? 'general', $texto, $historial);
    }

    $datos = $state['datos'];
    if ($intencion === 'corregir' && ($analisis['quitar_telefono'] ?? false)) {
        unset($datos['telefono_contacto']);
    }
    if ($pendiente && $intencion !== 'corregir') $limites = [];
    [$presentes, $invalidos] = validarDatosTurnoSoto($analisis, $limites);
    if ($intencion !== 'corregir') $presentes = acumularUbicacionSoto($presentes, $datos);
    $datos = array_replace($datos, $presentes);

    if ($pendiente && $intencion === 'corregir' && ($datos === $state['datos'] || $invalidos !== [])) {
        $state['turno_intermedio'] = true;
        return respuestaSolicitud('correccion_invalida', '¿Qué dato quieres cambiar y cuál es el valor correcto?');
    }

    $state['datos'] = $datos;
    if ($pregunta = completarDiagnosticoPendiente($state)) return $pregunta;

    if ($pendiente && hash('sha256', construirResumenLead($datos, $contactoEquipo)) === $state['resumen_hash']) {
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

function objetivoAumentarVentas(string $texto): bool
{
    return preg_match('/(?:aumentar|mejorar|incrementar|subir|tener|conseguir)\s+(?:(?:mis|nuestras|las|m[aá]s)\s+)*ventas|\bvender m[aá]s\b/iu', $texto) === 1;
}

function canalVentasSoto(string $texto): ?string
{
    $canales = [
        'web' => '/^(?:(?:por|en|desde|a través de) (?:la |mi |nuestra )?)?(?:web|internet|tienda online|online)[.!]?$/iu',
        'whatsapp' => '/^(?:(?:por|en|desde|a través de) )?whatsapp[.!]?$/iu',
        'tienda' => '/^(?:en (?:mi |la )?)?tienda(?: física)?[.!]?$/iu',
    ];
    foreach ($canales as $canal => $patron) {
        if (preg_match($patron, $texto)) return $canal;
    }
    return null;
}

function esRecordatorioInformativoSoto(string $texto): bool
{
    return preg_match('/^(?:ya (?:te )?lo (?:he dicho|dije)|ya te dije)[.!]*$/iu', $texto) === 1;
}

function continuarOrientacionWebSoto(array &$orientacion, string $texto, array $historial, string $tema): ?string
{
    if (!in_array($tema, ['general', 'web'], true) || objetivoInformativoSoto($texto) !== null) return null;

    // La versión anterior borraba el estado justo al recibir el enlace.
    if (!$orientacion && preg_match('/\b(?:orient\p{L}*|ayuda\p{L}*|gu[ií]a\p{L}*)\b|^todo eso[.!]?$/iu', $texto)) {
        foreach (array_reverse($historial) as $turno) {
            if (($turno['role'] ?? '') === 'assistant' &&
                ($turno['content'] ?? '') === 'Ya tengo el enlace. Si quieres una propuesta para mejorar las ventas de tu web, puedes pedírmela por aquí.') {
                $orientacion = ['canal' => 'web', 'pregunta' => 'prioridad_web'];
                break;
            }
        }
    }

    $pregunta = $orientacion['pregunta'] ?? '';
    if ($pregunta === 'prioridad_web') {
        $orientacion['pregunta'] = 'medicion_web';
        $prioridad = match (true) {
            preg_match('/\bpocas visitas\b|\bpoco tr[aá]fico\b/iu', $texto) === 1 => 'Empezaría por revisar cómo encuentran tus productos en Google.',
            preg_match('/\b(?:pocos pedidos|no compran|pocas compras)\b/iu', $texto) === 1 => 'Empezaría por probar la compra desde un móvil, desde la ficha del producto hasta el pago.',
            default => 'Con pocas visitas, revisaría cómo te encuentran. Si hay visitas pero pocos pedidos, revisaría las fichas y el proceso de compra.',
        };
        return $prioridad . ' Compara las visitas con los pedidos de los últimos 30 días. ¿Tienes esas cifras a mano?';
    }
    if ($pregunta === 'medicion_web') {
        $orientacion['pregunta'] = 'panel_web';
        return 'Vamos paso a paso. Abre el panel de tu tienda y anota cuántos pedidos se completaron en los últimos 30 días. ' .
            'Busca luego las visitas del mismo periodo en el panel o en tu herramienta de analítica. ¿En qué plataforma está montada tu tienda?';
    }
    if ($pregunta === 'panel_web') {
        return 'Entra donde gestionas los productos y dime qué ves en el panel. Si encuentras la sección de pedidos, filtra los últimos 30 días. ' .
            'Si no encuentras las visitas, podemos empezar por los pedidos y por probar una compra desde el móvil.';
    }
    return null;
}

/** Conserva las respuestas de orientación sin abrir una solicitud. */
function orientarVentasSoto(array &$state, string $texto, array $historial, array $analisis): ?array
{
    $objetivo = objetivoAumentarVentas($texto);
    $canal = canalVentasSoto($texto);
    $compra = preg_match('/^(?:(?:quiero que|para que) (?:puedan )?)?(?:comprar|compren) (?:mi|nuestro|el) producto[.!]?$/iu', $texto) === 1;
    $producto = preg_match('/^(?:vendo|vendemos|ofrezco|ofrecemos)\s+(.+)$/iu', $texto, $cita) ? trim($cita[1]) : '';
    $orientacion = $state['orientacion_ventas'] ?? [];
    if (($orientacion['actualizada_en'] ?? 0) <= time() - SOTO_LEAD_TTL) $orientacion = [];
    $pregunta = $orientacion['pregunta'] ?? '';
    if ($orientacion && esRecordatorioInformativoSoto($texto)) {
        $siguiente = match ($pregunta) {
            'canal' => '¿Por dónde te compran ahora?',
            'compra' => '¿Se puede completar el pedido directamente en la web?',
            'producto' => 'Para seguir, dime qué producto vendes.',
            'web' => 'Solo me falta el enlace a tu web.',
            'prioridad_web', 'medicion_web', 'panel_web' => 'Sigamos con los pedidos y las visitas de tu tienda. Dime cuál de esos datos puedes consultar.',
            default => 'Si quieres una propuesta, puedes pedírmela por aquí.',
        };
        return respuestaSolicitud('respuesta_informativa', 'Gracias, ya me dijiste que quieres aumentar las ventas. ' . $siguiente);
    }
    $checkout = $pregunta !== 'compra' ? null : match (true) {
        preg_match('/^(?:sí|si|pueden pagar|ya se puede pagar|ya pueden comprar)[.!]?$/iu', $texto) === 1 => true,
        preg_match('/^(?:no|todavía no|aún no|me tienen que contactar)[.!]?$/iu', $texto) === 1 => false,
        default => null,
    };
    $enlace = $pregunta === 'web' && strlen($texto) <= camposContextoLead()['sitio_web'] &&
        preg_match('~^(?:https?://)?[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:/\S*)?$~iD', $texto);
    // Recupera el contexto de una conversación iniciada con la versión anterior.
    if (!$orientacion && ($canal !== null || $compra || $producto !== '')) {
        $canalAnterior = null;
        foreach (array_reverse(array_slice($historial, -8)) as $turno) {
            if (($turno['role'] ?? '') !== 'user') continue;
            $mensaje = (string)($turno['content'] ?? '');
            if (objetivoAumentarVentas($mensaje)) {
                $orientacion = ['actualizada_en' => time()];
                if ($canalAnterior !== null) $orientacion['canal'] = $canalAnterior;
                break;
            }
            $canalAnterior ??= canalVentasSoto($mensaje);
        }
    }

    $seguimiento = !$objetivo && $canal === null && !$compra && $producto === '' && $checkout === null && !$enlace
        ? continuarOrientacionWebSoto($orientacion, $texto, $historial, $analisis['tema'] ?? '')
        : null;
    if (!$orientacion && !$objetivo) return null;
    if (!$objetivo && $canal === null && !$compra && $producto === '' &&
        ($orientacion['pregunta'] ?? '') === 'producto') {
        $producto = trim((string)($analisis['actividad'] ?? ''));
    }
    if (!$objetivo && $canal === null && !$compra && $producto === '' && $checkout === null && !$enlace && $seguimiento === null) return null;

    if ($canal !== null) $orientacion['canal'] = $canal;
    if ($compra) $orientacion['compra_en_web'] = true;
    if ($checkout !== null) $orientacion['checkout'] = $checkout;
    if ($producto !== '' && strlen($producto) <= 240) $orientacion['producto'] = $producto;
    $orientacion['actualizada_en'] = time();

    if ($enlace) {
        $orientacion['sitio_web'] = $texto;
        $orientacion['pregunta'] = 'prioridad_web';
        $respuesta = 'Ya tengo el enlace. Para ayudarte a vender más, empecemos por ver dónde se pierden pedidos. ' .
            '¿Te llegan pocas visitas o recibes visitas pero pocas terminan en compra?';
    } elseif ($seguimiento !== null) {
        $respuesta = $seguimiento;
    } elseif (!isset($orientacion['canal'])) {
        $orientacion['pregunta'] = 'canal';
        $respuesta = 'Entendido, quieres aumentar las ventas. ¿Te compran ahora por la web, por WhatsApp o en tienda?';
    } elseif ($orientacion['canal'] === 'web' && empty($orientacion['compra_en_web']) && !isset($orientacion['checkout']) && !isset($orientacion['producto'])) {
        $orientacion['pregunta'] = 'compra';
        $respuesta = 'Ya vendes por la web. ¿Tus clientes pueden completar el pedido directamente ahí?';
    } elseif (!isset($orientacion['producto'])) {
        $orientacion['pregunta'] = 'producto';
        $respuesta = !empty($orientacion['compra_en_web'])
            ? 'Entendido, quieres que puedan comprar directamente en la web. ¿Qué producto vendes?'
            : 'Para orientarte mejor, ¿qué producto vendes?';
    } else {
        $orientacion['pregunta'] = $orientacion['canal'] === 'web' ? 'web' : 'siguiente';
        $respuesta = $orientacion['canal'] === 'web'
            ? 'Con eso podemos revisar cómo encuentran el producto tus clientes y qué pasos dan hasta comprar. ¿Me pasas el enlace a tu web?'
            : 'Podemos valorar cómo conseguir más clientes para tu canal de venta. ¿Quieres que orientemos una propuesta para tu negocio?';
    }
    $state['orientacion_ventas'] = $orientacion;
    return respuestaSolicitud('respuesta_informativa', $respuesta);
}

function respuestaInformativaSoto(string $tema, string $texto = '', array $historial = []): array
{
    // Do not open a proposal from an informational exchange. Use the goal
    // already given to choose the next question instead of repeating the first.
    $recordatorio = esRecordatorioInformativoSoto($texto);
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
    return respuestaSolicitud('respuesta_claude', $respuesta) + ['tema' => $tema];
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
    if (objetivoAumentarVentas($texto)) {
        return ['aumentar las ventas', '¿Te compran ahora por la web, por WhatsApp o en tienda?'];
    }
    return null;
}

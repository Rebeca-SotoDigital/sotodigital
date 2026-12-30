# Primera campaña de ChatGPT Ads · Soto Digital

Plan de trabajo del 29 de diciembre de 2026 · Rama `chatgpt-ads`

## Resumen

Queremos captar clientes para la gestión de ChatGPT Ads y aprender cuánto cuesta atraer y cualificar una consulta en España. Ofreceremos una valoración gratuita y honesta de si el canal encaja con cada negocio. [La landing ya existe](https://soto-digital.com/campanas/chatgpt-ads.php).

**Prioridad de Rebeca para el 29 y 30 de diciembre** — Comprobar la promoción y crear la cuenta antes del jueves 31. Si exige gasto anticipado, dejar pasar el crédito. Hoy no se activa nada.

**Presupuesto aprobado por Jónatan el 28 de diciembre** — 15 €/día durante 30 días, con un máximo total de 450 €. Fechas propuestas del 7 de enero al 5 de febrero de 2027, ambos incluidos, para evitar el periodo de fiestas. Jónatan atenderá los leads a diario.

El objetivo de preparación es dejar la campaña medida, revisada y pausada. Las tareas 1 y 4 pueden avanzar en paralelo. Completar la 2 antes de publicar y entregar el informe de la 3 antes de modificar código. Las casillas pendientes requieren comprobación. Las condiciones comerciales y políticas proceden del briefing y deben contrastarse antes de aplicarlas.

## 1. Crear la cuenta de empresa

- [ ] Entrar en [Ads Manager](https://ads.openai.com) en ventana privada para evitar usar la sesión de ChatGPT Plus. Antes del alta, capturar la oferta y guardar las condiciones fechadas.
- [ ] Confirmar elegibilidad en España, importe en euros, fecha y hora límite, si basta el alta o se exige gasto, cómo se abona el crédito y cuándo vence. Mantener el límite de 450 € aunque haya crédito.
- [ ] Enviar un mensaje de prueba a `ads@soto-digital.com` y confirmar recepción. Registrarse con ese buzón y verificar el código.
- [ ] Dar de alta **SOTO DIGITAL S.L.** como empresa. Preparar los datos fiscales y completar la verificación requerida. Revisar EUR y Europe/Madrid antes de confirmar.
- [ ] Activar doble factor y guardar los códigos en el gestor seguro compartido. Invitar a Jónatan con su propio correo como segundo administrador si está disponible.

## 2. Preparar Brevo antes del despliegue

- [ ] Guardar el esquema inicial y comprobar que los valores propuestos están libres. Añadir solo lo que falte, sin renombrar, reordenar ni eliminar opciones. Si hay discrepancias, documentar las claves reales y revisar el mapeo.

| Entidad | Campo | Acción prevista |
|---|---|---|
| Contacto | ORIGEN | Añadir ChatGPT Ads con valor 6 |
| Contacto | SERVICIO_INTERES | Añadir ChatGPT Ads con valor 8 |
| Contacto | OPPREF | Crear como texto |
| Oportunidad | Origen de la oportunidad | Añadir ChatGPT Ads y anotar su clave interna |
| Oportunidad | Servicio solicitado | Verificar la opción existente ChatGPT Ads sin modificarla |

- [ ] Consultar el esquema en modo lectura para confirmar nombres, tipos y claves. Revisar que dos o tres contactos antiguos conservan su origen. No incluir datos personales en el informe.

## 3. Auditar y proponer los cambios en local

### 3.1. Entregar primero un informe de solo lectura

La revisión del 28/12 indicó HTTP 200 con agentes simulados, parámetros sin redirección y Turnstile limitado al formulario. Falta acreditar una visita real del robot. La prueba previa con otro servicio acreditó campaña, servicio, sector y presupuesto en Brevo. Quedan por comprobar fuente y medio.

- [ ] Seguir el recorrido desde `js/campaign-bootstrap.js` hasta `api/token.php`, `api/lead.php` e `includes/campaign-*.php`. Documentar cómo se decide el origen y a qué atributos llegan service, sector, budget y cada UTM.
- [ ] Revisar `includes/campaign-leads.php`, `includes/brevo-opportunities.php` y el proceso en segundo plano. Ya existe `campaign_create_deal()`. Verificar configuración, fecha de corte, asociación al contacto y prevención de duplicados. Confirmar si se crea la oportunidad que dispara SD-01 al crearse o cambiar de etapa. Si falta, proponer una creación idempotente por solicitud.
- [ ] Determinar cuándo se guarda el lead, qué pasa ante caída de Brevo y cómo se reintenta. Comprobar qué sucede si se crea el contacto y falla la oportunidad. Documentar recuperación y avisos sin duplicar registros.
- [ ] Revisar reglas de `.htaccess`, ModSecurity, firewall y registros disponibles por IP, país y agente. Buscar OAI-AdsBot, OAI-SearchBot y respuestas 403, 406, 429 o 503. Indicar qué requiere confirmación de Arsys. Mantener `robots.txt` intacto.

### 3.2. Preparar la propuesta por archivo

- [ ] En `js/tracking.js`, ampliar `safeLocation()`, que ahora conserva gclid, gbraid y wbraid. Permitir también utm_source, utm_medium, utm_campaign, utm_content y utm_term solo si cada valor cumple `^[A-Za-z0-9._-]{1,100}$`. Respetar el consentimiento y excluir otros parámetros de GA4.
- [ ] Transportar `oppref` desde la URL por bootstrap, token y lead hasta OPPREF. Confirmar formato y longitud admitidos antes de validar. Preservar el valor válido completo, sin truncarlo ni cambiar mayúsculas. Evitar que pase a otra visita.
- [ ] Atribuir a ChatGPT Ads si se cumplen juntas `utm_source=chatgpt` y `utm_medium=cpc`, o si hay un oppref válido. En cualquier otro caso conservar la lógica actual. Probar también el conflicto con identificadores de Google y documentar la precedencia.
- [ ] En contactos nuevos de pago usar ORIGEN 6. Para toda consulta de esta landing usar SERVICIO_INTERES 8, SERVICIO `chatgpt-ads`, SECTOR y PRESUPUESTO elegidos. Guardar las UTM disponibles. En contactos existentes conservar el origen inicial informado y registrar la nueva atribución en la oportunidad.
- [ ] Asignar a `origen_de_la_oportunidad` la clave confirmada del canal de entrada y a `servicio_solicitado` el valor previsto `chatgpt_ads`. Verificar ambas claves con el esquema real.

### 3.3. Ajustar solo la landing de ChatGPT Ads

`campanas/chatgpt-ads.php` carga una plantilla compartida. Limitar los cambios de contenido y cuestionario al identificador `chatgpt-ads`.

- [ ] H1 «¿Te conviene anunciarte en ChatGPT?»
- [ ] Entradilla «Cuéntanos qué vendes y te diremos, gratis, si encaja con tu negocio. Si no encaja, también te lo diremos.»
- [ ] Botones hacia el formulario «Quiero saber si encaja».
- [ ] Añadir «Salud, finanzas o servicios jurídicos» (`restringido`). Contrastar la política vigente en España antes de publicar el aviso propuesto «Ahora mismo OpenAI no admite, por lo general, anuncios de estos sectores en España. Si quieres, valoramos otros canales.» Mostrarlo al elegir la opción y ocultarlo al cambiar. Ofrecer alternativas mientras no se confirme la admisión.
- [ ] Preguntar «¿Cuánto podrías invertir al mes en anuncios?» y aclarar «Nuestra gestión se presupuesta aparte.»

| Respuesta | Valor |
|---|---|
| Menos de 450 € | menos-450 |
| De 450 a menos de 1.000 € | 450-1000 |
| Entre 1.000 y 3.000 € | 1000-3000 |
| Más de 3.000 € | mas-3000 |
| Necesito orientación | por-definir |

- [ ] Actualizar validación en navegador y servidor, puntuación, etiquetas, mapeo y resumen de IA. Mantener los formularios de las demás campañas.

### 3.4. Pruebas automáticas y revisión

Ampliar las pruebas locales de `tools/tests/` para bootstrap, frontend, leads, Brevo, oportunidades y reintentos. Usar datos ficticios y servicios simulados.

| Caso | Resultado esperado |
|---|---|
| chatgpt + cpc | ChatGPT Ads |
| Solo oppref válido | ChatGPT Ads y valor íntegro |
| Acceso directo | Origen habitual, servicio ChatGPT Ads |
| chatgpt.com sin cpc ni oppref | Sin atribución a ChatGPT Ads |
| Solo gclid | Google Ads |
| Otras landings | Formularios y reglas previas intactos |
| UTM válida, inválida y de más de 100 caracteres | Solo la válida llega a page_location con consentimiento |
| Contacto previo, fallo temporal y reintento | Origen inicial intacto, consulta recuperable y una oportunidad por solicitud |

- [ ] Entregar a Jónatan el informe, las diferencias por archivo, pruebas y resultados, riesgos y reversión. No exponer claves ni datos personales. Esperar aprobación antes de publicar. No enviar formularios ni crear contactos reales sin autorización.

## 4. Consultar a Arsys en paralelo

- [ ] Abrir una consulta con este texto y registrar el número de incidencia y la respuesta.

> Hola,
>
> Vamos a usar https://soto-digital.com/campanas/chatgpt-ads.php como destino de anuncios de OpenAI. ¿Podéis comprobar si el firewall, ModSecurity o algún filtro por IP, país o centro de datos bloquea a OAI-AdsBot u OAI-SearchBot en esa página o en /robots.txt?
>
> Revisad los registros del 28 de diciembre de 2026 entre las 22:00 y las 22:30 UTC en busca de respuestas 403, 406, 429 o 503. Si hace falta una excepción, indicadnos primero su alcance. Mantened activas las protecciones generales.
>
> Gracias.

## 5. Publicar la web tras la aprobación

- [ ] Confirmar esquema de Brevo, aprobación de Jónatan, pruebas en verde y copia recuperable de los archivos afectados.
- [ ] Desplegar solo los archivos aprobados. Excluir el plan interno y mantener robots.txt sin cambios. Revisar la landing con y sin parámetros, el acceso a robots.txt y los errores del servidor.
- [ ] Si falla la captación o la atribución, mantener la campaña pausada, restaurar la copia, revisar la cola de leads y repetir pruebas antes de continuar. Conservar los registros ya recibidos.

## 6. Validar dos envíos reales autorizados

- [ ] Usar dos sesiones limpias independientes, el nombre PRUEBA CHATGPT ADS y dos correos internos distintos y nuevos en Brevo. Aceptar cookies para comprobar GA4. Hacer al menos un envío desde móvil. Anotar sector y presupuesto elegidos. Los envíos pueden generar tareas y avisos reales.
- [ ] **A** — [Simular un anuncio](https://soto-digital.com/campanas/chatgpt-ads.php?utm_source=chatgpt&utm_medium=cpc&utm_campaign=prueba&utm_content=prueba&oppref=prueba123).
- [ ] **B** — [Entrar directamente](https://soto-digital.com/campanas/chatgpt-ads.php).

| Comprobación | A | B |
|---|---|---|
| Origen de contacto y oportunidad | ChatGPT Ads | Otro origen |
| Servicio en ambos registros | ChatGPT Ads | ChatGPT Ads |
| Sector y presupuesto | Selección A | Selección B |
| UTM fuente / medio / campaña | chatgpt / cpc / prueba | Vacías |
| OPPREF | prueba123 | Vacío |
| Oportunidad, tarea y aviso a Jónatan | Sí | Sí |
| GA4 DebugView, page_location | Conserva las cuatro UTM | Sin UTM heredadas |

- [ ] Comprobar el aviso de sector restringido, la confirmación y la recepción de los avisos. Etiquetar los registros de prueba y excluirlos del informe. Si falla cualquier comprobación, corregir y repetir antes de activar.

## 7. Montar la campaña y dejarla pausada

- [ ] Configurar **SD_ChatGPT_Ads_Ene27**, objetivo clics, España seleccionada manualmente, 15 €/día y 450 € de máximo total. Verificar los límites disponibles en la cuenta y establecer control de gasto. Fechas del 07/01/2027 al 05/02/2027 en horario de Madrid. Puja máxima inicial propuesta de 2 €/clic.
- [ ] Crear los dos grupos con las siguientes indicaciones de contexto.

**Grupo 1 · Quiere anunciarse en ChatGPT**

- Empresas y autónomos de España que preguntan cómo anunciarse en ChatGPT.
- Dueños de negocios que quieren conocer el coste de la publicidad en ChatGPT.
- Responsables de marketing que buscan una agencia para gestionar ChatGPT Ads.
- Pymes que preguntan si ChatGPT Ads encaja con su sector.

**Grupo 2 · Compara canales**

- Pymes que comparan ChatGPT Ads con Google Ads o Meta Ads.
- Negocios que exploran nuevos canales de captación.
- Empresas que dudan dónde invertir su presupuesto publicitario.

- [ ] Crear los tres anuncios. Cada enlace de la última columna contiene la URL completa de destino.

| Grupo | Título | Texto | utm_content |
|---|---|---|---|
| 1 | Anúnciate en ChatGPT | ¿Encaja con tu negocio? Te lo decimos gratis | [encaje](https://soto-digital.com/campanas/chatgpt-ads.php?utm_source=chatgpt&utm_medium=cpc&utm_campaign=sd_chatgpt_ads_ene27&utm_content=encaje) |
| 1 | Agencia de ChatGPT Ads | Cuenta a tu nombre y presupuesto acordado | [agencia](https://soto-digital.com/campanas/chatgpt-ads.php?utm_source=chatgpt&utm_medium=cpc&utm_campaign=sd_chatgpt_ads_ene27&utm_content=agencia) |
| 2 | ¿ChatGPT o Google Ads? | Te decimos gratis qué canal encaja contigo | [comparativa](https://soto-digital.com/campanas/chatgpt-ads.php?utm_source=chatgpt&utm_medium=cpc&utm_campaign=sd_chatgpt_ads_ene27&utm_content=comparativa) |

- [ ] Preparar imagen cuadrada de Soto Digital en PNG o JPG de hasta 1.200 × 1.200 px. Verificar especificaciones y política de marca. Evitar logotipos de OpenAI o ChatGPT, capturas, burbujas de chat y mensajes que sugieran respaldo. Si rechazan el título por la marca, probar «Publicidad en IA» con el mismo texto.
- [ ] Comprobar destinos y vista previa. Enviar a revisión solo si se puede impedir el gasto anticipado. Mantener pausada. Desde el envío, revisar el buzón a diario o reenviar a Jónatan los avisos de rechazo y pago.

## Decisión de lanzamiento · 7 de enero

Activar únicamente si se cumplen todos los puntos. Si se retrasa, revisar fechas y presupuesto antes de reprogramar.

- [x] Jónatan ha aprobado 450 €.
- [ ] Pruebas A y B superadas y avisos recibidos por Jónatan.
- [ ] Anuncios aprobados por OpenAI y landing accesible.
- [ ] Solo España, 15 €/día, control del máximo total y fin el 5 de febrero.
- [ ] Buzón supervisado y atención diaria de leads confirmada.

## Seguimiento y cierre

- [ ] A las 24 y 48 horas comprobar país, gasto, clics y llegada a la web. Revisar diferencias entre clics y sesiones teniendo en cuenta el consentimiento. Si a las 48 horas apenas hay gasto, descartar problemas de aprobación, pago o medición antes de valorar una puja de 3 €/clic sin aumentar el presupuesto.
- [ ] Rebeca y Jónatan deben acordar la definición de lead cualificado. Propuesta inicial de negocio real, sector admitido, al menos 450 €/mes para anuncios e intención de empezar en menos de tres meses.
- [ ] Cada día Jónatan responde a los leads. Registrar una fila por fecha y anuncio, sin datos personales. Calcular el CPC dividiendo el gasto entre los clics cuando haya clics.

| Fecha | Anuncio | Gasto € | Acumulado campaña € | Clics | CPC € | Sesiones | Leads | Cualificados |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| | | | | | | | | |

| Umbral | Decisión |
|---|---|
| 150 € sin leads | Pausar, comprobar medición y revisar oferta o landing antes de reanudar. |
| 450 € y 3 o más cualificados | Proponer continuidad con nuevo presupuesto aprobado. |
| 450 € y 1 o 2 cualificados | Resultado incierto. Revisar calidad y evolución comercial antes de invertir más. |
| 450 € sin cualificados | No ofrecer el canal a clientes como vía de captación. |

- [ ] Al alcanzar 450 € o al finalizar el 5 de febrero, detener el gasto y consolidar resultados por anuncio y grupo. Calcular CPC, coste por lead y por cualificado cuando haya resultados. Registrar aprendizajes y seguir los cierres comerciales antes de valorar rentabilidad o presentar un caso de éxito.

## Pendientes fuera de esta prueba

- Aplazar el píxel de OpenAI hasta revisar cookies, privacidad y CSP.
- Revisar por separado el noindex de /google-ads.php y /meta-ads.php.
- Revisar la promesa de llamada si se deja móvil y encargar la revisión del texto legal del formulario a quien gestione protección de datos.

# Pendientes de Soto Digital

Actualizado: **29 de noviembre de 2026**.

Lista operativa vigente. Un push a GitHub no confirma la publicación en Arsys. No se dan por terminadas pruebas en producción sin evidencia o confirmación del equipo.

## 1. WhatsApp: puesta en marcha del agente

El código del agente, webhook y ejecutor HTTPS protegido está incorporado en `main`. Los envíos reales requieren activación explícita; la presencia del código no confirma que el servicio esté operativo.

- [ ] Confirmar despliegue en Arsys y configuración privada de Meta, Anthropic, autenticación del ejecutor y directorios de conversaciones, cola y leads fuera de la carpeta pública. No subir secretos a GitHub.
- [ ] Verificar número y permisos de WhatsApp Business, webhook y suscripción a los eventos necesarios.
- [ ] Configurar y probar la ejecución periódica del worker de WhatsApp; comprobar sus avisos de fallo. No confundirlo con el worker del formulario ya operativo.
- [ ] Probar una conversación real completa: recepción, respuesta, recogida de datos, confirmación de propuesta y guardado sin duplicados. Comprobar también reintentos y recuperación de errores.
- [ ] Definir y comprobar cómo recibe el equipo el lead de WhatsApp y si debe sincronizarse con Brevo. El guardado propio de WhatsApp no demuestra una integración con Brevo.
- [ ] Revisar información de privacidad, aviso de asistente de IA, conservación y acceso a conversaciones, así como cobertura de las copias y borrado.
- [ ] Confirmar en producción dónde se muestra el botón de WhatsApp y su destino; mantener diferenciada su medición del formulario y no contar un clic como lead confirmado.

## 2. ChatGPT Ads: publicar y preparar el servicio

Página pública `/chatgpt-ads.php` y landing `/campanas/chatgpt-ads.php` creadas. Footer, servicios relacionados y descripción de Campañas actualizados. Página, landing y artículo de apoyo subidos a GitHub. El equipo confirmó la subida a Arsys antes de incorporar los vídeos; falta comprobar las últimas versiones en producción.

- [ ] Revisar en producción la página pública, la landing y sus enlaces en móvil y escritorio; confirmar que están subidas las últimas versiones.
- [ ] Comprobar `SERVICIO_INTERES` en Brevo: si es categoría, añadir «ChatGPT Ads». Probar una solicitud real y verificar servicio, puntuación PHP, resumen IA y correos.
- [ ] Antes de gestionar campañas, comprobar acceso a Ads Manager, cuenta y permisos del cliente, requisitos vigentes, honorarios, presupuesto y plan de medición.
- [ ] Concretar la oferta de prueba piloto: entregables, duración, criterios para continuar o detener y alcance del seguimiento. No hay campaña activada ni resultados propios acreditados.
- [ ] Comprobar el sitemap publicado con 24 páginas públicas, incluida `/chatgpt-ads.php`; la landing de campañas mantiene noindex y queda fuera del sitemap. Solicitar indexación de la página pública tras publicarla.

## 3. Google Ads: campañas propias de Soto Digital

- [ ] Completar facturación y datos del anunciante.
- [ ] Definir presupuesto mensual de anuncios propios, pendiente de respuesta del equipo.
- [ ] Configurar y comprobar la conversión de solicitud válida en Google Ads. GA4 ya recibe `generate_lead` como evento clave.
- [ ] Preparar palabras clave con el Planificador, negativas, anuncios, zonas y presupuesto por campaña.

Preferencias confirmadas: todos los servicios, toda España, sin especialización por sector ni exclusiones comerciales. Prioridades de inversión por decidir según recursos y demanda.

## 4. Vídeos y testimonios

- [x] Los cinco vídeos iniciales están grabados, optimizados, integrados en local y subidos a GitHub: presentación y proceso de contacto en home; Google Ads y Meta Ads en sus landings; diseño web en página pública y landing.
- [x] El equipo confirma publicados en Arsys los cinco vídeos iniciales. Publicación cerrada. No se solicitan de nuevo esas subidas.
- [ ] Comprobar que los cinco vídeos se reproducen al aparecer sin sonido y se pausan al salir/cambiar de pestaña; confirmar que los controles permiten activar sonido y pausar manualmente.
- [ ] Preparar vídeos de los demás servicios cuando haya material; ya no están pendientes los cinco iniciales.
- [ ] Recopilar testimonios de TecniRefinish y Cantabria Kebab con permiso de publicación.
- [ ] Incorporar resultados verificables y autorizados cuando existan. No inventar cifras ni atribuir resultados de campañas a proyectos sin evidencia.

No es necesario hacer nuevas fotos para mantener publicada la sección del equipo. El mensaje de trato directo ya está incorporado y subido a GitHub; su publicación en Arsys está pendiente de confirmar.

## 5. Pantalla LED

- [ ] Confirmar subida de los últimos textos y probar el recorrido de interés y su confirmación en producción.
- [ ] Resolver internamente financiación, disponibilidad, fecha, tarifas y condiciones de emisión antes de comercializar.

Preparado en local y GitHub: «Proyecto en preparación», formulario de interés específico y confirmación sin reserva ni pago. La necesidad de financiación no aparece en el texto público. Diseño y adaptación se concretan por separado.

## 6. Legal y privacidad

- [ ] Confirmar finalización de la constitución y completar datos registrales.
- [ ] Revisar proveedores y tratamientos definitivos, inventario de cookies y procedimiento de atención de derechos, incluyendo WhatsApp/IA y las futuras campañas.
- [ ] Ratificar o ajustar los 12 meses desde la última comunicación previstos para solicitudes sin contratación; definir también conservación de conversaciones de WhatsApp.
- [ ] Confirmar si Dealfront/Leadfeeder sigue desactivado.
- [ ] Si se decide enviar publicidad propia: preparar permiso opcional separado, registro y baja. La lectura de privacidad y la consulta por WhatsApp no implican alta en newsletters.

Datos confirmados: Soto Digital S.L., NIF B05897236, Polígono de Raos, Calle Galera 41, 39600 Maliaño, Cantabria. Derechos y privacidad: info@soto-digital.com. Últimos cambios legales anteriores confirmados subidos por el equipo. Instagram solo enlazado actualmente; futuras integraciones publicitarias pendientes de configurar.

## 7. Seguimiento SEO

- [ ] Entre el **3 y el 10 de diciembre de 2026**, comprobar en Search Console la indexación de `/blog/` y sus tres artículos. Solicitudes de indexación ya realizadas; no repetir diariamente.
- [ ] Comprobar después la indexación de la página pública de ChatGPT Ads cuando se publique y solicite.

No hay recordatorio automático creado. Google Business Profile sigue pospuesto: trabajo nacional por videollamada y visitas locales solo como posibilidad.

## Ya completado; no repetir

- Integración del formulario con Brevo e IA, correos, procesamiento periódico y `generate_lead` en GA4.
- Revisión previa de landings, protección .htaccess, consentimiento y copias diarias de leads del formulario con retención máxima de tres.
- Tres artículos del blog publicados; sitemap anterior de 22 URL enviado y cuatro indexaciones solicitadas. La versión local vigente tiene 24 URL públicas, incluido el artículo de ChatGPT Ads.
- Organización de mantenimiento: Rebeca responsable principal y Jónatan suplente; avisos a info@soto-digital.com y rebeca@soto-digital.com. Revisar que los nuevos procesos de WhatsApp queden cubiertos por esa organización.

Los estados anteriores se conservan en [el histórico](docs/pendientes-historico-2026-11-26.md). Este documento sustituye las listas y preguntas duplicadas anteriores.

## Mejora de la landing de Google Ads — 27 de noviembre

- [x] Preparados en local los bloques de propuesta concreta, tipos de campaña y encaje, trato directo y seguimiento orientado a decisiones, conservando estilos y anchos existentes.
- No se incluyen casos ni resultados de gestión de campañas: el equipo confirma que todavía no ha gestionado campañas para clientes. El ejemplo visual no se ha incorporado al no haberse solicitado en esta ronda.
- [ ] Subir `includes/campaign-content.php` y `includes/campaign-page.php` a Arsys y revisar la landing en móvil y escritorio. Frecuencia de seguimiento, entregables y formatos finales se acuerdan en cada propuesta.

## Sitemap y robots — revisión del 27 de noviembre

- [x] Sitemap regenerado y validado: 23 URL públicas únicas; incluye Email marketing y ChatGPT Ads. Las landings de `/campanas/` mantienen noindex y no se incluyen.
- [x] Robots revisado: permite el rastreo y referencia `https://soto-digital.com/sitemap.xml`; no bloquea la lectura de las directivas noindex.
- [x] Email marketing ya dispone de servicio en home/footer, página pública `/email-marketing.php` y landing `/campanas/email-marketing.php`. No requiere crear otra página.
- [ ] Subir las últimas versiones de `sitemap.xml`, `robots.txt` y los cambios de la landing de Google Ads a Arsys. Comprobar el sitemap publicado antes de reenviarlo en Search Console; no se confirma despliegue por actualizar los archivos locales.

## Contenido ampliado — 27 de noviembre

- [x] Recorrido multicanal explicado en Campañas y landings: descubrimiento, comprensión, contacto y seguimiento.
- [x] Meta Ads ampliado en página y landing con formatos ilustrativos, materiales, objetivos y atención de consultas.
- [x] Email marketing ampliado en página y landing con bienvenida, atención de solicitudes y recuperación de interés, diferenciando suscripción y consulta. No se activan automatizaciones reales por publicar estos ejemplos.
- [x] Equipo: perspectiva de trabajo con clientes y negocios propios y atención nacional, sin inventar funciones individuales ni motivos de fundación.
- [ ] Subir los archivos compartidos y `publicidad-digital.php`, y revisar móvil/escritorio. Si se desea una historia fundacional y funciones concretas de cada persona, falta que el equipo aporte esos datos.

## ChatGPT Ads — propuesta ampliada

- [x] Página pública y landing ampliadas en local: encaje, propuesta concreta, preparación de la web, responsabilidades, medición y criterios de continuidad. Aclarada independencia de respuestas y privacidad de conversaciones.
- [ ] Subir `chatgpt-ads.php`, `includes/campaign-services.php` y `includes/service-content-blocks.php` junto a las plantillas compartidas pendientes; revisar visualmente ambas páginas. No se han activado campañas, píxeles ni nuevas integraciones.

## SEO de ChatGPT Ads — 27 de noviembre

- [x] H1 de la página pública centrado en agencia/publicidad/ChatGPT Ads, enlace contextual desde Campañas y artículo de apoyo con enlaces de ida y vuelta. Firma Soto Digital y sin fechas visibles, como el resto del blog. Fuentes oficiales contrastadas.
- [x] Nuevo artículo local: `/blog/publicidad-chatgpt-antes-de-invertir.php`. Sitemap regenerado con 24 URL públicas; la landing de campañas sigue excluida por noindex.
- [ ] Subir página, artículo, datos/plantillas compartidas y sitemap a Arsys; comprobar canonical/indexabilidad en producción y solicitar indexación de las dos URL nuevas.
- [ ] Contrastar demanda de palabras clave en herramientas reales; no hay volúmenes ni posiciones acreditadas.

## Primer vídeo del equipo — 27 de noviembre

- [x] Presentación de Rebeca integrada en local en la home, antes de las fotos del equipo. MP4 H.264/AAC vertical 720 × 1280, duración aproximada de 60 segundos, 7,4 MB frente a 86 MB del original. Se conserva el contenido visual del vídeo, incluida su portada inicial.
- [x] Portada JPEG, controles, reproducción móvil, sin autoplay y `preload=none`. No se incorpora el vídeo general a las landings específicas.
- [x] Subida de este vídeo y su integración a Arsys confirmada por el equipo; sustituye la tarea de publicación anterior.
- [ ] Continúan pendientes los vídeos específicos de servicios.

- Vídeo de presentación: portada sustituida por el JPG aportado por el equipo. Inicio automático silenciado al estar al menos un 50 % visible, pausa al salir de pantalla o cambiar de pestaña; se respeta la pausa manual. Controles para activar sonido. Falta comprobar el comportamiento en navegador y publicar archivos/manifiesto actualizados. Esta preferencia sustituye el anterior comportamiento sin reproducción automática.

- Preferencia definitiva del vídeo: intentar inicio con sonido al entrar en pantalla, sin atributo muted ni alternativa silenciada. El navegador puede bloquear el autoplay con audio; en ese caso se requiere pulsar reproducir. Se mantienen pausa fuera de pantalla y controles de volumen. Sustituye la preferencia anterior de inicio silenciado.

- Reproductor definitivo: portada con botón «Conoce a Soto Digital ▶»; reproducción con audio mediante clic, sin autoplay. Pausa al salir de pantalla o cambiar de pestaña; el visitante puede reanudar desde los controles o el botón. Esta decisión sustituye los intentos anteriores de autoplay. Pendiente revisión visual y subida de archivos/CSS/JS/manifiesto a Arsys.

- Preferencia vigente restaurada: reproducción automática silenciada al aparecer al menos un 50 % del vídeo, pausa al salir/cambiar de pestaña, controles nativos y portada aportada. Retirado el botón superpuesto; sonido activable desde controles. Sustituye las alternativas anteriores.

## Vídeo: qué pasa cuando contactas

- [x] Integrado en local junto al formulario de la home, con portada aportada, MP4 vertical optimizado, controles y carga bajo demanda. Se inicia al pulsar con sonido y se pausa fuera de pantalla; la presentación del equipo conserva su reproducción automática silenciada.
- [x] Subida de este vídeo y su integración a Arsys confirmada por el equipo; sustituye la tarea de publicación anterior.

- Ajuste vigente del segundo vídeo: mismo comportamiento que la presentación, inicio automático silenciado al estar al menos un 50 % visible, pausa al salir o cambiar de pestaña y audio activable desde controles. Sustituye el inicio manual indicado anteriormente.

## Vídeo de Google Ads — 27 de noviembre

- [x] Preparada integración local en `/campanas/google-ads.php`, después del alcance de gestión y antes de la propuesta: portada aportada, MP4 vertical optimizado, reproducción automática silenciada al aparecer y pausa fuera de pantalla. No se solicitan archivos de subtítulos inexistentes.
- [x] Subida de este vídeo y su integración a Arsys confirmada por el equipo; sustituye la tarea de publicación anterior.

## Vídeo 4: Instagram y Facebook Ads — 27 de noviembre

- [x] Integración preparada en local en `/campanas/meta-ads.php`, con portada aportada y MP4 vertical optimizado. Reproducción automática silenciada al aparecer, pausa al salir y sonido activable desde controles.
- [x] Subida de este vídeo y su integración a Arsys confirmada por el equipo; sustituye la tarea de publicación anterior.
- Vídeo de diseño web aportado posteriormente; siguen pendientes los demás vídeos de servicios aún no aportados.

## Vídeo 5: Diseño web — 27 de noviembre

- [x] Preparada integración en página pública `/diseno-web.php` y landing `/campanas/diseno-web.php`, con MP4 vertical optimizado y portada aportada. Mismo comportamiento que los otros: reproducción automática silenciada al aparecer y pausa al salir/cambiar de pestaña.
- [x] Subida de este vídeo y su integración a Arsys confirmada por el equipo; sustituye la tarea de publicación anterior.
- Los cinco vídeos iniciales ya se han aportado: presentación, proceso de contacto, Google Ads, Meta Ads y diseño web. Los vídeos de los demás servicios siguen pendientes.

## Estado vigente de publicación — última revisión

- [x] Los cinco vídeos iniciales y sus integraciones están en GitHub. Último commit de vídeo de diseño web: `9957954`. No repetir grabación ni conversión de esos archivos.
- [x] Publicación de las cinco incorporaciones audiovisuales confirmada por el equipo. Subir siempre CSS/JS versionados y `includes/asset-manifest.php` juntos en futuros cambios.
- [ ] Confirmar el botón flotante de WhatsApp en producción con el número **+34 640 869 847**.
- [x] Sitemap regenerado y validado con 24 URL públicas; robots permite su rastreo y la lectura del noindex de las landings. Los vídeos no crean páginas públicas adicionales.
- [ ] Subir `sitemap.xml` y `robots.txt` vigentes a Arsys. Si no se ha hecho todavía, solicitar en Search Console la indexación de `/chatgpt-ads.php` y `/blog/publicidad-chatgpt-antes-de-invertir.php`; se dieron instrucciones, pero no consta confirmación de estas solicitudes.

Las notas cronológicas anteriores sobre reproducción manual o grabaciones pendientes quedan sustituidas por este estado: los cinco vídeos usan reproducción automática silenciada al aparecer, con controles nativos y pausa al salir.

## Confirmaciones del equipo — cierre de publicación

- [x] Los cinco vídeos iniciales están publicados en Arsys: presentación, proceso de contacto, Google Ads, Instagram/Facebook Ads y diseño web. No queda pendiente grabarlos, convertirlos, hacer commit ni publicarlos.
- [x] Página `/campanas/gracias.php` y sus retoques probados por el equipo en producción. Revisión de la página de gracias cerrada por confirmación del equipo. No se atribuyen pruebas independientes adicionales.
- Las casillas históricas de subida de estos cinco vídeos y prueba de gracias quedan sustituidas por estas confirmaciones. Solo se mantienen como tarea audiovisual futura los vídeos de servicios todavía no aportados; la publicación de estos cinco no confirma de forma independiente cada detalle de reproducción en todos los navegadores.

## Limpiezas Ahora — 29 de noviembre de 2026

- [x] Proyecto web incorporado en local al portfolio ampliado, sin aumentar las tres tarjetas iniciales de la home. Ficha `/proyecto-limpiezas-ahora.php`, enlace a la web y logo real.
- [ ] Recibir testimonio autorizado de Limpiezas Ahora. El bloque de la ficha indica «Pendiente de recibir el testimonio del cliente»; no se publica una cita inventada ni cifras de resultados.
- [x] Web accesible en la segunda revisión; logo real descargado y portada provisional sustituida. Ficha completada con estructura y contacto observados.
- [x] Ficha ampliada con reto, identidad de marca, trabajo y resultado tangible, según el contexto del equipo. Galería con dos imágenes reales descargadas de la web del proyecto, sin presentarlas como capturas de pantalla.
- [ ] Revisar y subir ficha, datos de proyectos, plantilla compartida, logo y galería a Arsys. Sitemap regenerado con 25 páginas públicas.

- Limpiezas Ahora: segunda comprobación correcta (HTTP 200); logo real y descripción revisados. El testimonio sigue pendiente y no se publican métricas de resultados.

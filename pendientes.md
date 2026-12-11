# Pendientes de Soto Digital

Actualizado el **11 de diciembre de 2026**.

## Vídeos

- [ ] Grabar el vídeo de marketing de contenidos.
- [ ] Grabar el vídeo general de campañas de publicidad.
- [ ] Grabar el vídeo de la pantalla LED prevista frente a la ITV de Raos, en Maliaño. Explicar dónde irá, su formato de 6 × 3 metros y cómo pedir información para anunciarse.
- [ ] Revisar en móvil y escritorio que los vídeos publicados arrancan silenciados al entrar en pantalla, se pausan al salir o cambiar de pestaña y permiten activar el sonido.

### Vídeos del blog

Cada entrada del blog debe llevar su propio vídeo. Queda grabar e incorporar uno en cada artículo.

- [ ] [Mi web recibe visitas, pero nadie me contacta](https://soto-digital.com/blog/mi-web-recibe-visitas-pero-no-contactos.php).
- [ ] [Qué necesitas antes de invertir en Google Ads](https://soto-digital.com/blog/antes-de-invertir-en-google-ads.php).
- [ ] [SEO o Google Ads: por dónde empezar según tu negocio](https://soto-digital.com/blog/seo-o-google-ads-por-donde-empezar.php).
- [ ] [Publicidad en ChatGPT: qué valorar antes de invertir](https://soto-digital.com/blog/publicidad-chatgpt-antes-de-invertir.php).
- [ ] [Qué publicar en la web de tu negocio cuando no sabes qué escribir](https://soto-digital.com/blog/que-publicar-en-la-web-de-tu-negocio.php).

## Web y publicación en Arsys

- [ ] Publicar los ajustes recientes de páginas de servicios y landings con `includes/asset-manifest.php` y los recursos versionados. Revisar en móvil y escritorio la maquetación, los vídeos y los formularios, incluidas las páginas de Google Ads y ChatGPT Ads.
- [ ] Publicar la entrada sobre qué publicar en la web de tu negocio y subir el `sitemap.xml` y `robots.txt` actualizados.
- [ ] Añadir al carrusel de testimonios los indicadores de posición y un botón independiente de detenerlo. Comprobar la rotación, los controles y los enlaces a las fichas en móvil y escritorio.
- [ ] Incorporar a las fichas los resultados de clientes que se puedan verificar y cuenten con autorización para publicarlos.
- [ ] Ajustar `tools/tests/audit-static.py` para que la comprobación de recursos respete la retención de versiones en uso. El test admite dos versiones y actualmente hay tres de `css/site.css` y `css/site-services.css`.

## WhatsApp y Brevo

- [ ] Revisar las preguntas repetidas y la demora en la cola de WhatsApp. En la última prueba el primer «sí» tardó algo más de cuatro minutos en procesarse.
- [ ] Completar una prueba interna desde el formulario web y comprobar el contacto enlazado, la etapa, el origen, el propietario y una sola tarea de SD-01 por oportunidad.
- [ ] Cotejar nombre, apellidos, teléfono y campos de cualificación en los contactos de ambos canales. Verificar que reprocesar la misma solicitud conserva el recuento de tarjetas, correos y tareas.
- [ ] Verificar que llegan los avisos por correo cuando fallan el cron de WhatsApp o las pruebas automáticas de GitHub. Revisar que el mantenimiento de WhatsApp queda cubierto por Rebeca y Jónatan.
- [ ] Comprobar que la medición distingue un clic en WhatsApp de una solicitud confirmada.

## Google Ads

- [ ] Completar la facturación y los datos del anunciante.
- [ ] Definir el presupuesto mensual y los servicios que se anunciarán primero.
- [ ] Configurar y probar la conversión de solicitud válida en Google Ads.
- [ ] Preparar palabras clave, negativas, anuncios, zonas y presupuesto para cada campaña.

## ChatGPT Ads

- [ ] Contrastar la demanda de palabras clave con datos disponibles.
- [ ] Comprobar el campo `SERVICIO_INTERES` en Brevo. Añadir la opción «ChatGPT Ads» si el atributo es de categoría y falta esa opción. Verificar servicio, puntuación, resumen de IA y correos con una solicitud interna.
- [ ] Verificar acceso a Ads Manager, requisitos, cuenta y permisos del cliente antes de gestionar campañas.
- [ ] Definir la prueba piloto con entregables, duración, honorarios, presupuesto, medición, seguimiento y criterios para continuar o detenerla.

## Pantalla LED de Raos

- [ ] Cotejar los textos de la rama `landing-pantalla` con los publicados en Arsys y probar el formulario de interés y su confirmación.
- [ ] Concretar financiación, disponibilidad, fecha de instalación, tarifas y condiciones de emisión antes de comercializar la pantalla.

## SEO

- [ ] Revisar en Search Console que Google lee el sitemap publicado y comprobar la indexación de `/blog/` y sus tres artículos originales.
- [ ] Comprobar la indexación de `/chatgpt-ads.php` y `/blog/publicidad-chatgpt-antes-de-invertir.php`. Solicitarla si falta la solicitud correspondiente.
- [ ] Solicitar en Search Console la indexación de `/blog/que-publicar-en-la-web-de-tu-negocio.php` tras publicarla en Arsys.

## Legal y privacidad

- [ ] Confirmar el estado de la constitución y completar los datos registrales en la web.
- [ ] Revisar proveedores, tratamientos, cookies y procedimientos de atención de derechos, incluidos WhatsApp, el aviso de IA y las futuras campañas.
- [ ] Ratificar o ajustar los 12 meses de conservación de solicitudes sin contratación. Definir conservación, acceso, copias y borrado de conversaciones de WhatsApp.
- [ ] Confirmar si Dealfront/Leadfeeder sigue desactivado.
- [ ] Si se decide enviar publicidad propia, preparar el permiso separado, su registro y la opción de baja.

<?php
$pageTitle = 'Política de privacidad | Soto Digital';
$pageDescription = 'Información sobre el tratamiento de solicitudes, proveedores, IA, conservación y derechos de protección de datos en Soto Digital S.L.';
$canonicalPath = '/privacidad.php';
include 'includes/header.php';
?>
<main id="contenido" class="legal-page">
<section class="legal-hero"><div class="container">
    <nav class="blog-breadcrumb" aria-label="Ruta de navegación"><a href="/">Inicio</a><span aria-hidden="true"> / </span><span>Información legal</span><span aria-hidden="true"> / </span><span aria-current="page">Privacidad</span></nav>
    <span class="section-subtitle">INFORMACIÓN LEGAL</span>
    <h1>Política de <span>privacidad</span></h1>
</div></section>
<section class="legal-section"><div class="container legal-container">
<p class="legal-intro">Soto Digital S.L. trata tus datos para atender las solicitudes que nos diriges y gestionar los servicios que contrates. Aquí explicamos qué información utilizamos y cómo puedes ejercer tus derechos.</p>
<h2>Responsable del tratamiento</h2>
<div class="company-data-box"><ul>
<li><strong>Responsable:</strong> Soto Digital S.L.</li>
<li><strong>NIF:</strong> B05897236</li>
<?php /* {{REGISTRO_MERCANTIL}}: hidden until supplied by the company. */ $registration=campaign_config('SOTO_REGISTRO_MERCANTIL'); if($registration): ?><li><strong>Datos registrales:</strong> <?= htmlspecialchars($registration,ENT_QUOTES,'UTF-8') ?></li><?php endif; ?>
<li><strong>Domicilio:</strong> Calle Galera 41, Polígono de Raos, 39600 Maliaño, Cantabria, España.</li>
<li><strong>Contacto para privacidad:</strong> <a href="mailto:info@soto-digital.com">info@soto-digital.com</a>.</li>
</ul></div>
<h2 id="solicitudes-propuesta">Solicitudes de propuesta</h2>
<p>El cuestionario de la home y las páginas de campaña recoge nombre y apellidos, email, sector, objetivo, inversión orientativa y plazo para empezar. La empresa o negocio es opcional. El móvil es opcional por defecto y se indica si se exige en una configuración concreta. La URL del negocio y el contexto adicional también son opcionales. También podemos recibir información si escribes a nuestros correos de contacto. Evita incluir datos sensibles o datos de otras personas que no sean necesarios para tu consulta.</p>
<p>Utilizamos esta información para atender tu petición, preparar la revisión inicial y una posible propuesta y contactar contigo por email o teléfono. La base jurídica es la aplicación de medidas precontractuales solicitadas por ti (artículo 6.1.b del RGPD), cuando corresponda a una solicitud sobre nuestros servicios. Si actúas en representación de una empresa, la gestión de los datos de contacto profesional se fundamenta, cuando proceda, en el interés legítimo de mantener esa relación con la entidad (artículo 6.1.f del RGPD).</p>
<p>La casilla del formulario confirma que has leído esta información. No te suscribe a newsletters ni autoriza campañas de publicidad. Si en el futuro se ofrece una suscripción, se solicitará de forma separada.</p>
<p>Registramos la fecha, servicio, página desde la que se inicia el formulario (sin parámetros ni fragmentos), versión de la información facilitada y los parámetros de origen que acompañen al enlace, como UTM o identificadores de clic, para gestionar la solicitud y conocer su procedencia. El envío del formulario no incorpora un historial completo de navegación. La medición adicional de visitas y anuncios requiere la elección correspondiente en el panel de cookies.</p>
<h2>Puntuación de solicitudes y asistencia de IA</h2>
<p>Las respuestas del cuestionario permiten calcular una puntuación de 0 a 10 y una prioridad comercial. Esta clasificación orienta la revisión del equipo; no rechaza por sí sola clientes ni produce decisiones exclusivamente automatizadas con efectos jurídicos o de importancia similar.</p>
<p>Está prevista la integración de Claude, de Anthropic, para proponer un resumen interno y un siguiente paso. Cuando se configure, recibirá únicamente sector, objetivo, rango de inversión, urgencia, existencia de web, servicio y puntuación. No enviamos al modelo el nombre, email, móvil, URL del negocio, mensaje libre, IP del visitante ni identificadores de campaña. El equipo revisa las sugerencias antes de actuar.</p>
<h2>Seguridad y prevención de abusos</h2>
<p>Utilizamos sesiones para validar el formulario y evitar duplicados. La integración antispam prevista es Cloudflare Turnstile. Para limitar intentos se conserva un identificador derivado de la IP mediante HMAC, sin guardar la IP original en esa tabla, con una ventana de una hora. Los registros vencidos se eliminan al recibir nuevas solicitudes o al ejecutar la tarea de mantenimiento.</p>
<p>El campo trampa, los nombres sin letras y determinados dominios de email temporal pueden provocar el descarte automático de una solicitud como medida antispam. Si tienes dificultades, puedes utilizar el email de contacto. El hosting y los proveedores pueden mantener sus propios registros de seguridad conforme a sus condiciones. La prevención del abuso y la protección del servicio se basan en el interés legítimo de mantener su seguridad, sin perjuicio de las reglas de cookies aplicables.</p>
<h2>Acceso a los datos y proveedores</h2>
<p>El acceso interno a las solicitudes queda limitado al personal autorizado de Soto Digital S.L. No está previsto dar acceso comercial a colaboradores externos. Los proveedores necesarios pueden tratar información dentro del alcance de sus servicios y contratos; no implica que los datos sean de acceso público.</p>
<div class="company-data-box"><ul>
<li><strong>Arsys:</strong> proveedor de alojamiento confirmado para la web y el almacenamiento asociado contratado.</li>
<li><strong>Brevo:</strong> integración prevista para gestionar contactos de solicitudes y enviar el aviso al equipo y el agradecimiento al interesado. No se añaden automáticamente a listas de newsletters.</li>
<li><strong>Anthropic (Claude API):</strong> resumen y sugerencias a partir de los datos limitados indicados arriba.</li>
<li><strong>Cloudflare Turnstile:</strong> verificación antispam del formulario.</li>
<li><strong>Google Analytics y Google Ads:</strong> medición de visitas y solicitudes cuando se configuren y se otorgue el permiso correspondiente. No enviamos el contenido del formulario en los eventos de medición.</li>
<li><strong>Leadfeeder/Dealfront:</strong> identificación empresarial prevista, con permiso específico, según se explica a continuación.</li>
</ul></div>
<p>Las integraciones están preparadas y su activación efectiva depende de la configuración de las cuentas. Antes de activarlas deben concretarse los contratos de tratamiento, las entidades prestadoras, la conservación y las garantías de las transferencias internacionales aplicables a los servicios contratados. No se presume que todos los datos se alojen exclusivamente en la Unión Europea.</p>
<p>Si corresponde realizar transferencias fuera del Espacio Económico Europeo, deberán contar con un mecanismo válido, como una decisión de adecuación o cláusulas contractuales tipo y las medidas adicionales necesarias. Puedes solicitar información sobre los destinatarios y garantías aplicables en info@soto-digital.com.</p>
<h2 id="identificacion-empresarial">Identificación de empresas visitantes</h2>
<p>Está previsto utilizar Leadfeeder/Dealfront para intentar reconocer la empresa asociada a algunas visitas y conocer el interés en nuestros servicios. Puede tratar la IP, información del navegador y dispositivo, páginas consultadas, origen y fechas de navegación. No garantiza identificar todas las empresas ni a la persona concreta que visita la web.</p>
<p>Esta integración permanece desactivada hasta configurar la cuenta. Solo cargaremos el rastreador tras aceptar «Identificación empresarial» en el panel de cookies; la base utilizada para este seguimiento es el consentimiento. Puedes retirarlo desde «Configurar Cookies», sin impedir que navegues o envíes una solicitud. Retirarlo detiene el seguimiento futuro, pero no elimina automáticamente datos ya enviados; puedes solicitar su supresión cuando corresponda.</p>
<h2>Plazos de conservación</h2>
<p>Las solicitudes que no den lugar a contratación se conservarán como máximo durante 12 meses desde la última comunicación. Este plazo alcanza también a los identificadores de atribución (UTM, gclid, gbraid y wbraid) asociados a esa solicitud. Después se eliminarán o anonimizarán, salvo que deban conservarse bloqueadas para atender responsabilidades o una obligación legal. Si se inicia una relación contractual, se aplicarán los plazos necesarios para prestarla y cumplir las obligaciones legales que correspondan.</p>
<p>La conservación en herramientas, copias de seguridad y registros de seguridad debe ajustarse a sus finalidades y configuración. Los plazos efectivos de los rastreadores se concretarán al activar las cuentas y se documentarán en la política de cookies; el plazo de 12 meses de solicitudes no se aplica automáticamente a todos los datos técnicos.</p>
<h2>Tus derechos</h2>
<p>Puedes solicitar acceso, rectificación, supresión, oposición, limitación y portabilidad cuando procedan, escribiendo a <a href="mailto:info@soto-digital.com">info@soto-digital.com</a>. Si el tratamiento depende de tu consentimiento, puedes retirarlo sin afectar a la licitud del tratamiento previo. Solo se solicitará información adicional para verificar tu identidad cuando sea necesaria.</p>
<p>Puedes presentar una reclamación ante la <a href="https://www.aepd.es/" target="_blank" rel="noopener noreferrer">Agencia Española de Protección de Datos</a> si consideras que el tratamiento vulnera tus derechos.</p>
<h2>Enlaces externos y más información</h2>
<p>Los enlaces a perfiles externos, como Instagram, te llevan a servicios con sus propias políticas. Puedes consultar también nuestra <a href="/cookies.php">política de cookies</a>.</p>
<ul class="policy-links">
<li><a href="https://www.arsys.es/legal" target="_blank" rel="noopener noreferrer">Información legal de Arsys</a></li>
<li><a href="https://www.brevo.com/legal/privacypolicy/" target="_blank" rel="noopener noreferrer">Privacidad de Brevo</a></li>
<li><a href="https://www.anthropic.com/legal/privacy" target="_blank" rel="noopener noreferrer">Privacidad de Anthropic</a></li>
<li><a href="https://www.cloudflare.com/privacypolicy/" target="_blank" rel="noopener noreferrer">Privacidad de Cloudflare</a></li>
<li><a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Privacidad de Google</a></li>
<li><a href="https://www.dealfront.com/privacy-notice/" target="_blank" rel="noopener noreferrer">Privacidad de Dealfront</a></li>
</ul>
<nav class="legal-related" aria-label="Otros textos legales"><h2>Otros textos legales</h2><ul><li><a href="/aviso-legal.php">Aviso legal</a></li><li><a href="/cookies.php">Política de cookies</a></li></ul></nav>
</div></section></main>
<?php include 'includes/footer.php'; ?>

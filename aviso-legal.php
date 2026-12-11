<?php
$pageTitle = 'Aviso legal | Soto Digital';
$pageDescription = 'Consulta los datos del titular de Soto Digital, las condiciones de uso del sitio web y la información sobre propiedad intelectual y responsabilidades.';
$canonicalPath = '/aviso-legal.php';
include 'includes/header.php';
?>

<main id="contenido" class="legal-page">
<section class="legal-hero"><div class="container">
    <nav class="blog-breadcrumb" aria-label="Ruta de navegación"><a href="/">Inicio</a><span aria-hidden="true"> / </span><span>Información legal</span><span aria-hidden="true"> / </span><span aria-current="page">Aviso legal</span></nav>
    <span class="section-subtitle">INFORMACIÓN LEGAL</span>
    <h1>Aviso <span>legal</span></h1>
</div></section>
<section class="legal-section"><div class="container legal-container">
        <p class="legal-intro">
            En cumplimiento con el deber de información recogido en la Ley 34/2002, de 11 de julio, de Servicios de la Sociedad de la Información y del Comercio Electrónico (LSSI-CE), se facilitan a continuación los datos identificativos del titular de este sitio web.
        </p>

        <div class="company-data-box">
            <ul>
                <li><strong>Titular:</strong> Soto Digital S.L.</li>
                <li><strong>NIF:</strong> B05897236</li>
<?php /* {{REGISTRO_MERCANTIL}}: hidden until supplied by the company. */ $registration=campaign_config('SOTO_REGISTRO_MERCANTIL'); if($registration): ?><li><strong>Datos registrales:</strong> <?= htmlspecialchars($registration,ENT_QUOTES,'UTF-8') ?></li><?php endif; ?>
                <li><strong>Dirección:</strong> Calle Galera 41, Polígono de Raos, 39600 Maliaño, Cantabria, España</li>
                <li><strong>Email:</strong> <a href="mailto:rebeca@soto-digital.com">rebeca@soto-digital.com</a></li>
                <li><strong>Instagram:</strong> <a href="https://instagram.com/sotodigital" target="_blank" rel="noopener noreferrer">@sotodigital</a></li>
            </ul>
        </div>

        <h2>Objeto</h2>
        <p>
            El presente sitio web tiene por objeto ofrecer información sobre los servicios de Soto Digital, incluyendo diseño web, redes sociales, branding, SEO y SEM, campañas publicitarias, email marketing, marketing de contenidos y publicidad exterior en pantalla LED.
        </p>

        <h2>Condiciones de uso</h2>
        <p>
            El acceso y uso de esta web atribuye la condición de usuario e implica la aceptación de las condiciones aquí recogidas. El usuario se compromete a hacer un uso adecuado del contenido y a no emplearlo para actividades ilícitas o contrarias a la buena fe.
        </p>

        <h2>Propiedad intelectual e industrial</h2>
        <p>
            Todos los contenidos del sitio web, incluyendo textos, imágenes, logotipos, diseño gráfico, estructura, código fuente y demás elementos, son titularidad de Soto Digital o de terceros que han autorizado su uso, y están protegidos por la normativa de propiedad intelectual e industrial.
        </p>
        <p>
            Queda prohibida la reproducción, distribución, transformación o comunicación pública, total o parcial, sin la autorización previa y expresa del titular.
        </p>

        <h2>Responsabilidad</h2>
        <p>
            Soto Digital no se responsabiliza de los errores u omisiones en los contenidos, ni de los daños derivados del uso de la web, ni de la actuación de terceros enlazados o integrados en el sitio.
        </p>

        <h2>Enlaces a terceros</h2>
        <p>
            Este sitio web puede contener enlaces a páginas o servicios externos. Soto Digital no se responsabiliza del contenido, disponibilidad o políticas de privacidad de dichos sitios.
        </p>

        <h2>Legislación aplicable</h2>
        <p>
            El presente aviso legal se rige íntegramente por la legislación española.
        </p>
    <nav class="legal-related" aria-label="Otros textos legales"><h2>Otros textos legales</h2><ul><li><a href="/privacidad.php">Política de privacidad</a></li><li><a href="/cookies.php">Política de cookies</a></li></ul></nav>
</div>
</section>
</main>

<?php include 'includes/footer.php'; ?>
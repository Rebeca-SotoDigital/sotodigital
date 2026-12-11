<?php
require __DIR__ . '/includes/campaign-context.php';
$slug = 'estrategia-digital';
$pageTitle = 'Agencia de marketing digital para empresas | Soto Digital';
$pageDescription = 'Diseño web, redes sociales, SEO, publicidad, email marketing y contenidos para empresas. Pide una propuesta gratuita de Soto Digital.';
$canonicalPath = '/';
$includeLocalBusiness = true;
include 'includes/header.php';
?>
<main id="contenido" class="home-page">
<div class="hero-hold">
<section id="hero" class="new-hero">
    <div class="container">
        <div class="hero-copy">
            <span class="hero-context">Marketing digital y diseño web para empresas</span>
            <h1>Webs y campañas para recibir <span>más consultas.</span></h1>
            <p>Creamos la web, las campañas y la imagen que tu negocio necesita para que más gente te conozca y te escriba.</p>
            <div class="hero-buttons">
                <a href="#diagnostico" class="btn"><?= SOTO_PROPOSAL_CTA ?></a>
            </div>
        </div>
        <?php /* Real captures of three projects; desktop only, lazy so the headline stays the first paint. */ ?>
        <a class="hero-showcase" href="#proyectos" aria-label="Ver proyectos: webs de TecniRefinish, Soto Wash y Why Not">
            <span class="showcase-window showcase-back">
                <img src="/img/optimized/projects/soto-wash/portada-desktop.webp" width="1280" height="808" alt="" loading="lazy" decoding="async">
            </span>
            <span class="showcase-window showcase-front">
                <img src="/img/optimized/projects/tecnirefinish/portada-desktop.webp" width="1280" height="808" alt="" loading="lazy" decoding="async">
            </span>
            <span class="showcase-phone">
                <img src="/img/optimized/projects/why-not/portada-movil.webp" width="390" height="844" alt="" loading="lazy" decoding="async">
            </span>
        </a>
    </div>
</section>
</div>
<section id="soluciones">
    <div class="container">
        <div class="section-heading"><div><span class="section-subtitle">Tu objetivo</span><h2>¿Dónde estás? <span class="muted-heading">¿A dónde quieres llegar?</span></h2></div></div>
        <div class="solutions-grid">
            <a class="solution-card solution-dark" href="<?= $escape(SOTO_SERVICES['servicio-visibilidad'][1]) ?>">
                <h3>Quiero que<br> <strong>me conozcan</strong></h3>
                <p>Una presencia bien cuidada<br> en redes y buscadores para<br> que más gente te encuentre.</p>
            </a>
            <a class="solution-card solution-dark" href="<?= $escape(SOTO_SERVICES['servicio-publicidad'][1]) ?>">
                <h3>Quiero<br> <strong>más consultas</strong></h3>
                <p>Una web clara y campañas<br> para llegar a quien te busca<br> y conseguir más consultas.</p>
            </a>
            <a class="solution-card solution-dark" href="<?= $escape(SOTO_SERVICES['servicio-marca'][1]) ?>">
                <h3>Quiero destacar<br> con mi <strong>marca</strong></h3>
                <p>Una identidad reconocible<br> que muestre cómo trabajas<br> y dé confianza al conocerte.</p>
            </a>
        </div>
    </div>
</section>
<section id="servicios" class="bg-soft">
    <div class="container">
        <div class="section-heading"><div><span class="section-subtitle">Qué hacemos</span><h2>Servicios</h2></div></div>
        <div class="service-list">
            <?php foreach (SOTO_SERVICES as $id => $entry): ?>
                <?php if (!isset($entry[2])) continue; ?>
                <a class="service-row" id="<?= $escape($id) ?>" href="<?= $escape($entry[1]) ?>" aria-labelledby="<?= $escape($id) ?>-titulo">
                    <?php $title = [
                        'servicio-web' => ['Webs', ' que abren puertas'],
                        'servicio-email-marketing' => ['Emails', ' que mantienen el contacto'],
                        'servicio-marketing-contenidos' => ['Contenido', ' que aporta valor'],
                    ][$id] ?? [$entry[0], $entry[2]]; ?>
                    <h3><span class="service-card-link"><span id="<?= $escape($id) ?>-titulo"><strong><?= $escape($title[0]) ?></strong><?= $escape($title[1]) ?></span><span class="service-card-more" aria-hidden="true">Ver más</span></span></h3>
                    <p><?= $escape($entry[3]) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="service-note"><p>¿No sabes cuál necesitas? Lo vemos juntos.</p><a class="btn" href="#diagnostico"><?= SOTO_PROPOSAL_CTA ?></a></div>
    </div>
</section>
<section id="diagnostico" class="bg-soft">
    <div class="container campaign-split">
        <div><span class="section-subtitle">Propuesta gratuita</span><h2>¿Qué puede mejorar en tu negocio?</h2><p>Respóndenos a unas preguntas y te enviamos una propuesta gratuita y sin compromiso.</p>
        <figure class="contact-process-video">
            <h3>¿Qué pasa cuando contactas con nosotros?</h3>
            <video controls muted playsinline preload="none" width="720" height="1280" data-viewport-video poster="/img/videos/que-pasa-cuando-contactas-portada.jpg" aria-label="Rebeca explica qué pasa después de contactar con Soto Digital">
                <source src="/img/videos/que-pasa-cuando-contactas.mp4" type="video/mp4">
                Tu navegador no permite reproducir el vídeo. <a href="/img/videos/que-pasa-cuando-contactas.mp4">Ver qué pasa después de contactar</a>.
            </video>
            <figcaption>Rebeca te explica el siguiente paso. Activa el sonido desde los controles para escucharla.</figcaption>
        </figure></div>
        <?php include __DIR__ . '/includes/campaign-form.php'; ?>
    </div>
</section>
<?php $projectFilter = 'all'; $projectPreviewLimit = 3; include __DIR__ . '/includes/project-section.php'; ?>
<section id="pantalla">
    <div class="container led-layout">
        <div class="led-photo led-recreation">
            <img src="/img/optimized/pantalla-led-recreacion-693.webp"
                 srcset="/img/optimized/pantalla-led-recreacion-420.webp 420w, /img/optimized/pantalla-led-recreacion-693.webp 693w"
                 sizes="(max-width: 700px) 100vw, 50vw" width="693" height="595"
                 alt="Recreación de la pantalla LED frente a la ITV del Polígono de Raos" loading="lazy">
        </div>
        <div class="led-copy">
            <span class="section-subtitle">Publicidad exterior</span>
            <h2>Pantalla <strong>LED</strong></h2>
            <p>Proyecto de publicidad exterior en una pantalla de <strong>6 × 3 metros</strong> en el Polígono de Raos, en Maliaño, Cantabria, frente a la ITV.</p>
            <p>Un soporte previsto para dar a conocer tu negocio o comunicar novedades en la zona. Podemos valorar el diseño o la adaptación de tu anuncio.</p>
            <p>Proyecto en preparación. Te informaremos cuando esté disponible. <a href="/pantalla-led-raos.php">Más detalles sobre la pantalla LED</a>.</p>
            <a class="btn btn-nav" href="/pantalla-led-raos.php#solicitud">Quiero información cuando esté disponible</a>
        </div>
    </div>
</section>
<section id="proceso" class="process-section">
    <div class="container">
        <div class="section-heading"><div><span class="section-subtitle">Cómo trabajamos</span><h2>Un equipo contigo. Un plan para avanzar.</h2></div></div>
        <div class="process-grid">
            <article><h3>1. Primero, tu negocio.</h3><p>Nos cuentas dónde estás, qué necesitas y qué quieres conseguir.</p></article>
            <article><h3>2. Un camino claro.</h3><p>Definimos las acciones, los servicios y una propuesta ajustada a tus objetivos.</p></article>
            <article><h3>3. Lo hacemos realidad.</h3><p>Creamos, ponemos en marcha y te acompañamos para seguir mejorando.</p></article>
        </div>
    </div>
</section>
<section id="contacto" class="contact-section">
    <div class="container">
        <span class="section-subtitle">El siguiente paso</span>
        <h2>Hagamos que <span><strong>pase algo.</strong></span></h2>
        <p>Dinos dónde estás, cuéntanos qué buscas y nosotros te ayudamos a llegar.</p>
        <a href="#diagnostico" class="btn btn-accent"><?= SOTO_PROPOSAL_CTA ?></a>
    </div>
</section>
<?php $showTeamPresentation = true; include __DIR__.'/includes/team-section.php'; ?>
<?php
$testimonialProjects = array_filter($projectItems, static function ($project) use ($projectDetails) {
    return $project['kind'] === 'Cliente' && !empty($projectDetails[$project['theme']]['testimonial']);
});
$hasMoreTestimonials = count($testimonialProjects) > 2;
if ($testimonialProjects):
?>
<section id="testimonios" class="testimonials-section" aria-labelledby="testimonios-titulo">
    <div class="container testimonials-layout">
        <div><span class="section-subtitle">Opiniones de clientes</span><h2 id="testimonios-titulo">Lo que dicen nuestros clientes</h2></div>
        <div class="testimonials-viewport">
            <div class="testimonials-list<?= $hasMoreTestimonials ? ' testimonials-track' : '' ?>"<?= $hasMoreTestimonials ? ' id="testimonios-lista" tabindex="0"' : '' ?>>
                <?php foreach ($testimonialProjects as $testimonialProject): ?>
                    <?php
                    $testimonialCase = $projectDetails[$testimonialProject['theme']];
                    $testimonialLogo = $testimonialCase['cover'] ?? null;
                    ?>
                    <figure class="testimonial">
                        <span class="testimonial-mark" aria-hidden="true">“</span>
                        <blockquote class="testimonial-text"><p><?= $escape($testimonialCase['testimonial']) ?></p></blockquote>
                        <figcaption>
                            <?php if ($testimonialLogo): ?>
                                <img class="testimonial-logo" src="/img/optimized/projects/<?= $escape($testimonialLogo['file']) ?>"
                                     width="<?= (int) $testimonialLogo['width'] ?>" height="<?= (int) $testimonialLogo['height'] ?>"
                                     alt="" loading="lazy" decoding="async">
                            <?php endif; ?>
                            <a href="/<?= $escape($testimonialCase['slug']) ?>.php"><?= $escape($testimonialCase['testimonialAuthor'] ?? $testimonialProject['name']) ?></a>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
            <?php if ($hasMoreTestimonials): ?>
                <div class="testimonials-controls" role="group" aria-label="Controles de los testimonios" data-testimonials-controls hidden>
                    <button type="button" aria-label="Testimonio anterior" title="Anterior" aria-controls="testimonios-lista" data-testimonials-nav="prev"></button>
                    <button type="button" aria-label="Pausar rotación de testimonios" title="Pausar" aria-controls="testimonios-lista" data-testimonials-toggle data-state="playing"></button>
                    <button type="button" aria-label="Testimonio siguiente" title="Siguiente" aria-controls="testimonios-lista" data-testimonials-nav="next"></button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>
<section id="preguntas" class="faq-section">
    <div class="container faq-layout">
        <div><span class="section-subtitle">Antes de empezar</span><h2>Preguntas frecuentes</h2></div>
        <div class="faq-list">
            <details><summary>¿Puedo contratar un solo servicio?<span aria-hidden="true">+</span></summary><p>Sí. Puedes empezar por lo que más necesites, por ejemplo solo la web o solo las campañas, y ampliar cuando quieras.</p></details>
            <details><summary>No sé qué necesita mi negocio. ¿Me ayudáis?<span aria-hidden="true">+</span></summary><p>Claro. Cuéntanos en qué punto estás y te proponemos por dónde empezar, sin compromiso.</p></details>
            <details><summary>¿Podemos trabajar juntos desde otra ciudad?<span aria-hidden="true">+</span></summary><p>Sí. Trabajamos online con llamadas, videollamadas y mensajes, estés donde estés.</p></details>
            <details><summary>¿Cuánto cuesta trabajar con Soto Digital?<span aria-hidden="true">+</span></summary><p>Depende de lo que necesites, por eso preparamos una propuesta a medida y gratuita.<?php if (soto_show_pending()): ?> [PENDIENTE: precio de partida o rango, si lo decidimos]<?php endif; ?></p></details>
        </div>
    </div>
</section>
</main>
<?php include 'includes/footer.php'; ?>

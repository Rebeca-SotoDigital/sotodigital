<?php
$pageTitle = $service['title'];
$pageDescription = $service['description'];
$canonicalPath = '/' . $service['slug'] . '.php';
$serviceStyles = true;
require __DIR__.'/campaign-context.php';
$slug = $service['form_service'] ?? ['seo-sem'=>'sem','pantalla-led-raos'=>'pantalla-led'][$service['slug']] ?? $service['slug'];
$pageDraft = !empty($service['draft']);
$escape = static function ($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); };
$contactUrl = '#solicitud';
$serviceLinks = [
    'diseno-web' => 'Diseño web',
    'redes-sociales' => 'Redes sociales',
    'branding' => 'Branding y diseño gráfico',
    'email-marketing' => 'Email marketing',
    'marketing-contenidos' => 'Marketing de contenidos',
    'seo-sem' => 'SEO y SEM',
    'publicidad-digital' => 'Campañas',
    'google-ads' => 'Google Ads',
    'meta-ads' => 'Instagram y Meta Ads',
    'chatgpt-ads' => 'Publicidad en ChatGPT',
    'pantalla-led-raos' => 'Pantalla LED en Raos',
];
$returnSections = [
    'diseno-web' => 'servicio-web',
    'redes-sociales' => 'servicio-visibilidad',
    'branding' => 'servicio-marca',
    'email-marketing' => 'servicio-email-marketing',
    'marketing-contenidos' => 'servicio-marketing-contenidos',
    'seo-sem' => 'servicio-seo-sem',
    'publicidad-digital' => 'servicio-publicidad',
    'google-ads' => 'servicio-seo-sem',
    'meta-ads' => 'servicio-publicidad',
    'chatgpt-ads' => 'servicio-publicidad',
    'pantalla-led-raos' => 'pantalla',
];
$returnUrl = '/#' . $returnSections[$service['slug']];
$returnLabel = $service['slug'] === 'pantalla-led-raos' ? 'Pantalla LED' : 'Servicios';
$pageStructuredData = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Service',
            '@id' => 'https://soto-digital.com' . $canonicalPath . '#servicio',
            'name' => $service['heading'],
            'description' => $pageDescription,
            'url' => 'https://soto-digital.com' . $canonicalPath,
            'provider' => ['@type' => 'ProfessionalService', '@id' => 'https://soto-digital.com/#negocio', 'name' => 'Soto Digital', 'url' => 'https://soto-digital.com/'],
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => 'https://soto-digital.com/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $serviceLinks[$service['slug']], 'item' => 'https://soto-digital.com' . $canonicalPath],
            ],
        ],
    ],
];
include __DIR__ . '/header.php';
?>
<main id="contenido" class="service-page service-<?= $escape($service['slug']) ?>">
    <?php $serviceIsLed = $service['slug'] === 'pantalla-led-raos'; ?>
    <section class="service-intro">
        <div class="container<?= $serviceIsLed ? '' : ' service-intro-split' ?>">
            <?php if (!$serviceIsLed): ?><div class="service-intro-copy"><?php endif; ?>
            <nav class="service-breadcrumb" aria-label="Ruta de navegación"><a href="/">Inicio</a><span aria-hidden="true"> / </span><a href="<?= $escape($returnUrl) ?>"><?= $escape($returnLabel) ?></a><span aria-hidden="true"> / </span><span aria-current="page"><?= $escape($serviceLinks[$service['slug']]) ?></span></nav>
            <span class="section-subtitle"><?= $escape($service['label']) ?></span>
            <?php
            // Same highlight as the home, blog and campaign titles: one phrase in blue with the yellow underline. The LED page keeps its own branch.
            $serviceHeadingHighlights = [
                'diseno-web' => 'empresas y negocios',
                'publicidad-digital' => 'dirección',
                'google-ads' => 'un plan para tu negocio',
                'meta-ads' => 'dar a conocer tu propuesta',
                'chatgpt-ads' => 'ChatGPT Ads',
                'seo-sem' => 'encuentren tu negocio',
                'redes-sociales' => 'redes sociales',
                'branding' => 'diseño gráfico',
                'email-marketing' => 'seguir en contacto',
                'marketing-contenidos' => 'da voz a tu negocio',
            ];
            $serviceHighlight = $serviceIsLed ? null : ($serviceHeadingHighlights[$service['slug']] ?? null);
            $serviceHighlightAt = $serviceHighlight !== null ? mb_strpos($service['heading'], $serviceHighlight) : false;
            ?>
            <?php if ($serviceHighlightAt !== false): ?><h1 class="service-heading-highlight"><?= $escape(mb_substr($service['heading'], 0, $serviceHighlightAt)) ?><span><?= $escape($serviceHighlight) ?></span><?= $escape(mb_substr($service['heading'], $serviceHighlightAt + mb_strlen($serviceHighlight))) ?></h1><?php else: ?>
            <h1><?php if (isset($service['heading_emphasis'])): ?><strong><?= $escape($service['heading_emphasis']) ?></strong><?= $escape(substr($service['heading'], strlen($service['heading_emphasis']))) ?><?php else: ?><?= $escape($service['heading']) ?><?php endif; ?></h1><?php endif; ?>
            <p class="service-lead"><?= $escape($service['intro']) ?></p>
            <a class="btn btn-accent" href="<?= $escape($contactUrl) ?>"><?= $escape($service['slug'] === 'pantalla-led-raos' ? $service['cta'] : SOTO_PROPOSAL_CTA) ?></a>
            <?php if (!$serviceIsLed): ?></div><?php $heroTeamHref = '/#equipo'; include __DIR__ . '/hero-team.php'; endif; ?>
        </div>
    </section>
    <section>
        <div class="container">
            <div class="section-heading"><div><span class="section-subtitle">QUÉ PODEMOS HACER POR TI</span><h2><?= $escape($service['section']) ?></h2></div><?php if (!empty($service['body'])): ?><p><?= $escape($service['body']) ?></p><?php endif; ?></div>
            <?php if ($service['slug'] === 'pantalla-led-raos'): ?>
                <figure class="service-location"><img src="/img/optimized/pantalla-led-recreacion-693.webp" srcset="/img/optimized/pantalla-led-recreacion-420.webp 420w, /img/optimized/pantalla-led-recreacion-693.webp 693w" sizes="(max-width: 800px) 100vw, 50vw" width="693" height="595" alt="Recreación de la pantalla LED de Soto Digital frente a la ITV de Raos" loading="lazy"><figcaption>Recreación de la pantalla LED en Raos, Maliaño, Cantabria.</figcaption></figure>
            <?php endif; ?>
            <div class="process-grid">
                <?php foreach ($service['items'] as $item): ?>
                    <article><h3><?= $escape($item[0]) ?></h3><p><?= $escape($item[1]) ?></p></article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php if ($service['slug'] === 'publicidad-digital'): ?>
    <div class="container"><p>¿Quieres valorar un nuevo canal? Conoce nuestro servicio de <a href="/chatgpt-ads.php">publicidad en ChatGPT Ads para empresas</a> y cómo planteamos una prueba con objetivos y presupuesto acordados.</p></div>
    <?php elseif ($service['slug'] === 'chatgpt-ads'): ?>
    <div class="container"><p>Antes de decidir, lee nuestra guía: <a href="/blog/publicidad-chatgpt-antes-de-invertir.php">publicidad en ChatGPT: qué valorar antes de invertir</a>.</p></div>
    <?php endif; ?>
    <?php
    $explainer = [
        'publicidad-digital' => [
            'No anuncies por anunciar.',
            'Antes de invertir, decide a quién quieres llegar y qué quieres que haga esa persona después de ver tu anuncio.',
            'Rebeca explica cómo plantear una campaña de publicidad digital',
            'Ver el vídeo sobre campañas de publicidad',
        ],
        'diseno-web' => [
            'Diseño web, explicado por Rebeca.',
            'Qué necesita una web para presentar tu negocio con claridad y facilitar el contacto.',
            'Rebeca explica el servicio de diseño web de Soto Digital',
            'Ver el vídeo de diseño web',
        ],
        'chatgpt-ads' => [
            'ChatGPT Ads, explicado por Rebeca.',
            'En qué consiste la publicidad en ChatGPT y qué puedes valorar antes de probarla para tu negocio.',
            'Rebeca explica la publicidad en ChatGPT',
            'Ver el vídeo de ChatGPT Ads',
        ],
        'seo-sem' => [
            'SEO o SEM, ¿cuál necesita tu negocio?',
            'Rebeca explica la diferencia entre el posicionamiento orgánico y los anuncios en buscadores, y cuándo puede interesarte cada opción.',
            'Rebeca explica las diferencias entre SEO y SEM',
            'Ver el vídeo de SEO y SEM',
        ],
        'redes-sociales' => [
            'Gestión de redes sociales, explicada por Rebeca.',
            'Cómo organizamos la estrategia, la creación de contenidos y la gestión de tus perfiles.',
            'Rebeca explica cómo gestionamos las redes sociales en Soto Digital',
            'Ver el vídeo de redes sociales',
        ],
        'branding' => [
            'Tu marca habla antes que tú.',
            'Descubre cómo trabajamos el branding y la identidad visual de tu negocio.',
            'El equipo de Soto Digital explica el branding y la identidad visual',
            'Ver el vídeo de branding e identidad de marca',
        ],
        'email-marketing' => [
            'Email marketing para conectar con tus clientes.',
            'Descubre cómo planteamos campañas de email y automatizaciones para tu negocio.',
            'El equipo de Soto Digital explica el email marketing',
            'Ver el vídeo de email marketing',
        ],
        'marketing-contenidos' => [
            'No publiques por publicar.',
            'Rebeca explica cómo planificamos contenidos para que tus clientes entiendan lo que ofreces y sepan cómo dar el siguiente paso.',
            'Rebeca explica el marketing de contenidos de Soto Digital',
            'Ver el vídeo de marketing de contenidos',
        ],
    ][$service['slug']] ?? null;
    $explainerPath = '/img/videos/'.$service['slug'];
    if ($explainer && is_file(__DIR__.'/..'.$explainerPath.'.mp4')): ?>
    <section class="service-explainer"><div class="container campaign-split">
        <div><span class="section-subtitle">TE LO CONTAMOS NOSOTROS</span><h2><?= $escape($explainer[0]) ?></h2><p><?= $escape($explainer[1]) ?></p><p>Activa el sonido desde los controles para escuchar el vídeo.</p></div>
        <video controls muted playsinline preload="none" data-viewport-video width="720" height="1280" poster="<?= $escape($explainerPath.'-portada.jpg') ?>" aria-label="<?= $escape($explainer[2]) ?>"><source src="<?= $escape($explainerPath.'.mp4') ?>" type="video/mp4">Tu navegador no permite reproducir este vídeo. <a href="<?= $escape($explainerPath.'.mp4') ?>"><?= $escape($explainer[3]) ?></a>.</video>
    </div></section>
    <?php endif; ?>
    <?php $editorialDefinitions = require __DIR__.'/service-content-blocks.php'; $editorialBlocks = $editorialDefinitions[$service['slug']] ?? []; include __DIR__.'/service-blocks-section.php'; ?>
    <?php if (!empty($service['audience'])): ?>
    <?php if ($serviceIsLed): ?>
    <section>
        <div class="container">
            <h2>Para quién es</h2>
            <p><?= $escape($service['audience']) ?></p>
        </div>
    </section>
    <?php else: ?>
    <section class="service-audience">
        <div class="container service-audience-layout">
            <div><span class="section-subtitle">A QUIÉN AYUDAMOS</span><h2>Para quién es</h2></div>
            <p><?= $escape($service['audience']) ?></p>
        </div>
    </section>
    <?php endif; ?>
    <?php endif; ?>
    <section class="bg-soft">
        <div class="container">
            <div class="section-heading"><div><span class="section-subtitle">UN PLAN CONTIGO</span><h2>Cómo trabajamos</h2></div><p>El alcance, los materiales y las condiciones se concretan en una propuesta ajustada a tu proyecto.</p></div>
            <div class="process-grid">
                <?php foreach ($service['steps'] as $number => $step): ?>
                    <article><span><?= sprintf('%02d', $number + 1) ?></span><h3><?= $escape($step[0]) ?></h3><?php if (isset($step[1])): ?><p><?= $escape($step[1]) ?></p><?php endif; ?></article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php if (in_array($service['slug'], ['diseno-web', 'redes-sociales'], true)) {
        $projectFilter = $service['slug'] === 'diseno-web' ? 'web' : 'social';
        $projectPreviewLimit = 3; // three cards plus "Ver todos", as on the home (no lone card on the last row)
        include __DIR__ . '/project-section.php';
    } ?>
    <?php if (!empty($service['faqs'])): ?>
    <section class="faq-section">
        <div class="container faq-layout">
            <div><span class="section-subtitle">RESOLVEMOS TUS DUDAS</span><h2>Antes de empezar</h2></div>
            <div class="faq-list">
                <?php foreach ($service['faqs'] as $faq): ?>
                    <details><summary><?= $escape($faq[0]) ?><span aria-hidden="true">+</span></summary><p><?= $escape($faq[1]) ?></p></details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <section id="solicitud" class="campaign-contact">
        <div class="container campaign-split"><div><span class="section-subtitle">EL SIGUIENTE PASO</span><?php if ($slug === 'pantalla-led'): ?><h2>Quiero información cuando esté disponible.</h2><p>Cuéntanos tu negocio y qué te gustaría anunciar. Guardaremos tu consulta como interés en la pantalla LED para informarte cuando podamos confirmar disponibilidad y condiciones. No implica reserva ni pago.</p><?php else: ?><h2>Cuéntanos qué necesitas.</h2><p>Pide una propuesta gratuita. Revisaremos los datos que nos aportes y, según tus necesidades, te llamaremos si has dejado móvil o te enviaremos una propuesta por email.</p><?php endif; ?>
        <?php if (!$serviceIsLed): ?>
        <figure class="contact-process-video">
            <h3>¿Qué pasa cuando contactas con nosotros?</h3>
            <video controls muted playsinline preload="none" width="720" height="1280" data-viewport-video poster="/img/videos/que-pasa-cuando-contactas-portada.jpg" aria-label="Rebeca explica qué pasa después de contactar con Soto Digital">
                <source src="/img/videos/que-pasa-cuando-contactas.mp4" type="video/mp4">
                Tu navegador no permite reproducir el vídeo. <a href="/img/videos/que-pasa-cuando-contactas.mp4">Ver qué pasa después de contactar</a>.
            </video>
            <figcaption>Rebeca te explica el siguiente paso. Activa el sonido desde los controles para escucharla.</figcaption>
        </figure>
        <?php endif; ?></div>
        <?php include __DIR__.'/campaign-form.php'; ?>
        </div>
    </section>
    <section class="service-related">
        <div class="container"><?php if ($serviceIsLed): ?><a class="service-return" href="<?= $escape($returnUrl) ?>"><span aria-hidden="true">←</span> <?= $escape($returnLabel) ?></a><?php endif; ?><h2>Más soluciones para tu negocio</h2><nav aria-label="Otros servicios">
            <?php foreach ($serviceLinks as $slug => $label): ?>
                <?php if ($slug !== $service['slug']): ?><a class="text-link" href="/<?= $escape($slug) ?>.php"><?= $escape($label) ?></a><?php endif; ?>
            <?php endforeach; ?>
        </nav></div>
    </section>
    <?php if ($serviceIsLed): ?>
    <section class="campaign-contact service-close">
        <div class="container">
            <h2><?= $escape($service['closing_title'] ?? 'Hablemos de tu proyecto') ?></h2>
            <p><?= $escape($service['closing_text'] ?? 'Cuéntanos tu negocio y te enviamos una propuesta gratuita y sin compromiso.') ?></p>
            <a class="btn btn-accent" href="<?= $escape($contactUrl) ?>"><?= $escape($service['slug'] === 'pantalla-led-raos' ? $service['cta'] : SOTO_PROPOSAL_CTA) ?></a>
        </div>
    </section>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/footer.php'; ?>

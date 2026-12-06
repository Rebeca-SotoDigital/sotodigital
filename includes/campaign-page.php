<?php
require __DIR__ . '/campaign-context.php';
header('X-Robots-Tag: noindex, nofollow');
$services = require __DIR__ . '/campaign-services.php';
$slug = $campaignSlug ?? 'estrategia-digital';
if (!isset($services[$slug])) { http_response_code(404); exit; }
$service = $services[$slug];
$variantKey = is_string($_GET['v'] ?? null) ? $_GET['v'] : '';
$campaignVariant = $service[5][$variantKey] ?? null;
if ($campaignVariant) {
    $service[1]=$campaignVariant['heading'];$service[2]=$campaignVariant['intro'];

}
$content = require __DIR__ . '/campaign-content.php';
$serviceDetails = $content['service_details'][$slug] ?? null;
$campaignSelf = '/campanas/' . ($slug === 'estrategia-digital' ? 'index.php' : $slug . '.php');
$campaignLanding = true;
// Highlighted phrase in the h1, as on the home page. Only applied when the phrase is in the heading (A/B variants included).
$headingHighlights = ['estrategia-digital'=>'más consultas.','branding'=>'a la altura de tu negocio.','chatgpt-ads'=>'con un plan para tu negocio.','diseno-web'=>'nuevas consultas.','email-marketing'=>'la conversación','google-ads'=>'más consultas.','marketing-contenidos'=>'contenido que conecte.','meta-ads'=>'delante de tu público.','redes-sociales'=>'por qué elegirte.','sem'=>'una oportunidad','seo'=>'lo que tu negocio ofrece.'];
$campaignHeading = $escape($service[1]);
$highlight = $headingHighlights[$slug] ?? null;
if ($highlight !== null && ($at = mb_strpos($service[1], $highlight)) !== false) {
    $campaignHeading = $escape(mb_substr($service[1], 0, $at)) . '<span>' . $escape($highlight) . '</span>' . $escape(mb_substr($service[1], $at + mb_strlen($highlight)));
}
$pageTitle = $service[0] . ' | Propuesta gratuita | Soto Digital';
$pageDescription = $service[2];
$canonicalPath = $campaignSelf;
include __DIR__ . '/header.php';
?>
<main id="contenido">
<section class="campaign-hero"><div class="container campaign-split">
 <div><span class="eyebrow"><?= $escape($service[0]) ?> · SOTO DIGITAL</span><h1><?= $campaignHeading ?></h1><p class="campaign-lead"><?= $escape($service[2]) ?></p><a class="btn" href="#propuesta"><?= SOTO_PROPOSAL_CTA ?></a><?php if ($slug === 'pantalla-led'): ?> <a class="text-link" href="#packs">Ver packs previstos</a><?php endif; ?><p class="campaign-micro">Desde Cantabria. Contigo, estés donde estés.</p>
 <ul class="campaign-benefits"><?php foreach ($service[3] as $benefit): ?><li><?= $escape($benefit) ?></li><?php endforeach; ?></ul>
 <p class="campaign-response">Sin compromiso de contratación.</p>
 </div>
 <div id="propuesta"><?php include __DIR__ . '/campaign-form.php'; ?></div>
</div></section>
<?php if ($slug === 'pantalla-led'): ?><div class="campaign-strip"><div class="container">Tu objetivo marca el plan. <span>Tu negocio · Tus clientes · Los canales adecuados</span></div></div><?php endif; ?>
<?php if ($serviceDetails): ?>
<section id="<?= $slug === 'pantalla-led' ? 'packs' : 'servicio' ?>"><div class="container"><div class="section-heading"><div><span class="section-subtitle">QUÉ VAMOS A TRABAJAR</span><h2><?= $escape($serviceDetails['heading']) ?></h2></div><p><?= $escape($serviceDetails['intro']) ?></p></div><div class="campaign-case-grid"><?php foreach ($serviceDetails['items'] as $item): ?><article class="campaign-case"><h3><?= $escape($item['title']) ?></h3><p><?= $escape($item['text']) ?></p></article><?php endforeach; ?></div></div></section>
<?php endif; ?>
<?php $video = $content['videos'][$slug] ?? ''; if ($video && preg_match('~\Aimg/videos/[a-zA-Z0-9_-]+\.mp4\z~', $video) && is_file(__DIR__ . '/../' . $video)):
 $videoPoster = substr($video, 0, -4).'-portada.jpg';
 $videoCaptions = substr($video, 0, -4).'.vtt';
?>
<section class="campaign-service-video"><div class="container campaign-split"><div><span class="section-subtitle">TE LO CONTAMOS NOSOTROS</span><h2><?= $escape(['google-ads'=>'Google Ads, explicado por Rebeca.', 'meta-ads'=>'Instagram y Facebook Ads, explicado por Rebeca.', 'diseno-web'=>'Diseño web, explicado por Rebeca.', 'chatgpt-ads'=>'ChatGPT Ads, explicado por Rebeca.', 'seo'=>'SEO o SEM, ¿cuál necesita tu negocio?', 'redes-sociales'=>'Gestión de redes sociales, explicada por Rebeca.', 'branding'=>'Tu marca habla antes que tú.', 'email-marketing'=>'Email marketing para conectar con tus clientes.'][$slug] ?? 'Una conversación con el equipo.') ?></h2><p>Conoce cómo abordamos <?= $escape(['sem' => 'las campañas de Google Ads'][$slug] ?? (preg_match('~^\p{Lu}\p{Ll}*(?:\s|$)~u', $service[0]) ? mb_strtolower(mb_substr($service[0], 0, 1)).mb_substr($service[0], 1) : $service[0])) /* only the first letter, so SEO, Google Ads or ChatGPT keep their capitals */ ?> y qué necesitamos saber de tu negocio.</p><p>Activa el sonido desde los controles para escuchar el vídeo.</p></div><video controls muted playsinline preload="none" data-viewport-video width="720" height="1280"<?php if (is_file(__DIR__.'/../'.$videoPoster)): ?> poster="/<?= $escape($videoPoster) ?>"<?php endif; ?> aria-label="El equipo de Soto Digital explica <?= $escape($service[0]) ?>"><source src="/<?= $escape($video) ?>" type="video/mp4"><?php if (is_file(__DIR__.'/../'.$videoCaptions)): ?><track kind="captions" src="/<?= $escape($videoCaptions) ?>" srclang="es" label="Español" default><?php endif; ?></video></div></section>
<?php endif; ?>
<?php foreach (['proposal'=>'TU PROPUESTA, CONCRETADA', 'formats'=>'DÓNDE PUEDE ENCAJAR TU NEGOCIO', 'approach'=>'ASÍ TRABAJAMOS EN SOTO DIGITAL', 'reporting'=>'SEGUIMIENTO CON SENTIDO'] as $blockKey => $blockLabel):
 $detailBlock = $serviceDetails[$blockKey] ?? null;
 if (!$detailBlock) continue;
?>
<section<?= in_array($blockKey, ['proposal', 'approach'], true) ? ' class="bg-soft"' : '' ?>><div class="container">
 <div class="section-heading"><div><span class="section-subtitle"><?= $escape($blockLabel) ?></span><h2><?= $escape($detailBlock['heading']) ?></h2></div><p><?= $escape($detailBlock['intro']) ?></p></div>
 <div class="process-grid"><?php foreach ($detailBlock['items'] as $item): ?><article><h3><?= $escape($item['title']) ?></h3><p><?= $escape($item['text']) ?></p></article><?php endforeach; ?></div>
 <?php if ($blockKey === 'proposal'): ?><a class="btn" href="#propuesta"><?= SOTO_PROPOSAL_CTA ?></a><?php endif; ?>
</div></section>
<?php endforeach; ?>
<?php $editorialDefinitions = require __DIR__.'/service-content-blocks.php'; $editorialBlocks = $editorialDefinitions[$slug] ?? []; include __DIR__.'/service-blocks-section.php'; ?>

<section id="plan"><div class="container"><div class="section-heading"><div><span class="section-subtitle">DE LA PRIMERA CONVERSACIÓN AL PLAN</span><h2>Antes de hacer,<br>entendemos tu negocio.</h2></div><p>Te explicamos qué proponemos, por qué y cómo valoraremos su evolución. La revisión inicial de los datos que nos aportas es gratuita y sin compromiso. Según tus necesidades, te llamamos o te enviamos una propuesta por email.</p></div><div class="process-grid campaign-process">
<?php if (!empty($serviceDetails['process'])): foreach ($serviceDetails['process'] as $step): ?><article><span><?= $escape($step['label']) ?></span><h3><?= $escape($step['title']) ?></h3><p><?= $escape($step['text']) ?></p></article><?php endforeach; else: ?>
<article><span>01 / AUDITORÍA</span><h3>Tu punto de partida.</h3><p>Revisamos los datos que nos facilitas para entender tu negocio, tus objetivos y qué necesitas.</p></article>
<article><span>02 / ESTRATEGIA</span><h3>Un camino concreto.</h3><p>Elegimos contigo por dónde empezar, qué contar y en qué canales. Recibes un plan ajustado a tus objetivos y presupuesto.</p></article>
<article><span>03 / PROPUESTA</span><h3>Sabrás qué vamos a hacer.</h3><p>Te explicamos las acciones propuestas, la inversión y cómo revisaremos el avance. Acordamos contigo qué necesitamos para empezar, sin prometer ventas ni posiciones garantizadas.</p></article>
<?php endif; ?>
</div></div></section>
<?php if ($slug !== 'pantalla-led'): ?>
<section class="campaign-multichannel"><div class="container campaign-split"><div><span class="section-subtitle">UNA ESTRATEGIA MULTICANAL</span><h2>Los canales adecuados<br>para tu objetivo.</h2></div><div><p>Una web facilita el contacto; los anuncios, el SEO y los contenidos ayudan a llegar a tu público. Te proponemos combinar canales cuando aporte valor a tu objetivo y presupuesto, sin obligarte a contratar varios servicios.</p><div class="campaign-channels"><span>Google Ads</span><span>Web + SEO</span><span>Redes + Meta Ads</span><span>Contenido + Email</span></div><ol>
<li><strong>Te encuentran.</strong> Elegimos los canales según tu oferta: búsquedas, redes, contenidos o una prueba publicitaria cuando encaje.</li>
<li><strong>Entienden tu propuesta.</strong> El anuncio, el contenido y la web explican qué haces y por qué puede interesar.</li>
<li><strong>Dan el siguiente paso.</strong> Facilitamos una solicitud o una conversación, con un destino y una atención definidos.</li>
<li><strong>Atendemos la oportunidad.</strong> Acordamos cómo registrar y dar seguimiento a las consultas. El email puede apoyar ese proceso sin convertirlo en una suscripción publicitaria.</li>
</ol></div></div></section>
<?php endif; ?>
<?php $cases = array_filter($content['cases'], static function ($case) use ($slug) { return in_array($slug, $case['services'], true); }); if ($cases): ?>
<section><div class="container"><span class="section-subtitle">SITUACIONES EN LAS QUE PUEDES RECONOCERTE</span><h2>Del reto a lo que<br>hicimos realidad.</h2><div class="campaign-case-grid"><?php foreach ($cases as $case): ?><article class="campaign-case"><span><?= $escape($case['sector']) ?></span><h3><?= $escape($case['situation']) ?></h3><p><?= $escape($case['work']) ?></p><strong>Qué entregamos</strong><p><?= $escape($case['result']) ?></p></article><?php endforeach; ?></div></div></section>
<?php endif; ?>
<?php /* The "Empezamos por lo que necesitas" links were removed: on a paid landing every exit is a lost form. */ ?>
<?php $testimonials = array_filter($content['testimonials'] ?? [], static function ($item) use ($slug) { return ($item['approved'] ?? false) === true && in_array($slug, $item['services'] ?? [], true); }); if ($testimonials): ?>
<section><div class="container"><span class="section-subtitle">EN PALABRAS DE NUESTROS CLIENTES</span><h2>Su experiencia,<br>contada por ellos.</h2><div class="campaign-case-grid"><?php foreach ($testimonials as $item): ?><figure class="campaign-case"><blockquote><p>«<?= $escape($item['quote']) ?>»</p></blockquote><figcaption><?= $escape($item['author']) ?> · <?= $escape($item['company']) ?></figcaption></figure><?php endforeach; ?></div></div></section>
<?php endif; ?>
<?php if ($slug === 'pantalla-led'):
 $projects = (static function () { return require __DIR__.'/project-details.php'; })();
 $references = ['refinish' => 'TecniRefinish', 'limpiezas-ahora' => 'Limpiezas Ahora'];
?>
<section class="bg-soft"><div class="container">
 <h2>Proyectos de Soto Digital</h2>
 <div class="campaign-case-grid">
 <?php foreach ($references as $projectKey => $projectName): $project = $projects[$projectKey]; ?>
  <article class="campaign-case">
   <h3><?= $escape($projectName) ?></h3>
   <p><?= $escape($project['caseWork']) ?></p>
   <?php if (!empty($project['testimonial'])): ?>
   <blockquote><p>«<?= $escape($project['testimonial']) ?>»</p></blockquote>
   <?php endif; ?>
   <a class="text-link" href="/<?= $escape($project['slug']) ?>.php">Ver proyecto de <?= $escape($projectName) ?></a>
  </article>
 <?php endforeach; ?>
 </div>
</div></section>
<?php endif; ?>
<?php include __DIR__.'/team-section.php'; ?>
<section class="faq-section"><div class="container faq-layout"><div><span class="section-subtitle">ANTES DE EMPEZAR</span><h2>Las preguntas<br>que importan.</h2></div><div class="faq-list">
<?php if ($serviceDetails): foreach ($serviceDetails['faqs'] as $faq): ?><details><summary><?= $escape($faq['question']) ?><span aria-hidden="true">+</span></summary><p><?= $escape($faq['answer']) ?></p></details><?php endforeach; else: ?>
<details><summary>¿La propuesta es gratuita?<span aria-hidden="true">+</span></summary><p>Sí. Revisamos gratuitamente los datos que nos aportas. Según tus necesidades, te llamamos si has dejado móvil o te enviamos una propuesta por email. No obliga a contratar.</p></details>
<details><summary>¿Necesito tener una web?<span aria-hidden="true">+</span></summary><p>No. Puedes dejar el campo de web vacío y contarnos qué necesita tu negocio. Valoraremos el punto de partida antes de recomendar canales.</p></details>
<details><summary>¿Cuánto cuesta el servicio?<span aria-hidden="true">+</span></summary><p>Preparamos un presupuesto según el alcance y tus objetivos. La inversión que indiques en el cuestionario es orientativa, no una tarifa. En publicidad distinguimos los honorarios de la inversión en anuncios.</p></details>
<details><summary>¿Podéis garantizar resultados?<span aria-hidden="true">+</span></summary><p>No garantizamos ventas ni posiciones. Planteamos escenarios con supuestos claros y revisamos los resultados para ajustar el trabajo.</p></details>
<?php endif; ?>
</div></div></section>
<section class="campaign-contact"><div class="container"><span class="section-subtitle">EL SIGUIENTE PASO EMPIEZA AQUÍ</span><h2><?php if ($slug === 'pantalla-led'): ?>Tu negocio, con un plan.<?php else: ?>Tu negocio, <span>con un plan.</span><?php endif; ?></h2><p>Cuéntanos qué necesitas y revisamos contigo por dónde empezar.</p><a class="btn" href="#propuesta"><?= SOTO_PROPOSAL_CTA ?></a></div></section>
<?php $approvedClients=array_filter($content['featured_clients'], static function($client){return ($client['approved']??false)===true;}); if ($slug === 'estrategia-digital' && $approvedClients): ?><section><div class="container"><span class="section-subtitle">CLIENTES CON LOS QUE AVANZAMOS</span><h2>Clientes con proyectos que puedes conocer.</h2><div class="campaign-channels"><?php foreach ($approvedClients as $client): ?><article class="campaign-client"><h3><?php if (!empty($client['project']) && preg_match('/^proyecto-[a-z-]+\.php$/',$client['project'])): ?><a href="<?= $escape($client['project']) ?>"><?= $escape($client['name']) ?></a><?php else: ?><?= $escape($client['name']) ?><?php endif; ?></h3><p><?= $escape($client['evidence']) ?></p></article><?php endforeach; ?></div></div></section><?php endif; ?>
</main>
<a class="campaign-sticky" data-form-sticky href="#propuesta" hidden><?= SOTO_PROPOSAL_CTA ?></a>
<?php include __DIR__ . '/footer.php'; ?>

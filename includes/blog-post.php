<?php
require_once __DIR__.'/campaign-config.php';
$blogSettings = require __DIR__.'/blog-settings.php';
$blogPosts = require __DIR__.'/blog-posts.php';
$blogPost = null;
foreach ($blogPosts as $candidate) {
    if ($candidate['slug'] === ($blogSlug ?? '') && !empty($candidate['approved'])) { $blogPost = $candidate; break; }
}
if (!$blogPost) { http_response_code(404); require __DIR__.'/../404.php'; return; }
$blogEscape = static function ($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); };
$pageTitle = $blogPost['seo_title'];
$pageDescription = $blogPost['summary'];
$canonicalPath = '/blog/'.$blogPost['slug'].'.php';
$blogAuthors = $blogSettings['authors'] ?? [];
$blogAuthor = [];
foreach ($blogAuthors as $person) {
    $blogAuthor[] = ['@type'=>'Person','name'=>$person['name'],'jobTitle'=>$person['role'],'worksFor'=>['@type'=>'Organization','name'=>$blogSettings['publisher_name'],'url'=>'https://soto-digital.com/']];
}
if (!$blogAuthor) $blogAuthor = ['@type'=>'Organization','name'=>$blogSettings['publisher_name'],'url'=>'https://soto-digital.com/'];
$blogAuthorNames = array_column($blogAuthors, 'name');
$blogAuthorLine = count($blogAuthorNames) > 1
    ? implode(', ', array_slice($blogAuthorNames, 0, -1)).' y '.end($blogAuthorNames)
    : ($blogAuthorNames[0] ?? $blogSettings['publisher_name']);
$blogModified = !empty($blogSettings['show_dates']) ? ($blogPost['modified_date'] ?? '') : '';
$blogPublished = !empty($blogSettings['show_dates']) ? ($blogPost['published_date'] ?? '') : '';
$blogDateLabel = static function ($date) {
    $months = [1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed ? $parsed->format('j').' de '.$months[(int)$parsed->format('n')].' de '.$parsed->format('Y') : '';
};
$pageStructuredData = [
    '@context'=>'https://schema.org', '@type'=>'BlogPosting',
    'headline'=>$blogPost['title'], 'description'=>$pageDescription,
    'mainEntityOfPage'=>'https://soto-digital.com'.$canonicalPath,
    'author'=>$blogAuthor,
    'publisher'=>['@type'=>'Organization','name'=>'Soto Digital','url'=>'https://soto-digital.com/'],
    'inLanguage'=>'es',
];
if ($blogModified !== '') $pageStructuredData['dateModified'] = $blogModified;
if ($blogPublished !== '') $pageStructuredData['datePublished'] = $blogPublished;
include __DIR__.'/header.php';
?>
<main id="contenido" class="blog-page">
    <article class="container blog-article">
        <header class="blog-heading">
            <nav class="blog-breadcrumb" aria-label="Ruta de navegación"><a href="/">Inicio</a><span aria-hidden="true"> / </span><a href="/blog/">Blog</a><span aria-hidden="true"> / </span><span aria-current="page"><?= $blogEscape($blogPost['category']) ?></span></nav>
            <p class="section-subtitle"><?= $blogEscape($blogPost['category']) ?></p>
            <h1><?php $blogTitleParts = explode(': ', $blogPost['title'], 2); /* the part after the colon gets the home highlight */ ?><?php if (count($blogTitleParts) === 2): ?><?= $blogEscape($blogTitleParts[0]) ?>: <span><?= $blogEscape($blogTitleParts[1]) ?></span><?php else: ?><?= $blogEscape($blogPost['title']) ?><?php endif; ?></h1>
            <div class="blog-byline">
                <?php if ($blogAuthors): ?><span class="blog-byline-photos" aria-hidden="true"><?php foreach ($blogAuthors as $person): ?><img src="<?= $blogEscape($person['photo']) ?>" alt="" width="44" height="44" loading="lazy" decoding="async"><?php endforeach; ?></span><?php endif; ?>
                <p><span class="blog-byline-name">Por <a href="<?= $blogEscape($blogSettings['authors_url'] ?? '/#equipo') ?>"><?= $blogEscape($blogAuthorLine) ?></a></span><?php if (!empty($blogSettings['authors_label'])): ?><span class="blog-byline-role"><?= $blogEscape($blogSettings['authors_label']) ?></span><?php endif; ?><?php if ($blogModified !== '' || $blogPublished !== ''): ?><span class="blog-byline-dates"><?php endif; ?><?php if ($blogModified !== ''): ?>Actualizado el <time datetime="<?= $blogEscape($blogModified) ?>"><?= $blogEscape($blogDateLabel($blogModified)) ?></time><?php endif; ?><?php if ($blogPublished !== ''): ?> · Publicado el <time datetime="<?= $blogEscape($blogPublished) ?>"><?= $blogEscape($blogDateLabel($blogPublished)) ?></time><?php endif; ?><?php if ($blogModified !== '' || $blogPublished !== ''): ?></span><?php endif; ?></p>
            </div>
            <p class="blog-intro"><?= $blogEscape($blogPost['summary']) ?></p>
            <?php if (!empty($blogPost['takeaway'])): ?><aside class="blog-note blog-takeaway"><h2>En resumen</h2><p><?= $blogEscape($blogPost['takeaway']) ?></p></aside><?php endif; ?>
        </header>
        <nav class="blog-toc" aria-label="Índice del artículo"><h2>En este artículo</h2><ol>
            <?php foreach ($blogPost['sections'] as $section): ?><li><a href="#<?= $blogEscape($section['id']) ?>"><?= $blogEscape($section['title']) ?></a></li><?php endforeach; ?>
        </ol></nav>
        <div class="blog-copy">
            <?php
            $blogVideo = $blogPost['video'] ?? null;
            $blogVideoPath = '/img/videos/'.($blogVideo['slug'] ?? '');
            if ($blogVideo && is_file(__DIR__.'/..'.$blogVideoPath.'.mp4')):
            ?>
                <?php $blogVideoCard = ($blogVideo['layout'] ?? '') === 'card'; ?>
                <figure class="contact-process-video<?= $blogVideoCard ? ' blog-video-card' : '' ?>">
                    <?php if ($blogVideoCard): ?><p class="blog-video-eyebrow">En vídeo</p><h3><?= $blogEscape($blogVideo['title']) ?></h3><?php else: ?><h2><?= $blogEscape($blogVideo['title']) ?></h2><?php endif; ?>
                    <video controls muted playsinline preload="none" data-viewport-video width="720" height="1280"
                           poster="<?= $blogEscape($blogVideoPath.'-portada.jpg') ?>" aria-label="<?= $blogEscape($blogVideo['title']) ?>">
                        <source src="<?= $blogEscape($blogVideoPath.'.mp4') ?>" type="video/mp4">
                        <a href="<?= $blogEscape($blogVideoPath.'.mp4') ?>">Ver el vídeo</a>
                    </video>
                    <figcaption><?= $blogEscape($blogVideo['description']) ?></figcaption>
                </figure>
            <?php endif; ?>
            <?php foreach ($blogPost['sections'] as $section): ?>
            <section id="<?= $blogEscape($section['id']) ?>"><h2><?= $blogEscape($section['title']) ?></h2><?= $section['html'] /* Reviewed repository HTML, never request input. */ ?>
                <?php if (!empty($section['figure'])): $figure = $section['figure']; ?>
                    <?php if (!empty($figure['src']) && !empty($figure['alt']) && !empty($figure['caption'])): ?>
                    <figure class="blog-figure"><img src="<?= $blogEscape($figure['src']) ?>" alt="<?= $blogEscape($figure['alt']) ?>" width="1200" height="800" loading="lazy" decoding="async"><figcaption><?= $blogEscape($figure['caption']) ?></figcaption></figure>
                    <?php elseif (soto_show_pending()): ?>
                    <figure class="blog-figure blog-pending"><p>[PENDIENTE: <?= $blogEscape($figure['pending_kind'] ?? 'captura') ?>] (<?= $blogEscape($figure['pending']) ?>).</p><figcaption><?= !empty($figure['pending_kind']) ? 'Ilustración por aportar.' : 'Captura por aportar.' ?></figcaption></figure>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!empty($section['example_paragraphs'])): ?><aside class="blog-note"><h3><?= $blogEscape($section['example_heading'] ?? 'Así lo revisamos en Soto Digital') ?></h3><?php foreach ($section['example_paragraphs'] as $paragraph): ?><p><?= $blogEscape($paragraph) ?></p><?php endforeach; ?><?php if (!empty($section['example_links'])): ?><p class="blog-note-links"><?php foreach ($section['example_links'] as $link): ?><a href="<?= $blogEscape($link['url']) ?>"><?= $blogEscape($link['label']) ?> →</a><?php endforeach; ?></p><?php endif; ?></aside><?php endif; ?>
                <?php if (!empty($section['pending_example']) && soto_show_pending()): ?><aside class="blog-note blog-pending"><h3><?= $blogEscape($section['example_heading'] ?? 'Así lo revisamos en Soto Digital') ?></h3><p><?= $blogEscape($section['pending_example']) ?></p></aside><?php endif; ?>
            </section>
            <?php endforeach; ?>
            <?php if (!empty($blogPost['closing_html'])): ?><?= $blogPost['closing_html'] ?><?php endif; ?>
        </div>
        <aside class="blog-cta" aria-label="Propuesta para tu negocio"><h2>¿Lo vemos en tu negocio?</h2><p>Cuéntanos tu punto de partida. Revisaremos los datos y nos pondremos en contacto contigo.</p><?php /* The CTA opens the form on the article's own service page, so the request keeps its context. */ $blogCtaUrl = !empty($blogPost['service_url']) ? $blogPost['service_url'].'#solicitud' : '/#diagnostico'; ?><a class="btn btn-accent" href="<?= $blogEscape($blogCtaUrl) ?>"><?= SOTO_PROPOSAL_CTA ?></a></aside>
        <nav class="blog-related" aria-label="Otros artículos"><h2>Para seguir leyendo</h2><ul>
            <?php foreach ($blogPosts as $related): if (empty($related['approved']) || $related['slug'] === $blogPost['slug']) continue; ?>
            <li><a href="/blog/<?= $blogEscape($related['slug']) ?>.php"><?= $blogEscape($related['title']) ?></a></li>
            <?php endforeach; ?>
        </ul></nav>
    </article>
</main>
<?php include __DIR__.'/footer.php'; ?>

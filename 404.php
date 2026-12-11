<?php
http_response_code(404);
header('X-Robots-Tag: noindex, nofollow');
$pageDraft=true;
$pageTitle='Página no encontrada | Soto Digital';
$pageDescription='Encuentra los servicios de Soto Digital o cuéntanos qué necesita tu negocio.';
$canonicalPath='/404.php';
include __DIR__.'/includes/header.php';
?>
<main id="contenido" class="simple-page">
<section class="simple-hero"><div class="container">
    <span class="section-subtitle">PÁGINA NO ENCONTRADA</span>
    <h1>Esta página <span>no está disponible</span>.</h1>
    <p class="simple-lead">Puede que el enlace haya cambiado. Puedes consultar nuestros servicios o enviarnos tu solicitud.</p>
    <div class="simple-actions"><a class="btn btn-accent" href="/#diagnostico"><?= SOTO_PROPOSAL_CTA ?></a><a class="text-link" href="/#servicios">Ver servicios →</a></div>
</div></section>
</main>
<?php include __DIR__.'/includes/footer.php'; ?>

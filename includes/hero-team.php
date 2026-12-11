<?php
// Founders block for hero sections (home and service pages). $heroTeamHref: where the card links to.
$heroTeamHref = $heroTeamHref ?? '#equipo';
?>
        <a class="hero-showcase hero-team" href="<?= htmlspecialchars($heroTeamHref, ENT_QUOTES) ?>" aria-label="Conoce al equipo: Rebeca y Jónatan, cofundadores de Soto Digital">
            <span class="hero-person hero-person-a">
                <img src="/img/equipo/rebeca.webp" width="400" height="400" alt="" loading="lazy" decoding="async">
                <span class="hero-person-name"><strong>Rebeca</strong> CEO y cofundadora</span>
            </span>
            <span class="hero-person hero-person-b">
                <img src="/img/equipo/jonatan.webp" width="400" height="400" alt="" loading="lazy" decoding="async">
                <span class="hero-person-name"><strong>Jónatan</strong> CCO y cofundador</span>
            </span>
            <span class="hero-team-note">Un equipo contigo en cada paso.</span>
        </a>

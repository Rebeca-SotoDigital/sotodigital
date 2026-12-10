document.addEventListener("DOMContentLoaded", () => {
    const button = document.getElementById("mobile-menu");
    const nav = document.getElementById("nav-links");
    if (!button || !nav) return;
    const close = () => {
        nav.classList.remove("active");
        button.setAttribute("aria-expanded", "false");
        button.setAttribute("aria-label", "Abrir menú");
    };
    button.addEventListener("click", () => {
        const open = nav.classList.toggle("active");
        button.setAttribute("aria-expanded", String(open));
        button.setAttribute("aria-label", open ? "Cerrar menú" : "Abrir menú");
    });
    nav.querySelectorAll("a").forEach(link => link.addEventListener("click", close));
    document.addEventListener("click", event => {
        if (!nav.contains(event.target) && !button.contains(event.target)) close();
    });
    document.addEventListener("keydown", event => {
        if (event.key === "Escape" && nav.classList.contains("active")) {
            close();
            button.focus();
        }
    });
    window.matchMedia("(min-width: 993px)").addEventListener("change", close);
});

document.addEventListener("DOMContentLoaded", () => {
    if (!("IntersectionObserver" in window)) return;

    const whatsapp = document.querySelector(".whatsapp-float");
    const actions = document.querySelector(".campaign-form-actions");
    if (whatsapp && actions) {
        const formObserver = new IntersectionObserver(([entry]) => {
            whatsapp.hidden = entry.isIntersecting;
        }, { rootMargin: "0px 0px 24px 0px" });
        formObserver.observe(actions);
    }

    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const revealObserver = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add("section-arrive");
            revealObserver.unobserve(entry.target);
        });
    });
    const home = document.querySelector(".home-page");
    // Reveal smaller groups on the home page so they also enter in sequence on narrow screens.
    const targets = home
        ? home.querySelectorAll(".section-heading, .service-row, .project-card, .led-photo, .led-copy, .process-grid article, .faq-list details, .team-grid article, #contacto > .container")
        : document.querySelectorAll("#contenido > section:not(#hero) > .container");
    targets.forEach(target => {
        if (target.getBoundingClientRect().top >= window.innerHeight) {
            revealObserver.observe(target);
        }
    });

    // "¿Dónde estás?" cards are visible from the start. Every time the group crosses
    // the middle of the screen, scrolling down or up, they vanish and bounce back in
    // one by one. The first report (page load) is ignored, so nothing moves on load.
    const solutions = home && home.querySelector(".solutions-grid");
    if (solutions) {
        let loaded = false;
        const cardsObserver = new IntersectionObserver(([entry]) => {
            if (!loaded) {
                loaded = true;
                return;
            }
            if (!entry.isIntersecting) return;
            solutions.classList.remove("cards-arrive");
            void solutions.offsetWidth; // restart the animation
            solutions.classList.add("cards-arrive");
        }, { rootMargin: "-49% 0px -50% 0px" });
        cardsObserver.observe(solutions);
    }
});

document.addEventListener("DOMContentLoaded", () => {
    const track = document.getElementById("testimonios-lista");
    if (!track) return;

    const controls = document.querySelector("[data-testimonials-controls]");
    const toggle = controls.querySelector("[data-testimonials-toggle]");
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
    let playing = !reducedMotion.matches;
    let hovered = false;
    let inView = !("IntersectionObserver" in window);
    let timer;

    const cardStep = () => {
        const [first, second] = track.children;
        return second.getBoundingClientRect().left - first.getBoundingClientRect().left;
    };
    const lastPage = () => Math.max(0, Math.round((track.scrollWidth - track.clientWidth) / cardStep()));
    const currentPage = () => Math.min(lastPage(), Math.round(track.scrollLeft / cardStep()));
    const goTo = (page) => {
        const pages = lastPage() + 1;
        const target = ((page % pages) + pages) % pages;
        track.scrollTo({ left: target * cardStep(), behavior: reducedMotion.matches ? "auto" : "smooth" });
    };
    const scheduleRotation = () => {
        window.clearTimeout(timer);
        if (!playing || hovered || !inView || document.hidden || track.matches(":focus-within")) return;
        timer = window.setTimeout(() => {
            goTo(currentPage() + 1);
            scheduleRotation();
        }, 6000);
    };
    const setPlaying = (state) => {
        playing = state;
        toggle.dataset.state = state ? "playing" : "paused";
        toggle.setAttribute("aria-label", state ? "Pausar rotación de testimonios" : "Reproducir testimonios");
        toggle.title = state ? "Pausar" : "Reproducir";
        scheduleRotation();
    };

    controls.querySelectorAll("[data-testimonials-nav]").forEach(button => button.addEventListener("click", () => {
        goTo(currentPage() + (button.dataset.testimonialsNav === "next" ? 1 : -1));
        scheduleRotation();
    }));
    toggle.addEventListener("click", () => setPlaying(!playing));
    track.addEventListener("pointerenter", (event) => {
        if (event.pointerType !== "mouse") return;
        hovered = true;
        scheduleRotation();
    });
    track.addEventListener("pointerleave", (event) => {
        if (event.pointerType !== "mouse") return;
        hovered = false;
        scheduleRotation();
    });
    track.addEventListener("focusin", scheduleRotation);
    track.addEventListener("focusout", () => window.requestAnimationFrame(scheduleRotation));
    document.addEventListener("visibilitychange", scheduleRotation);
    reducedMotion.addEventListener("change", () => {
        if (reducedMotion.matches && playing) setPlaying(false);
    });

    if ("IntersectionObserver" in window) {
        const observer = new IntersectionObserver(([entry]) => {
            inView = entry.isIntersecting;
            scheduleRotation();
        });
        observer.observe(track);
    }

    setPlaying(playing);
    controls.hidden = false;
});

// Play presentation videos while visible; respect a manual pause.
document.addEventListener("DOMContentLoaded", () => {
    if (!("IntersectionObserver" in window)) return;
    document.querySelectorAll("video[data-viewport-video]").forEach(video => {
        let visible = false;
        let manuallyPaused = false;
        let automaticPause = false;
        const pauseOutside = () => {
            if (video.paused) return;
            automaticPause = true;
            video.pause();
        };
        const update = () => {
            if (!visible || document.hidden) { pauseOutside(); return; }
            if (manuallyPaused || video.ended || !video.paused) return;
            const playback = video.play();
            if (playback) playback.then(() => {
                if (!visible || document.hidden) pauseOutside();
            }).catch(() => {});
        };
        video.addEventListener("pause", () => {
            if (!automaticPause && !video.ended) manuallyPaused = true;
            automaticPause = false;
        });
        video.addEventListener("play", () => {
            manuallyPaused = false;
            if (!visible || document.hidden) pauseOutside();
        });
        const observer = new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting && entry.intersectionRatio >= 0.5;
            update();
        }, { threshold: [0, 0.5] });
        observer.observe(video);
        document.addEventListener("visibilitychange", update);
    });
});

<script setup>
import { useTranslations } from '@/Composables/useTranslations.js';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { useOgMeta } from '@/Composables/useOgMeta';
import { useIntersectionReveal } from '@/Composables/useIntersectionReveal';
import { useCountUp } from '@/Composables/useCountUp';
import { useTiltEffect } from '@/Composables/useTiltEffect';
import { useImageFallback } from '@/Composables/useImageFallback.js';
import NewsletterForm from '@/Components/NewsletterForm.vue';
import TeamCrest from '@/Components/TeamCrest.vue';
import LiveStreamModal from '@/Components/LiveStreamModal.vue';
import ConteggioAllaPartita from '@/Components/Home/ConteggioAllaPartita.vue';
import StrisciaSponsor from '@/Components/Home/StrisciaSponsor.vue';
import EventiInHome from '@/Components/Home/EventiInHome.vue';
import BannerPromozionale from '@/Components/Home/BannerPromozionale.vue';
import PopupMatchDay from '@/Components/Home/PopupMatchDay.vue';
import { isExternalLink, externalLinkAttrs } from '@/Support/menuLinks.js';
import { useLocale } from '@/Composables/useLocale.js';
import { useSafeUrl } from '@/Composables/useSafeUrl.js';
import { testoAlternativo } from '@/Support/testoAlternativo.js';
import { aspettaLaScelta, conAudioSpento, giaAperta, ricordaAperta } from '@/Support/aperturaAutomaticaDellaDiretta.js';

const { safeUrl } = useSafeUrl();
const { onImgError } = useImageFallback();
const { formatDate, formatTime } = useLocale();
const $t = useTranslations();

const props = defineProps({
    nextGame: {
        type: Object,
        default: null,
    },
    latestNews: {
        type: Array,
        default: () => [],
    },
    heroSlides: {
        type: Array,
        default: () => [],
    },
    // App\Support\MatchDay: attivo, inCasa, gara di oggi, pop-up.
    matchDay: {
        type: Object,
        default: () => ({ attivo: false, inCasa: false, gara: null, popup: null }),
    },
    sponsor: {
        type: Array,
        default: () => [],
    },
    eventi: {
        type: Array,
        default: () => [],
    },
    // Banner fra la partita e i partner (es. Guida al Volley), o null.
    bannerPromo: {
        type: Object,
        default: null,
    },
});

// Nel Match Day la sezione mostra la gara di oggi anche dopo il fischio
// d'inizio, quando la «prossima partita» sarebbe già quella della settimana
// dopo.
const partita = computed(() => props.matchDay?.gara ?? props.nextGame);
const matchDayAttivo = computed(() => Boolean(props.matchDay?.attivo));
// Il pulsante dei biglietti nella fascia: gare in casa, prima del fischio
// d'inizio, come il pop-up.
const bigliettiInVendita = computed(() => Boolean(props.matchDay?.inCasa)
    && Date.parse(props.matchDay?.gara?.match_date ?? '') > Date.now());
// Il pulsante del riquadro della partita: stessa regola, sulla gara mostrata
// (oggi o la prossima). In trasferta i biglietti li vende la squadra di casa.
const bigliettiDellaPartita = computed(() => Boolean(partita.value?.in_casa)
    && Date.parse(partita.value?.match_date ?? '') > Date.now());
const urlBigliettiMatchDay = computed(() => safeUrl(props.matchDay?.urlBiglietti, route('ticketing.page', 'biglietteria')));

const oraDellaPartita = computed(() => (partita.value?.match_date
    ? formatTime(partita.value.match_date)
    : ''));

// Accesa a mano senza una gara oggi, la fascia mostra la prossima: con la sola
// ora sembrerebbe in programma stasera.
const quandoNellaFascia = computed(() => {
    if (!partita.value?.match_date) return '';

    return props.matchDay?.gara
        ? oraDellaPartita.value
        : formatDate(partita.value.match_date, { weekday: 'long', day: 'numeric', month: 'long', year: undefined, hour: '2-digit', minute: '2-digit' });
});

// Diretta della prossima gara: le piattaforme conosciute si aprono in una
// finestra dentro al sito, le altre in una scheda nuova (il link resta un link).
const activeStream = ref(null);

const apriLaDiretta = ({ audioSpento = false } = {}) => {
    activeStream.value = {
        title: `${partita.value?.home_team?.name ?? ''} — ${partita.value?.away_team?.name ?? ''}`,
        embedUrl: audioSpento ? conAudioSpento(partita.value.stream_embed_url) : partita.value.stream_embed_url,
        url: partita.value.stream_url,
        sponsor: partita.value.diretta_sponsor ?? null,
    };
};

const openNextGameStream = (event) => {
    if (!partita.value?.stream_embed_url) {
        return;
    }

    event.preventDefault();
    apriLaDiretta();
};

const closeStream = () => {
    activeStream.value = null;
};

const page = usePage();

// A gara in corso la diretta si apre da sola (MatchDay::apriDiretta). Il
// pop-up intanto aspetta: torna solo se la diretta non può partire (consenso
// di marketing, meno movimento: aperturaAutomaticaDellaDiretta.js).
const popupInAttesa = ref(Boolean(props.matchDay?.apriDiretta));
let smettiDiAspettare = null;

onMounted(() => {
    const gara = props.matchDay?.gara;

    if (!popupInAttesa.value || !gara?.stream_embed_url || giaAperta(gara.id)) {
        return;
    }

    smettiDiAspettare = aspettaLaScelta({
        versione: page.props.consensoCookie?.versione ?? null,
        decidi: (puoPartire) => {
            if (!puoPartire) {
                popupInAttesa.value = false;

                return;
            }

            ricordaAperta(gara.id);
            apriLaDiretta({ audioSpento: true });
        },
    });
});

onUnmounted(() => smettiDiAspettare?.());

// Impostazioni home dal backend con fallback
const settings = computed(() => page.props.siteSettings ?? {});
const homeSettings = computed(() => settings.value.home ?? {});

// Le slide arrivano dal pannello (Slide Hero): senza slide caricate resta lo
// sfondo del blocco, non due immagini scelte nel codice.
const slides = computed(() => (props.heroSlides ?? []).map(s => typeof s === 'string' ? s : (s.image || s.url || s)));

// Testo alternativo di una slide (hero e fascia di foto): il titolo dato in
// pannello, altrimenti il nome della squadra. Mai vuoto: sono foto vere, non
// sfondi, e l'audit SEO del 14/10/2026 le contava fra le immagini mute.
const testoDellaSlide = (index) => testoAlternativo(props.heroSlides?.[index]?.title, 'Savino Del Bene Volley');

// Hero testi dal backend con fallback
const heroTitle = computed(() => homeSettings.value.hero_title ?? '');
const heroSubtitle = computed(() => homeSettings.value.hero_subtitle ?? '');
const heroTagline = computed(() => homeSettings.value.hero_tagline || $t('home.hero_tagline'));
const heroCta1Label = computed(() => homeSettings.value.hero_cta1_label || $t('home.hero_cta1'));
const heroCta1Url = computed(() => safeUrl(homeSettings.value.hero_cta1_url, '/stagione'));
const heroCta2Label = computed(() => homeSettings.value.hero_cta2_label || $t('home.hero_cta2'));
const heroCta2Url = computed(() => safeUrl(homeSettings.value.hero_cta2_url, route('ticketing.page', 'biglietteria')));
const heroVideoUrl = computed(() => homeSettings.value.hero_video_url || null);

// Le slide arrivano dal CMS: interpolarle in una stringa `style` permetterebbe
// di chiudere l'apice e iniettare altre dichiarazioni CSS. La forma a oggetto
// assegna la sola proprietà background-image, e il valore va comunque quotato
// (apici, backslash e parentesi escapati) perché resti un url() valido.
const slideBackground = (slide) => {
    if (typeof slide !== 'string' || slide.trim() === '') return {};
    const escaped = slide
        .replace(/[\\"]/g, String.raw`\$&`)   // backslash e doppi apici
        .replace(/[\n\r]/g, '');      // niente a capo dentro url()
    return { backgroundImage: `url("${escaped}")` };
};

// Le slide dopo la prima sono sfondi CSS: un background-image si scarica
// appena l'elemento esiste, anche a opacita' zero. Con dieci slide da
// 300-450 KB il telefono scaricava 3-4 MB prima di mostrare la prima foto
// (Lighthouse mobile: LCP 20 s). Si assegna lo sfondo solo alla slide in
// scena e alla successiva, cosi' la dissolvenza la trova gia' pronta.
//
// La prima e' un <img> con le due misure (`hero_mobile` 1200 px in WebP e
// `hero` 1920 px), la stessa serie precaricata dall'HTML servito
// (PublicController::primaSlideDaPrecaricare). Gli sfondi si assegnano solo
// dopo il montaggio, quando si sa quanto e' largo lo schermo: sul telefono
// prendono la misura piccola.
const slidePronte = ref(new Set([0]));
const schermoPiccolo = ref(false);
const versioneMobile = (index) => props.heroSlides?.[index]?.image_mobile || null;
const srcsetDellaSlide = (index) => {
    const mobile = versioneMobile(index);

    return mobile ? `${mobile} 1200w, ${slides.value[index]} 1920w` : undefined;
};
const sfondoDellaSlide = (slide, index) => {
    if (!slidePronte.value.has(index)) return {};

    return slideBackground(schermoPiccolo.value && versioneMobile(index) ? versioneMobile(index) : slide);
};

// Stats section dal backend con fallback
const statsTitle = computed(() => homeSettings.value.stats_title || $t('home.stats_title'));
const statsSubtitle = computed(() => homeSettings.value.stats_subtitle || $t('home.stats_subtitle'));
// I numeri del club si modificano in Impostazioni → Homepage: l'elenco che
// stava qui compariva online senza che in redazione esistesse.
const stats = computed(() => {
    const values = homeSettings.value.stats;

    return Array.isArray(values) ? values : [];
});

// CTA Banner dal backend con fallback
const ctaTicketingTitle = computed(() => homeSettings.value.cta_ticketing_title || $t('home.cta_ticketing_title'));
const ctaTicketingText = computed(() => homeSettings.value.cta_ticketing_text || $t('home.cta_ticketing_text'));
const ctaTicketingUrl = computed(() => safeUrl(homeSettings.value.cta_ticketing_url, route('ticketing.page', 'biglietteria')));
const ctaShopTitle = computed(() => homeSettings.value.cta_shop_title || $t('home.cta_shop_title'));
const ctaShopText = computed(() => homeSettings.value.cta_shop_text || $t('home.cta_shop_text'));
const ctaShopUrl = computed(() => safeUrl(homeSettings.value.cta_shop_url, '/shop'));

// === SLIDESHOW ===
const currentSlide = ref(0);
const previousSlide = ref(-1);
const isTransitioning = ref(false);
const slidesContainer = ref(null);
let slideInterval;

// Pausa del movimento della pagina (WCAG 2.2.2): slideshow, video, particelle,
// la striscia delle foto e i bagliori dei pulsanti si muovono da soli per piu'
// di cinque secondi, quindi serve un modo per fermarli. Le animazioni CSS si
// fermano con la classe `movimento-fermo` sulla radice (animation-play-state).
// Parte gia' fermo per chi ha chiesto meno movimento al sistema.
const movimentoFermo = ref(false);
const heroVideo = ref(null);
let ripartiParticelle = null;

watch(currentSlide, (indice) => {
    slidePronte.value.add(indice);
    if (slides.value.length > 0) {
        slidePronte.value.add((indice + 1) % slides.value.length);
    }
});

const avviaSlideshow = () => {
    clearInterval(slideInterval);

    if (!movimentoFermo.value && slides.value.length > 1) {
        slideInterval = setInterval(nextSlideAuto, 6000);
    }
};

const alternaMovimento = () => {
    movimentoFermo.value = !movimentoFermo.value;

    if (movimentoFermo.value) {
        clearInterval(slideInterval);
        heroVideo.value?.pause();
    } else {
        avviaSlideshow();
        heroVideo.value?.play()?.catch(() => {});
        ripartiParticelle?.();
    }
};
let cleanupTimeout = null; // Fallback safety timer

// Cleanup: chiamato quando il fade-in della slide corrente è completato
const cleanupTransition = () => {
    previousSlide.value = -1;
    isTransitioning.value = false;
    if (cleanupTimeout) {
        clearTimeout(cleanupTimeout);
        cleanupTimeout = null;
    }
};

// Listener per transitionend sull'elemento slide corrente
const onSlideTransitionEnd = (event) => {
    // Ascolta solo transition di opacity sulle .hero-slide (non sugli inner)
    if (event.propertyName === 'opacity' && event.target.classList.contains('hero-slide') && event.target.classList.contains('is-current')) {
        cleanupTransition();
    }
};

const doTransition = (nextIndex) => {
    if (isTransitioning.value) return;
    previousSlide.value = currentSlide.value;
    currentSlide.value = nextIndex;
    isTransitioning.value = true;
    // Fallback: se transitionend non arriva (es. tab in background),
    // cleanup dopo 3s per sicurezza
    cleanupTimeout = setTimeout(cleanupTransition, 3000);
};

const nextSlideAuto = () => {
    // Con una sola slide (o nessuna) non c'è niente da ruotare: il resto
    // dell'espressione dividerebbe per zero e finirebbe a NaN.
    if (slides.value.length < 2) {
        return;
    }

    doTransition((currentSlide.value + 1) % slides.value.length);
};

// Navigazione manuale (click sugli indicatori)
const goToSlide = (index) => {
    if (index === currentSlide.value || isTransitioning.value) return;
    doTransition(index);
    // Reset timer auto (resta fermo se il visitatore ha messo in pausa)
    avviaSlideshow();
};

// Slide class helper: 3 stati distinti
const getSlideClass = (index) => {
    if (index === currentSlide.value) return 'is-current';    // Fade in, z-index:2
    if (index === previousSlide.value) return 'is-previous';  // Resta visibile, z-index:1
    return 'is-hidden';                                       // Nascosta, z-index:0
};

// === HERO TEXT REVEAL ===
const heroRevealed = ref(false);

// === PARALLAX ===
const parallaxOffset = ref(0);
let ticking = false;

const handleScroll = () => {
    if (!ticking) {
        requestAnimationFrame(() => {
            // Ferma il calcolo se l'hero è fuori viewport (ottimizzazione)
            const scrollY = window.scrollY;
            if (scrollY < window.innerHeight * 1.5) {
                parallaxOffset.value = scrollY;
            }
            ticking = false;
        });
        ticking = true;
    }
};

const parallaxBgStyle = computed(() => ({
    transform: `translateY(${parallaxOffset.value * 0.3}px)`,
}));

const parallaxContentStyle = computed(() => ({
    transform: `translateY(${parallaxOffset.value * -0.08}px)`,
    opacity: Math.max(0, 1 - parallaxOffset.value / 800),
}));

// === GOLD PARTICLES (Canvas) ===
const particleCanvas = ref(null);
let particleAnimId = null;
let canvasObserver = null;
let particles = [];
let resizeHandler = null;
const PARTICLE_COUNT = 45;

class GoldParticle {
    constructor(w, h) {
        this.reset(w, h, true);
    }
    reset(w, h, initial = false) {
        this.x = Math.random() * w;
        this.y = initial ? Math.random() * h : h + 10;
        this.size = Math.random() * 3 + 1;
        this.speedY = -(Math.random() * 0.6 + 0.15);
        this.speedX = (Math.random() - 0.5) * 0.4;
        this.opacity = Math.random() * 0.5 + 0.2;
        this.fadeSpeed = Math.random() * 0.003 + 0.001;
        this.wobbleAmp = Math.random() * 0.8;
        this.wobbleSpeed = Math.random() * 0.02 + 0.01;
        this.wobbleOffset = Math.random() * Math.PI * 2;
        this.life = 0;
    }
    update(w, h) {
        this.life++;
        this.y += this.speedY;
        this.x += this.speedX + Math.sin(this.life * this.wobbleSpeed + this.wobbleOffset) * this.wobbleAmp;
        this.opacity -= this.fadeSpeed;
        if (this.y < -10 || this.opacity <= 0) {
            this.reset(w, h);
        }
    }
    draw(ctx) {
        ctx.save();
        ctx.globalAlpha = this.opacity;
        ctx.fillStyle = '#F8269C';
        ctx.shadowBlur = this.size * 3;
        ctx.shadowColor = 'rgba(201, 168, 76, 0.6)';
        ctx.beginPath();
        ctx.arc(this.x, this.y, this.size, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
    }
}

const initParticles = () => {
    const canvas = particleCanvas.value;
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const parent = canvas.parentElement;

    resizeHandler = () => {
        canvas.width = parent.offsetWidth;
        canvas.height = parent.offsetHeight;
    };
    resizeHandler();
    window.addEventListener('resize', resizeHandler);

    particles = Array.from({ length: PARTICLE_COUNT }, () => new GoldParticle(canvas.width, canvas.height));

    let isAnimating = false;

    const animate = () => {
        if (!isAnimating || movimentoFermo.value) {
            particleAnimId = null;
            return;
        }
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        particles.forEach(p => {
            p.update(canvas.width, canvas.height);
            p.draw(ctx);
        });
        particleAnimId = requestAnimationFrame(animate);
    };

    ripartiParticelle = () => {
        if (isAnimating && !particleAnimId) animate();
    };

    if (typeof IntersectionObserver !== 'undefined') {
        canvasObserver = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting) {
                if (!isAnimating) {
                    isAnimating = true;
                    animate();
                }
            } else {
                isAnimating = false;
                if (particleAnimId) {
                    cancelAnimationFrame(particleAnimId);
                    particleAnimId = null;
                }
            }
        });
        canvasObserver.observe(canvas);
    } else {
        isAnimating = true;
        animate();
    }
};

// === COUNT UP ===
const { displayValues, startCountUp } = useCountUp({ duration: 2200 });
const statsSection = ref(null);
const statsRevealed = ref(false);

// === REVEAL ON SCROLL ===
const { setupReveal: setupMatchReveal } = useIntersectionReveal({ staggerDelay: 150 });
const { setupReveal: setupNewsReveal } = useIntersectionReveal({ staggerDelay: 180 });
const { setupReveal: setupStatsReveal } = useIntersectionReveal({ staggerDelay: 130 });
const { setupReveal: setupCtaReveal } = useIntersectionReveal({ staggerDelay: 200 });

const matchSection = ref(null);
const newsSection = ref(null);
const statsContainer = ref(null);
const ctaSection = ref(null);

// === TILT 3D ===
const { createTiltHandlers, getTiltStyle, getGlareStyle } = useTiltEffect({
    maxTilt: 6,
    perspective: 1200,
    glareOpacity: 0.12,
});

// Cache degli handler per evitare ricreazione ad ogni render
const tiltHandlersCache = {};
const getCachedTiltHandlers = (index) => {
    if (!tiltHandlersCache[index]) {
        tiltHandlersCache[index] = createTiltHandlers(index);
    }
    return tiltHandlersCache[index];
};

// === LIFECYCLE ===
onMounted(async () => {
    movimentoFermo.value = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    // Fino a 1200 px fisici basta la misura per telefono (`hero_mobile`).
    schermoPiccolo.value = window.innerWidth * (window.devicePixelRatio || 1) <= 1200;
    if (slides.value.length > 1) {
        slidePronte.value.add(1);
    }

    // Slideshow — transitionend per cleanup senza scatti
    if (!heroVideoUrl.value) {
        if (slidesContainer.value) {
            slidesContainer.value.addEventListener('transitionend', onSlideTransitionEnd);
        }

        avviaSlideshow();
    } else if (!movimentoFermo.value) {
        // Niente attributo autoplay: il video parte da qui, e solo se il
        // visitatore non ha chiesto di ridurre il movimento.
        heroVideo.value?.play()?.catch(() => {});
    }

    // Parallax
    window.addEventListener('scroll', handleScroll, { passive: true });

    // Hero text reveal con ritardo per effetto drammatico
    setTimeout(() => {
        heroRevealed.value = true;
    }, 300);

    // Particelle dorate
    await nextTick();
    initParticles();

    // Setup reveal on scroll per le sezioni
    if (matchSection.value) setupMatchReveal(matchSection.value);
    if (newsSection.value) setupNewsReveal(newsSection.value);
    if (statsContainer.value) setupStatsReveal(statsContainer.value);
    if (ctaSection.value) setupCtaReveal(ctaSection.value);

    // Count-up con IntersectionObserver
    if (statsSection.value && typeof IntersectionObserver !== 'undefined') {
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries[0].isIntersecting && !statsRevealed.value) {
                    statsRevealed.value = true;
                    startCountUp(stats.value);
                    observer.disconnect();
                }
            },
            { threshold: 0.3 }
        );
        observer.observe(statsSection.value);
    }
});

onUnmounted(() => {
    clearInterval(slideInterval);
    if (cleanupTimeout) clearTimeout(cleanupTimeout);
    if (slidesContainer.value) {
        slidesContainer.value.removeEventListener('transitionend', onSlideTransitionEnd);
    }
    window.removeEventListener('scroll', handleScroll);
    if (resizeHandler) window.removeEventListener('resize', resizeHandler);
    if (particleAnimId) cancelAnimationFrame(particleAnimId);
    if (canvasObserver) canvasObserver.disconnect();
});

// === UTILS ===
const formattedMatchDate = computed(() => {
    if (!partita.value?.match_date) return null;
    return formatDate(partita.value.match_date, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
});

const formatNewsDate = (dateStr) => {
    if (!dateStr) return '';
    return formatDate(dateStr);
};

const ogMeta = useOgMeta({
    title: $t('home.og_title'),
    description: $t('home.og_description'),
});
</script>

<template>
    <Head>
        <title>{{ ogMeta.title }}</title>
        <meta name="description" :content="ogMeta.description" />
        <meta property="og:title" :content="ogMeta.title" />
        <meta property="og:description" :content="ogMeta.description" />
        <meta property="og:image" :content="ogMeta.image" />
        <meta property="og:url" :content="ogMeta.url" />
        <meta property="og:type" :content="ogMeta.type" />
    </Head>
    <PublicLayout :class="{ 'movimento-fermo': movimentoFermo }">
        <!-- HERO SECTION -->
        <div class="hero-wrapper relative w-full min-h-screen flex items-center bg-gray-900 overflow-hidden">
            <!-- Background Images (Cinematic Ken Burns Crossfade) with Parallax -->
            <div ref="slidesContainer" class="absolute inset-0 w-full h-full will-change-transform" :style="parallaxBgStyle">
                <!-- Video Background Fallback se heroVideoUrl è presente -->
                <div v-if="heroVideoUrl" class="absolute inset-0 w-full h-full z-[1]">
                    <video 
                        ref="heroVideo"
                        loop 
                        muted 
                        playsinline 
                        :poster="slides[0]"
                        class="absolute inset-0 w-full h-full object-cover object-center"
                    >
                        <source :src="heroVideoUrl" type="video/mp4" />
                    </video>
                </div>
                <!-- Altrimenti Slideshow -->
                <template v-else>
                    <div 
                        v-for="(slide, index) in slides"
                        :key="'slide-' + index"
                        class="hero-slide absolute inset-0 w-full h-full"
                        :class="getSlideClass(index)"
                    >
                        <img 
                            v-if="index === 0"
                            :src="slide"
                            :srcset="srcsetDellaSlide(index)"
                            sizes="100vw"
                            width="1920"
                            height="1080"
                            :alt="testoDellaSlide(index)"
                            fetchpriority="high"
                            decoding="sync"
                            class="absolute inset-0 w-full h-full object-cover object-center hero-slide-inner"
                            :class="{ 'ken-burns-active': currentSlide === index || previousSlide === index }"
                            @error="onImgError"
                        />
                        <div 
                            v-else
                            class="absolute inset-0 w-full h-full bg-cover bg-center bg-no-repeat hero-slide-inner"
                            :class="{ 'ken-burns-active': currentSlide === index || previousSlide === index }"
                            :style="sfondoDellaSlide(slide, index)"
                        ></div>
                    </div>
                </template>
            </div>
            
            <!-- Gold Particles Canvas -->
            <canvas 
                ref="particleCanvas" 
                class="absolute inset-0 w-full h-full z-[2] pointer-events-none"
                aria-hidden="true"
            ></canvas>
            
            <!-- Cinematic Gradient Overlay -->
            <div class="absolute inset-0 z-[3]">
                <!-- Left-side deep gradient for text readability -->
                <div class="absolute inset-0 bg-gradient-to-r from-gray-900/35 via-gray-900/10 to-transparent"></div>
                <!-- Bottom vignette for depth -->
                <div class="absolute inset-0 bg-gradient-to-t from-gray-900/20 via-transparent to-transparent"></div>
                <!-- Subtle film grain texture -->
                <div class="absolute inset-0 opacity-[0.03] mix-blend-overlay" style="background-image: url('data:image/svg+xml,%3Csvg viewBox=%220 0 200 200%22 xmlns=%22http://www.w3.org/2000/svg%22%3E%3Cfilter id=%22noise%22%3E%3CfeTurbulence type=%22fractalNoise%22 baseFrequency=%220.65%22 numOctaves=%223%22 stitchTiles=%22stitch%22/%3E%3C/filter%3E%3Crect width=%22100%25%22 height=%22100%25%22 filter=%22url(%23noise)%22/%3E%3C/svg%3E');"></div>
            </div>
            
            <!-- Pausa del movimento (WCAG 2.2.2). Sempre presente: le particelle
                 e i bagliori si muovono anche con una slide sola. L'etichetta
                 cambia con lo stato, quindi niente aria-pressed (lo screen
                 reader leggerebbe "Riprendi, premuto"). -->
            <button
                type="button"
                class="absolute bottom-20 right-4 sm:bottom-6 sm:right-6 z-20 inline-flex items-center gap-2 rounded-full bg-black/60 px-3 py-2 text-xs font-semibold text-white hover:bg-black/80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                @click="alternaMovimento"
            >
                <svg v-if="!movimentoFermo" class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5h4v14H6zM14 5h4v14h-4z" /></svg>
                <svg v-else class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
                {{ movimentoFermo ? $t('accessibilita.resume_motion') : $t('accessibilita.pause_motion') }}
            </button>

            <!-- Slide Indicators -->
            <div v-if="!heroVideoUrl" class="absolute bottom-8 left-1/2 -translate-x-1/2 z-20 flex gap-3">
                <button
                    v-for="(slide, index) in slides"
                    :key="'indicator-' + index"
                    type="button"
                    class="group relative h-1 rounded-full transition-all duration-700 overflow-hidden py-5 -my-5"
                    :class="currentSlide === index ? 'w-12 bg-white/30' : 'w-6 bg-white/20 hover:bg-white/30'"
                    :aria-label="$t('accessibilita.go_to_slide', { n: index + 1, total: slides.length })"
                    :aria-current="currentSlide === index ? 'true' : undefined"
                    @click="goToSlide(index)"
                >
                    <span 
                        v-if="currentSlide === index"
                        class="absolute inset-x-0 top-1/2 -translate-y-1/2 h-1 bg-white rounded-full origin-left slide-progress"
                    ></span>
                </button>
            </div>
            
            <!-- Content with Parallax -->
            <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full py-20 will-change-transform" :style="parallaxContentStyle">
                <div class="max-w-4xl lg:max-w-5xl ml-auto text-right">
                    <!-- Badge Campioni del Mondo -->
                    <div 
                        class="badge-campioni inline-flex items-center gap-2 mb-6 px-4 py-2 rounded-full border border-savino-fucsia/40 bg-savino-fucsia/10 backdrop-blur-sm"
                        :class="{ 'badge-revealed': heroRevealed }"
                    >
                        <span class="badge-icon text-lg" aria-hidden="true">🏆</span>
                        <span class="text-savino-fucsia-chiaro text-xs sm:text-sm font-bold uppercase tracking-[0.2em]">
                            {{ $t('home.world_champions') }}
                        </span>
                        <span class="badge-glow"></span>
                    </div>

                    <!-- Titolo con Text Reveal -->
                    <h1 class="text-white font-sans font-black text-4xl sm:text-5xl md:text-6xl lg:text-7xl xl:text-8xl leading-none tracking-tighter mb-4 drop-shadow-[0_4px_4px_rgba(0,0,0,0.8)] uppercase">
                        <span 
                            class="hero-text-reveal block break-words lg:whitespace-nowrap" 
                            :class="{ 'revealed': heroRevealed }"
                        >
                            {{ heroTitle }}
                        </span>
                        <span 
                            class="hero-text-reveal hero-text-delay block text-savino-fucsia-chiaro mt-2" 
                            :class="{ 'revealed': heroRevealed }"
                        >
                            {{ heroSubtitle }}
                        </span>
                    </h1>
                    <p 
                        class="hero-text-reveal hero-text-delay-2 text-white font-sans font-bold text-2xl sm:text-3xl md:text-4xl tracking-widest uppercase mb-12 drop-shadow-[0_2px_4px_rgba(0,0,0,0.8)]"
                        :class="{ 'revealed': heroRevealed }"
                    >
                        {{ heroTagline }}
                    </p>
                    
                    <!-- CTA con Glow pulsante -->
                    <div 
                        class="hero-text-reveal hero-text-delay-3 flex flex-col sm:flex-row gap-4 justify-end"
                        :class="{ 'revealed': heroRevealed }"
                    >
                        <component
                            :is="partita?.stream_embed_url ? 'button' : 'a'"
                            v-if="matchDay?.direttaVicina && partita?.stream_url"
                            :type="partita.stream_embed_url ? 'button' : undefined"
                            :href="partita.stream_embed_url ? undefined : partita.stream_url"
                            :target="partita.stream_embed_url ? undefined : '_blank'"
                            :rel="partita.stream_embed_url ? undefined : 'noopener noreferrer'"
                            class="inline-flex items-center justify-center gap-3 px-8 py-4 border-2 border-white bg-white text-savino-blue hover:bg-savino-fucsia hover:border-savino-fucsia hover:text-white text-sm font-bold uppercase tracking-widest transition-all duration-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                            data-hero-diretta
                            @click="openNextGameStream"
                        >
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
                            {{ $t('stream.watch') }}
                        </component>
                        <!-- Gli indirizzi arrivano dalle impostazioni: uno esterno
                             (Vivaticket) con <Link> partirebbe come XHR e il
                             pulsante non porterebbe da nessuna parte. -->
                        <component
                            :is="isExternalLink(heroCta1Url) ? 'a' : Link"
                            v-bind="externalLinkAttrs(heroCta1Url)"
                            :href="heroCta1Url" 
                            class="cta-glow-gold inline-flex items-center justify-center px-8 py-4 border-2 border-savino-fucsia bg-gray-900/40 hover:bg-savino-fucsia text-white hover:text-white text-sm font-bold uppercase tracking-widest transition-all duration-300 backdrop-blur-sm"
                        >
                            {{ heroCta1Label }}
                        </component>
                        <component
                            :is="isExternalLink(heroCta2Url) ? 'a' : Link"
                            v-bind="externalLinkAttrs(heroCta2Url)"
                            :href="heroCta2Url" 
                            class="cta-glow-red inline-flex items-center justify-center px-8 py-4 border-2 border-[#C42D7E] bg-[#C42D7E] hover:bg-white hover:text-[#C42D7E] hover:border-white text-white text-sm font-bold uppercase tracking-widest transition-all duration-300"
                        >
                            {{ heroCta2Label }}
                        </component>
                    </div>
                </div>
            </div>
        </div>

        <!-- FASCIA MATCH DAY -->
        <div v-if="matchDayAttivo" class="bg-savino-fucsia text-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col md:flex-row items-center justify-center gap-3 md:gap-6 text-center">
                <span class="inline-flex items-center gap-2 font-black uppercase tracking-[0.25em] text-lg whitespace-nowrap">
                    <span class="w-2.5 h-2.5 rounded-full bg-white" aria-hidden="true"></span>
                    {{ $t('home.match_day_badge') }}
                </span>
                <span v-if="partita" class="font-bold uppercase tracking-wide text-sm">
                    {{ partita.home_team?.name }} – {{ partita.away_team?.name }}<template v-if="quandoNellaFascia"> · {{ quandoNellaFascia }}</template><template v-if="partita.location"> · {{ partita.location }}</template>
                </span>
                <component
                    :is="isExternalLink(urlBigliettiMatchDay) ? 'a' : Link"
                    v-if="bigliettiInVendita"
                    v-bind="externalLinkAttrs(urlBigliettiMatchDay)"
                    :href="urlBigliettiMatchDay"
                    class="inline-flex items-center gap-2 rounded-lg bg-white px-5 py-2 text-savino-blue text-xs font-bold uppercase tracking-wider hover:bg-savino-blue hover:text-white transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                >
                    {{ $t('home.match_day_tickets') }}
                </component>
                <!-- Da un'ora prima del fischio d'inizio la diretta sta qui, in
                     cima: il pulsante della sezione della partita, da telefono,
                     va cercato scorrendo. Stessa regola del pulsante nell'hero. -->
                <component
                    :is="partita.stream_embed_url ? 'button' : 'a'"
                    v-if="matchDay.direttaVicina && partita?.stream_url"
                    :type="partita.stream_embed_url ? 'button' : undefined"
                    :href="partita.stream_embed_url ? undefined : partita.stream_url"
                    :target="partita.stream_embed_url ? undefined : '_blank'"
                    :rel="partita.stream_embed_url ? undefined : 'noopener noreferrer'"
                    class="inline-flex items-center gap-2 rounded-lg bg-savino-blue px-5 py-2 text-white text-xs font-bold uppercase tracking-wider hover:bg-white hover:text-savino-blue transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    data-fascia-diretta
                    @click="openNextGameStream"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
                    {{ $t('stream.watch') }}
                </component>
            </div>
        </div>

        <!-- PROSSIMA PARTITA -->
        <section ref="matchSection" class="relative py-28 overflow-hidden" :class="matchDayAttivo ? 'match-day-scuro' : 'bg-[#e8eaef]'">
            <!-- Subtle diagonal lines pattern filling the white space -->
            <div class="absolute inset-0 opacity-[0.03]" style="background-image: repeating-linear-gradient(135deg, #003063 0px, #003063 1px, transparent 1px, transparent 40px);"></div>
            <!-- Warm radial glow from center -->
            <div class="absolute inset-0" style="background: radial-gradient(ellipse at 50% 60%, rgba(0,48,99,0.06) 0%, transparent 50%);"></div>
            <!-- Large decorative watermark text -->
            <div class="absolute inset-0 flex items-start justify-center pt-8 pointer-events-none select-none overflow-hidden">
                <span aria-hidden="true" class="text-[10rem] md:text-[14rem] font-black uppercase tracking-tighter leading-none whitespace-nowrap" :class="matchDayAttivo ? 'text-white/[0.04]' : 'text-white/[0.55]'">MATCH DAY</span>
            </div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center mb-14" data-reveal>
                    <span v-if="matchDayAttivo" class="inline-flex items-center gap-2 rounded-full bg-savino-fucsia px-4 py-1.5 text-white text-sm font-bold uppercase tracking-[0.3em]">
                        <span class="w-2 h-2 rounded-full bg-white" aria-hidden="true"></span>
                        {{ $t('home.match_day_badge') }}
                    </span>
                    <span v-else class="text-[#B8066A] text-sm font-bold uppercase tracking-[0.3em]">{{ $t('home.next_match_subtitle') }}</span>
                    <h2 class="text-3xl md:text-5xl font-black uppercase tracking-tighter mt-3" :class="matchDayAttivo ? 'text-white' : 'text-savino-blue'">
                        {{ matchDayAttivo && matchDay.gara ? $t('home.match_day_today', { ora: oraDellaPartita }) : $t('home.next_match_title') }}
                    </h2>
                    <div class="w-16 h-1 bg-savino-fucsia mx-auto mt-6"></div>
                </div>
                <div class="max-w-5xl mx-auto match-card-gradient rounded-2xl overflow-hidden shadow-[0_25px_80px_-12px_rgba(0,48,99,0.4)]" style="border-top: 3px solid #F8269C;" data-reveal>
                    <div class="px-8 py-14 md:px-20 md:py-16">
                        <!-- Gli stemmi stanno sopra il nome, quindi un nome lungo che va a
                             capo (es. "Reale Mutua Fenera Chieri '76") spingeva in basso
                             tutta la colonna e i due stemmi finivano a quote diverse.
                             `items-start` con un'altezza minima riservata al nome li tiene
                             fermi qualunque cosa ci sia scritto sotto. -->
                        <div class="flex flex-col md:flex-row items-center md:items-start justify-between gap-10">
                            <!-- Home Team -->
                            <div class="text-center md:text-right flex-1">
                                <TeamCrest
                                    :logo-url="partita?.home_team?.logo_url"
                                    :name="partita?.home_team?.name"
                                    align-class="mx-auto md:ml-auto md:mr-0"
                                />
                                <h3 class="text-white font-black text-xl sm:text-2xl uppercase tracking-tight break-words min-h-[3.5rem] flex items-start justify-center md:justify-end">{{ partita?.home_team?.name ?? 'Savino Del Bene' }}</h3>
                                <span class="text-savino-fucsia-chiaro text-xs font-bold uppercase tracking-widest mt-1 inline-block">{{ $t('home.home_team') }}</span>
                            </div>
                            <!-- VS -->
                            <div class="text-center px-8 md:pt-10">
                                <div aria-hidden="true" class="text-white/10 text-6xl md:text-8xl lg:text-9xl font-black leading-none select-none">VS</div>
                                <div class="-mt-4 bg-savino-fucsia/15 backdrop-blur-sm rounded-lg px-6 py-3 relative">
                                    <div class="text-savino-fucsia-chiaro text-xs font-bold uppercase tracking-widest">{{ partita?.competition_type ?? 'Serie A1' }}</div>
                                    <div class="text-white text-sm font-bold mt-1">{{ formattedMatchDate ?? $t('common.tbd') }}</div>
                                </div>
                            </div>
                            <!-- Away Team -->
                            <div class="text-center md:text-left flex-1">
                                <TeamCrest
                                    :logo-url="partita?.away_team?.logo_url"
                                    :name="partita?.away_team?.name"
                                    align-class="mx-auto md:mr-auto md:ml-0"
                                />
                                <h3 class="text-white font-black text-xl sm:text-2xl uppercase tracking-tight break-words min-h-[3.5rem] flex items-start justify-center md:justify-start">{{ partita?.away_team?.name ?? 'Avversario' }}</h3>
                                <span class="text-white/70 text-xs font-bold uppercase tracking-widest mt-1 inline-block">{{ $t('home.away_team') }}</span>
                            </div>
                        </div>
                        <!-- CTA -->
                        <!-- L'impianto era stampato come sottotitolo della squadra ospite,
                             dove si legge come una sua indicazione: sta sopra i biglietti,
                             che e' l'informazione a cui serve. -->
                        <ConteggioAllaPartita v-if="partita?.match_date" :data="partita.match_date" class="mt-12" />
                        <p v-if="partita?.location" class="text-center text-white/70 text-sm font-bold uppercase tracking-[0.2em] mt-12">
                            {{ partita.location }}
                        </p>
                        <div v-if="bigliettiDellaPartita || partita?.stream_url" class="text-center flex flex-wrap items-center justify-center gap-4" :class="partita?.location ? 'mt-5' : 'mt-12'">
                            <Link v-if="bigliettiDellaPartita" :href="route('ticketing.page', 'biglietteria')" class="cta-glow-gold inline-flex items-center gap-3 bg-savino-fucsia text-white font-bold uppercase tracking-wider text-sm px-10 py-4 rounded-lg hover:bg-savino-fucsia/90 transition-all duration-300 shadow-lg shadow-savino-fucsia/30">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" /></svg>
                                {{ $t('common.buy_tickets') }}
                            </Link>
                            <component
                                :is="partita?.stream_embed_url ? 'button' : 'a'"
                                v-if="partita?.stream_url"
                                :type="partita?.stream_embed_url ? 'button' : undefined"
                                :href="partita?.stream_embed_url ? undefined : partita.stream_url"
                                :target="partita?.stream_embed_url ? undefined : '_blank'"
                                :rel="partita?.stream_embed_url ? undefined : 'noopener noreferrer'"
                                class="inline-flex items-center gap-3 bg-savino-red text-white font-bold uppercase tracking-wider text-sm px-10 py-4 rounded-lg hover:bg-savino-red/90 transition-all duration-300 shadow-lg shadow-savino-red/30"
                                @click="openNextGameStream"
                            >
                                <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                                {{ $t('stream.watch') }}
                            </component>
                        </div>
                    </div>
                </div>
            </div>
        </section>


        <!-- BANNER PROMOZIONALE (dal pannello, solo con un'immagine) -->
        <BannerPromozionale :banner="bannerPromo" />

        <!-- SPONSOR: visibilità venduta ai partner, subito sotto la partita -->
        <StrisciaSponsor :sponsor="sponsor" :fermo="movimentoFermo" @alterna="alternaMovimento" />

        <!-- IL CLUB IN NUMERI -->
        <section v-if="stats.length" ref="statsSection" class="relative py-28 overflow-hidden" style="background: linear-gradient(155deg, #001028 0%, #002244 30%, #003063 55%, #001d3d 80%, #000d1f 100%);">
            <!-- Top shadow: transition from light section above -->
            <div class="absolute top-0 left-0 right-0 h-24" style="background: linear-gradient(180deg, rgba(0,0,0,0.15) 0%, transparent 100%);"></div>
            <!-- Stadium atmosphere: gold-tinted radial glow -->
            <div class="absolute inset-0" style="background: radial-gradient(ellipse at 50% 40%, rgba(201,168,76,0.04) 0%, transparent 60%);"></div>
            <!-- Subtle noise texture for material depth -->
            <div class="absolute inset-0 opacity-[0.03]" style="background-image: url('data:image/svg+xml,%3Csvg viewBox=%220 0 200 200%22 xmlns=%22http://www.w3.org/2000/svg%22%3E%3Cfilter id=%22n%22%3E%3CfeTurbulence type=%22fractalNoise%22 baseFrequency=%220.8%22 numOctaves=%224%22 stitchTiles=%22stitch%22/%3E%3C/filter%3E%3Crect width=%22100%25%22 height=%22100%25%22 filter=%22url(%23n)%22/%3E%3C/svg%3E');"></div>
            <div ref="statsContainer" class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center mb-16" data-reveal>
                    <span class="text-savino-fucsia-chiaro text-sm font-bold uppercase tracking-[0.3em]">{{ statsSubtitle }}</span>
                    <h2 class="text-3xl md:text-5xl font-black text-white uppercase tracking-tighter mt-3">
                        {{ statsTitle }}
                    </h2>
                    <div class="w-16 h-1 bg-savino-fucsia mx-auto mt-6"></div>
                </div>
                <div class="stats-grid grid grid-cols-2 md:grid-cols-4 gap-8 md:gap-0">
                    <div v-for="(stat, index) in stats" :key="stat.label" class="stat-column text-center py-4 px-4 md:px-8" data-reveal>
                        <div class="text-4xl mb-4" aria-hidden="true">{{ stat.icon }}</div>
                        <div class="text-white text-5xl md:text-7xl font-black tracking-tighter countup-value leading-none">
                            <template v-if="statsRevealed">{{ displayValues[index] ?? stat.value }}</template>
                            <span v-else class="invisible">{{ stat.value }}</span>
                        </div>
                        <div class="text-savino-fucsia-chiaro text-xs font-bold uppercase tracking-[0.25em] mt-5">{{ stat.label }}</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- EVENTI (compare solo con almeno un evento in arrivo) -->
        <EventiInHome :eventi="eventi" />

        <!-- NEWS IN EVIDENZA -->
        <section ref="newsSection" class="relative py-28 overflow-hidden" style="background: #e8eaef;">
            <!-- Subtle diagonal lines pattern -->
            <div class="absolute inset-0 opacity-[0.03]" style="background-image: repeating-linear-gradient(135deg, #003063 0px, #003063 1px, transparent 1px, transparent 40px);"></div>
            <!-- Warm radial glow from center -->
            <div class="absolute inset-0" style="background: radial-gradient(ellipse at 50% 40%, rgba(0,48,99,0.06) 0%, transparent 50%);"></div>
            <!-- Large decorative watermark text -->
            <div class="absolute inset-0 flex items-start justify-center pt-6 pointer-events-none select-none overflow-hidden">
                <span aria-hidden="true" class="text-[10rem] md:text-[14rem] font-black uppercase tracking-tighter text-white/[0.55] leading-none whitespace-nowrap">LATEST NEWS</span>
            </div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-14" data-reveal>
                    <div>
                        <span class="text-[#B8066A] text-sm font-bold uppercase tracking-[0.3em]">{{ $t('home.latest_news_subtitle') }}</span>
                        <h2 class="text-3xl md:text-5xl font-black text-savino-blue uppercase tracking-tighter mt-3">{{ $t('home.latest_news_title') }}</h2>
                        <div class="w-16 h-1 bg-savino-fucsia mt-4"></div>
                    </div>
                    <Link :href="route('news.index')" class="mt-6 sm:mt-0 inline-flex items-center gap-2 text-savino-blue font-bold text-sm uppercase tracking-wider hover:text-[#B8066A] transition-colors">
                        {{ $t('common.all_news') }}
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                    </Link>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-8">
                    <!-- News reali dal backend -->
                    <template v-if="latestNews.length > 0">
                        <!-- L'inclinazione è solo decorativa (spenta su touch e con
                             movimento ridotto): la scheda si usa dal link qui dentro,
                             raggiungibile da tastiera. Gli eventi stanno sul contenitore,
                             che non si inclina: misurare la scheda inclinata la farebbe
                             tremare. Lasciata col tasto Tab, torna dritta. -->
                        <!-- eslint-disable-next-line vuejs-accessibility/no-static-element-interactions -->
                        <div
                            v-for="(post, index) in latestNews"
                            :key="post.id"
                            class="tilt-card-wrapper"
                            data-reveal
                            @mousemove="getCachedTiltHandlers(index).onMousemove($event)"
                            @mouseleave="getCachedTiltHandlers(index).onMouseleave()"
                            @focusout="getCachedTiltHandlers(index).onMouseleave()"
                        >
                            <Link 
                                :href="route('news.show', post.slug)" 
                                class="tilt-card news-card group bg-white rounded-2xl overflow-hidden block"
                                :style="getTiltStyle(index)"
                            >
                                <div class="aspect-video overflow-hidden relative">
                                    <img v-if="post.image_url" :src="post.image_url" :alt="testoAlternativo(post.image_alt, post.title)" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700" loading="lazy" @error="onImgError" />
                                    <div v-else class="w-full h-full bg-gradient-to-br from-savino-blue/10 to-savino-fucsia/10 flex items-center justify-center">
                                        <span class="text-savino-fucsia text-4xl font-black opacity-30">SDB</span>
                                    </div>
                                    <!-- Tilt glare overlay -->
                                    <div class="absolute inset-0 pointer-events-none tilt-glare" :style="getGlareStyle(index)"></div>
                                </div>
                                <div class="p-6">
                                    <span class="text-savino-fucsia text-xs font-bold uppercase tracking-wider">{{ formatNewsDate(post.published_at) }}</span>
                                    <h3 class="text-lg font-bold text-gray-900 mt-2 group-hover:text-savino-blue transition-colors line-clamp-2">{{ post.title }}</h3>
                                    <p v-if="post.excerpt" class="text-gray-500 text-sm mt-3 leading-relaxed line-clamp-3">{{ post.excerpt }}</p>
                                    <span class="inline-flex items-center gap-1 text-savino-blue text-xs font-bold uppercase tracking-wider mt-4 group-hover:text-savino-fucsia transition-colors">
                                        {{ $t('common.read_more_alt') }}
                                        <svg class="w-3.5 h-3.5 group-hover:translate-x-1 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                                    </span>
                                </div>
                            </Link>
                        </div>
                    </template>
                    <!-- Fallback placeholder -->
                    <template v-else>
                        <div v-for="i in 3" :key="i" class="news-card group bg-white rounded-2xl overflow-hidden" data-reveal>
                            <div class="aspect-video bg-gradient-to-br from-savino-blue/10 to-savino-fucsia/10 flex items-center justify-center">
                                <svg class="w-12 h-12 text-savino-blue/20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" /></svg>
                            </div>
                            <div class="p-6">
                                <span class="text-savino-fucsia text-xs font-bold uppercase tracking-wider">{{ $t('common.coming_soon') }}</span>
                                <h3 class="text-lg font-bold text-gray-900 mt-2 group-hover:text-savino-blue transition-colors">{{ $t('home.news_placeholder_title') }}</h3>
                                <p class="text-gray-500 text-sm mt-3 leading-relaxed">{{ $t('home.news_placeholder_desc') }}</p>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        <!-- GALLERY HIGHLIGHTS STRIP -->
        <section class="py-12 bg-gray-900 overflow-hidden">
            <div class="text-center mb-8">
                <span class="text-savino-fucsia-chiaro text-sm font-bold uppercase tracking-[0.3em]">{{ $t('home.gallery_subtitle') }}</span>
                <h2 class="text-2xl md:text-3xl font-black text-white uppercase tracking-tighter mt-2">{{ $t('home.gallery_title') }}</h2>
            </div>
            <div v-if="slides.length" class="flex justify-center mb-6">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-2 text-xs font-semibold text-white hover:bg-white/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    @click="alternaMovimento"
                >
                    <svg v-if="!movimentoFermo" class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5h4v14H6zM14 5h4v14h-4z" /></svg>
                    <svg v-else class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
                    {{ movimentoFermo ? $t('accessibilita.resume_motion') : $t('accessibilita.pause_motion') }}
                </button>
            </div>
            <div class="marquee-container" role="group" :aria-label="$t('accessibilita.gallery_label')">
                <div class="marquee-track">
                    <!-- Primo set (originale) -->
                    <div v-for="(slide, i) in slides" :key="'marquee-a-' + i" class="marquee-item">
                        <div class="w-72 h-44 md:w-96 md:h-56 rounded-xl overflow-hidden shadow-lg mx-3 relative group">
                            <img :src="slide" :alt="testoDellaSlide(i)" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-700" loading="lazy" @error="onImgError" />
                            <div class="absolute inset-0 bg-gradient-to-t from-gray-900/60 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                        </div>
                    </div>
                    <!-- Secondo set (duplicato per loop continuo) -->
                    <div v-for="(slide, i) in slides" :key="'marquee-b-' + i" class="marquee-item" aria-hidden="true">
                        <div class="w-72 h-44 md:w-96 md:h-56 rounded-xl overflow-hidden shadow-lg mx-3 relative group">
                            <img :src="slide" :alt="testoDellaSlide(i)" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-700" loading="lazy" @error="onImgError" />
                            <div class="absolute inset-0 bg-gradient-to-t from-gray-900/60 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- NEWSLETTER SECTION -->
        <NewsletterForm variant="hero" />

        <!-- CTA SPLIT BANNER -->
        <section ref="ctaSection" class="py-0 overflow-hidden">
            <div class="grid md:grid-cols-2">
                <component :is="isExternalLink(ctaTicketingUrl) ? 'a' : Link" :href="ctaTicketingUrl" v-bind="externalLinkAttrs(ctaTicketingUrl)" class="group relative bg-savino-blue py-16 px-8 text-center hover:bg-savino-blue/90 transition-colors duration-300 overflow-hidden" data-reveal>
                    <div class="absolute inset-0 bg-gradient-to-r from-transparent via-white/5 to-transparent translate-x-[-100%] group-hover:translate-x-[100%] transition-transform duration-700"></div>
                    <div class="relative">
                        <svg class="w-10 h-10 text-savino-fucsia-chiaro mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" /></svg>
                        <h3 class="text-white text-2xl font-black uppercase tracking-tight">{{ ctaTicketingTitle }}</h3>
                        <p class="text-white/60 text-sm mt-2">{{ ctaTicketingText }}</p>
                        <span class="inline-flex items-center gap-1 text-savino-fucsia-chiaro text-sm font-bold uppercase tracking-wider mt-4 group-hover:gap-3 transition-all">
                            {{ $t('common.discover') }}
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </span>
                    </div>
                </component>
                <component :is="isExternalLink(ctaShopUrl) ? 'a' : Link" :href="ctaShopUrl" v-bind="externalLinkAttrs(ctaShopUrl)" class="group relative bg-gray-900 py-16 px-8 text-center hover:bg-gray-800 transition-colors duration-300 overflow-hidden" data-reveal>
                    <div class="absolute inset-0 bg-gradient-to-r from-transparent via-white/5 to-transparent translate-x-[-100%] group-hover:translate-x-[100%] transition-transform duration-700"></div>
                    <div class="relative">
                        <svg class="w-10 h-10 text-savino-fucsia-chiaro mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" /></svg>
                        <h3 class="text-white text-2xl font-black uppercase tracking-tight">{{ ctaShopTitle }}</h3>
                        <p class="text-white/60 text-sm mt-2">{{ ctaShopText }}</p>
                        <span class="inline-flex items-center gap-1 text-savino-fucsia-chiaro text-sm font-bold uppercase tracking-wider mt-4 group-hover:gap-3 transition-all">
                            {{ $t('common.go_to_shop') }}
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </span>
                    </div>
                </component>
            </div>
        </section>


        <LiveStreamModal :stream="activeStream" @close="closeStream" />
        <PopupMatchDay
            v-if="matchDayAttivo && !popupInAttesa && (matchDay.popup || matchDay.popupDiretta)"
            :popup="matchDay.popup"
            :diretta="Boolean(matchDay.popupDiretta)"
            @guarda="openNextGameStream"
        />
    </PublicLayout>
</template>

<style scoped>
/* === HERO WRAPPER: Bleed under sticky header ===
   L'altezza dell'header non e' piu' fissa: la detta il logo volley, e la variabile
   arriva da PublicLayout. Il valore di ripiego e' quello dei telefoni. */
.hero-wrapper {
    margin-top: calc(-1 * var(--header-h, 85px));
    padding-top: var(--header-h, 85px);
}

/* === FLUID CINEMATIC DISSOLVE ===
   3-state crossfade: is-current fades in on top,
   is-previous stays visible underneath, is-hidden is off.
   No z-index swap = no flash/snap between slides. */
.hero-slide {
    opacity: 0;
    z-index: 0;
    will-change: opacity;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

/* Nuova slide entrante: fade-in sopra la precedente */
.hero-slide.is-current {
    opacity: 1;
    z-index: 2;
    transition: opacity 2s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Slide uscente: resta visibile SOTTO la slide entrante.
   Nessuna transizione di opacity — resta a 1 finché il JS
   non la sposta a is-hidden dopo il completamento del crossfade. */
.hero-slide.is-previous {
    opacity: 1;
    z-index: 1;
    transition: none;
}

/* Slide nascoste: invisibili, nessuna transizione */
.hero-slide.is-hidden {
    opacity: 0;
    z-index: 0;
    transition: none;
}

/* === KEN BURNS — SLOW CINEMATIC DRIFT ===
   Uses transform only (GPU-accelerated), no filter changes during transition. */
.hero-slide-inner {
    transform: scale(1.05) translateZ(0);
    will-change: transform;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

.hero-slide:nth-child(odd) .hero-slide-inner.ken-burns-active {
    animation: kenBurnsDriftRight 12s cubic-bezier(0.25, 0.46, 0.45, 0.94) forwards;
}

@keyframes kenBurnsDriftRight {
    0% { transform: scale(1.05) translate3d(0, 0, 0); }
    100% { transform: scale(1.12) translate3d(-1%, -0.5%, 0); }
}

.hero-slide:nth-child(even) .hero-slide-inner.ken-burns-active {
    animation: kenBurnsDriftLeft 12s cubic-bezier(0.25, 0.46, 0.45, 0.94) forwards;
}

@keyframes kenBurnsDriftLeft {
    0% { transform: scale(1.08) translate3d(-0.5%, 0.3%, 0); }
    100% { transform: scale(1.04) translate3d(0.3%, -0.3%, 0); }
}

/* === SLIDE PROGRESS INDICATOR === */
.slide-progress {
    animation: progressFill 6s linear forwards;
}

@keyframes progressFill {
    0% { transform: scaleX(0); }
    100% { transform: scaleX(1); }
}

/* === HERO TEXT REVEAL (Clip-path Wipe) === */
.hero-text-reveal {
    clip-path: inset(0 100% 0 0);
    opacity: 0;
    transform: translateX(30px);
    transition: clip-path 1s cubic-bezier(0.77, 0, 0.175, 1),
                opacity 0.8s ease,
                transform 0.8s cubic-bezier(0.25, 0.46, 0.45, 0.94);
}

.hero-text-reveal.revealed {
    clip-path: inset(0 0 0 0);
    opacity: 1;
    transform: translateX(0);
}

.hero-text-delay {
    transition-delay: 0.25s;
}

.hero-text-delay-2 {
    transition-delay: 0.5s;
}

.hero-text-delay-3 {
    transition-delay: 0.75s;
}

/* === BADGE CAMPIONI DEL MONDO === */
.badge-campioni {
    opacity: 0;
    transform: translateY(-15px) scale(0.9);
    transition: opacity 0.7s ease 1.2s, transform 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 1.2s;
    position: relative;
    overflow: hidden;
}

.badge-campioni.badge-revealed {
    opacity: 1;
    transform: translateY(0) scale(1);
}

.badge-glow {
    position: absolute;
    inset: -2px;
    border-radius: inherit;
    background: linear-gradient(90deg, transparent, rgba(201, 168, 76, 0.4), transparent);
    animation: badgeGlowSweep 3s ease-in-out infinite;
    z-index: -1;
}

@keyframes badgeGlowSweep {
    0%, 100% { transform: translateX(-100%); opacity: 0; }
    50% { transform: translateX(100%); opacity: 1; }
}

.badge-icon {
    animation: badgePulse 2s ease-in-out infinite;
}

@keyframes badgePulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.15); }
}

/* === CTA GLOW EFFECT === */
/* Il bagliore e' un'ombra ferma su un livello a parte, che pulsa solo di
   opacita': animare `box-shadow` ridisegnava il pulsante a ogni fotogramma
   (Lighthouse, «animazioni non composite», audit del 20/10/2026). */
.cta-glow-gold,
.cta-glow-red {
    position: relative;
}

.cta-glow-gold::after,
.cta-glow-red::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    pointer-events: none;
    opacity: 0.5;
    animation: ctaGlow 2.5s ease-in-out infinite;
}

.cta-glow-gold::after {
    box-shadow: 0 0 25px rgba(201, 168, 76, 0.4), 0 0 50px rgba(201, 168, 76, 0.2);
}

.cta-glow-red::after {
    box-shadow: 0 0 25px rgba(223, 51, 143, 0.4), 0 0 50px rgba(223, 51, 143, 0.2);
}

@keyframes ctaGlow {
    0%, 100% { opacity: 0.5; }
    50% { opacity: 1; }
}

/* === MATCH CARD GRADIENT SHIFT === */
/* Il gradiente scorre con `transform` su un livello largo tre volte la card,
   non con `background-position`, che non si compone. */
.match-card-gradient {
    position: relative;
    isolation: isolate;
    background: #003063;
}

.match-card-gradient::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 300%;
    height: 100%;
    z-index: -1;
    background: linear-gradient(90deg, #003063, #0B1521, #003063, #0B1521, #003063);
    animation: gradientShift 8s ease infinite;
    pointer-events: none;
}

@keyframes gradientShift {
    0%, 100% { transform: translateX(0); }
    50% { transform: translateX(-66.666%); }
}

/* === NEWS CARD ELEVATION === */
.news-card {
    box-shadow:
        0 1px 3px rgba(0, 0, 0, 0.06),
        0 8px 24px -4px rgba(0, 0, 0, 0.1);
    transition: box-shadow 0.4s ease, transform 0.4s ease, border-color 0.4s ease;
    border-left: 3px solid transparent;
}

.news-card:hover {
    box-shadow:
        0 1px 3px rgba(0, 0, 0, 0.06),
        0 20px 48px -8px rgba(0, 0, 0, 0.18);
    transform: translateY(-4px);
    border-left-color: #F8269C;
}

/* === STATS GRID SEPARATORS === */
@media (min-width: 768px) {
    .stats-grid .stat-column {
        position: relative;
    }
    .stats-grid .stat-column:not(:last-child)::after {
        content: '';
        position: absolute;
        right: 0;
        top: 15%;
        height: 70%;
        width: 1px;
        background: linear-gradient(180deg, transparent, rgba(255,255,255,0.18) 30%, rgba(255,255,255,0.18) 70%, transparent);
    }
}

/* === NEWS CARD 3D TILT === */
.tilt-card-wrapper {
    perspective: 1200px;
}

.tilt-card {
    transform-style: preserve-3d;
    will-change: transform;
}

.tilt-glare {
    opacity: 0;
    transition: opacity 0.4s ease;
    border-radius: inherit;
}

/* === MATCH DAY: la sezione della partita passa al tema scuro === */
.match-day-scuro {
    background: radial-gradient(ellipse at 50% 0%, rgba(208, 7, 120, 0.25) 0%, transparent 55%),
        linear-gradient(160deg, #000d1f 0%, #001d3d 45%, #0b1521 100%);
}

/* === GALLERY MARQUEE STRIP === */
.marquee-container {
    width: 100%;
    overflow: hidden;
    mask-image: linear-gradient(to right, transparent, black 5%, black 95%, transparent);
    -webkit-mask-image: linear-gradient(to right, transparent, black 5%, black 95%, transparent);
}

.marquee-track {
    display: flex;
    animation: marqueeScroll 30s linear infinite;
    width: fit-content;
}

.marquee-track:hover {
    animation-play-state: paused;
}

.marquee-item {
    flex-shrink: 0;
}

@keyframes marqueeScroll {
    0% { transform: translateX(0); }
    100% { transform: translateX(-50%); }
}

/* === COUNT UP VALUE — subtle spring bounce === */
.countup-value {
    transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}

/* === PAUSA DEL MOVIMENTO (pulsante) === */
.movimento-fermo .badge-glow,
.movimento-fermo .badge-icon,
.movimento-fermo .cta-glow-gold::after,
.movimento-fermo .cta-glow-red::after,
.movimento-fermo .match-card-gradient::before,
.movimento-fermo .marquee-track,
.movimento-fermo .hero-slide-inner,
.movimento-fermo .slide-progress {
    animation-play-state: paused !important;
}

/* === REDUCED MOTION === */
@media (prefers-reduced-motion: reduce) {
    .hero-slide,
    .hero-slide.is-current {
        transition: none;
    }
    .hero-slide-inner {
        animation: none !important;
        transform: scale(1) !important;
    }
    .hero-text-reveal {
        clip-path: none !important;
        opacity: 1 !important;
        transform: none !important;
        transition: none !important;
    }
    .badge-campioni {
        opacity: 1 !important;
        transform: none !important;
        transition: none !important;
    }
    .badge-glow,
    .badge-icon {
        animation: none !important;
    }
    .cta-glow-gold::after,
    .cta-glow-red::after,
    .match-card-gradient::before {
        animation: none !important;
    }
    .marquee-track {
        animation: none !important;
    }
    [data-reveal] {
        opacity: 1 !important;
        transform: none !important;
    }
}
</style>

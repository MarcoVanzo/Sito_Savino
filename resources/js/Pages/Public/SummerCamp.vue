<script setup>
import { useTranslations } from '@/Composables/useTranslations.js';
import PublicLayout from '@/Layouts/PublicLayout.vue'
import { Head, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useSanitize } from '@/Composables/useSanitize'
import { useOgMeta } from '@/Composables/useOgMeta'
import { useSafeUrl } from '@/Composables/useSafeUrl'
import GalleriaAScorrimento from '@/Components/GalleriaAScorrimento.vue'
import PulsanteContattaci from '@/Components/PulsanteContattaci.vue'
import { indirizzoDiPosta, numeroDiTelefono } from '@/Support/recapiti.js'

const $t = useTranslations();
const { safeUrl } = useSafeUrl();

defineOptions({ layout: PublicLayout })

const props = defineProps({
    page: {
        type: Object,
        default: () => ({})
    }
})

const { sanitize } = useSanitize()
const safeContent = computed(() => sanitize(props.page?.content))

const inertiaPage = usePage()
const settings = computed(() => inertiaPage.props.siteSettings ?? {})
const contact = computed(() => settings.value.contact ?? {})
const cd = computed(() => props.page?.content_data ?? {})

// Attività, turni ed elenco dei servizi arrivano dal CMS: gli elenchi di
// esempio che stavano qui comparivano online senza essere modificabili.
const activities = computed(() => Array.isArray(cd.value.activities) ? cd.value.activities : [])
const dates = computed(() => Array.isArray(cd.value.dates) ? cd.value.dates : [])
const highlights = computed(() => Array.isArray(cd.value.highlights) ? cd.value.highlights : [])
// Le location (foto e turni) prendono il posto del vecchio elenco dei turni.
const locations = computed(() => Array.isArray(cd.value.locations) ? cd.value.locations : [])

const iscrivitiUrl = computed(() => safeUrl(cd.value.cta_url) || (contact.value.email ? 'mailto:' + contact.value.email : '#'))
// "Contattaci": con email o telefono apre il riquadro dei recapiti (un mailto
// nudo, senza programma di posta, al clic non faceva niente); con un
// indirizzo web resta un link.
const contattaciEmail = computed(() => indirizzoDiPosta(cd.value.contact_cta_url))
const contattaciTelefono = computed(() => numeroDiTelefono(cd.value.contact_cta_phone)?.testo ?? null)
const contattaciLink = computed(() => contattaciEmail.value === null ? (safeUrl(cd.value.contact_cta_url) || null) : null)
const mostraContattaci = computed(() => !!cd.value.contact_cta_text
    && (contattaciEmail.value !== null || contattaciTelefono.value !== null || contattaciLink.value !== null))

// Prezzi delle formule: Day Camp e Full Camp, testo libero dal pannello.
function prezziDellaFormula(formula) {
    return [
        { etichetta: $t('summer_camp.price_day_camp'), prezzo: formula?.day_camp_price },
        { etichetta: $t('summer_camp.price_full_camp'), prezzo: formula?.full_camp_price },
    ].filter(voce => typeof voce.prezzo === 'string' && voce.prezzo.trim() !== '')
}

const classePulsante = 'inline-flex items-center justify-center gap-3 font-bold uppercase tracking-wider text-base px-10 py-5 rounded-lg border-2 transition-colors'

// Il valore salvato è il testo scelto nel pannello (italiano o inglese).
function classeDelloStato(status) {
    if (['Ultimi Posti', 'Sold Out', $t('summer_camp.status_limited')].includes(status)) {
        return 'bg-savino-red/10 text-[#B8066A]'
    }
    if (['In Arrivo', $t('summer_camp.status_coming_soon')].includes(status)) {
        return 'bg-gray-200 text-gray-700'
    }
    return 'bg-savino-fucsia/10 text-[#B8066A]'
}

const ogMeta = useOgMeta({
    title: props.page?.title ?? $t('summer_camp.og_title'),
    description: props.page?.meta_description || $t('summer_camp.og_description'),
})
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

    <!-- Hero -->
    <section class="relative min-h-[40vh] flex items-center justify-center overflow-hidden">
        <div class="absolute inset-0 bg-gradient-to-br from-gray-900 via-savino-blue to-gray-900"></div>
        <div class="relative z-10 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 text-center py-20">
            <span v-if="cd.hero_label" class="text-savino-fucsia-chiaro text-sm font-bold uppercase tracking-[0.3em]">{{ cd.hero_label }}</span>
            <h1 class="text-4xl md:text-5xl lg:text-6xl font-black text-white uppercase tracking-tighter mt-4">
                {{ page?.title ?? $t('summer_camp.og_title') }}
            </h1>
            <div class="w-16 h-1 bg-savino-fucsia mx-auto mt-4 mb-6"></div>
            <p v-if="cd.hero_subtitle" class="text-white/70 text-lg max-w-2xl mx-auto">
                {{ cd.hero_subtitle }}
            </p>
        </div>
    </section>

    <!-- Camp Description -->
    <section class="py-20 bg-white">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-2 gap-12 items-center">
                <div>
                    <span v-if="cd.camp_section_label" class="text-savino-fucsia text-sm font-bold uppercase tracking-[0.2em]">{{ cd.camp_section_label }}</span>
                    <h2 v-if="cd.camp_title" class="text-3xl md:text-4xl font-black text-gray-900 uppercase tracking-tight mt-2">
                        {{ cd.camp_title }}
                    </h2>
                    <div class="w-12 h-1 bg-savino-fucsia mt-4 mb-6"></div>
                    <p v-if="cd.camp_description_1" class="text-gray-600 leading-relaxed mb-4">
                        {{ cd.camp_description_1 }}
                    </p>
                    <p v-if="cd.camp_description_2" class="text-gray-600 leading-relaxed mb-6">
                        {{ cd.camp_description_2 }}
                    </p>
                    <ul class="space-y-3">
                        <li v-for="item in highlights" :key="item" class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full bg-savino-fucsia/20 flex items-center justify-center flex-shrink-0">
                                <svg class="w-3.5 h-3.5 text-savino-fucsia" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            </span>
                            <span class="text-gray-700 text-sm">{{ item }}</span>
                        </li>
                    </ul>
                </div>
                <!-- La copertina caricata dal pannello prende il posto del riquadro col
                     pallone. Intera, mai ritagliata: di solito è una grafica con scritte. -->
                <img
                    v-if="page?.cover_url"
                    :src="page.cover_url"
                    :alt="cd.camp_badge_title || page?.title || ''"
                    class="w-full h-auto rounded-2xl"
                />
                <div v-else class="bg-gradient-to-br from-savino-blue/10 to-savino-fucsia/10 rounded-2xl p-8 flex items-center justify-center min-h-[300px]">
                    <div class="text-center">
                        <span class="text-6xl">🏐</span>
                        <p class="text-savino-blue font-bold mt-4 text-lg">{{ cd.camp_badge_title }}</p>
                        <p v-if="cd.camp_badge_subtitle" class="text-gray-500 text-sm mt-1">{{ cd.camp_badge_subtitle }}</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Activities Grid -->
    <section v-if="activities.length" class="py-20 bg-gray-50">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <span v-if="cd.activities_section_label" class="text-savino-fucsia text-sm font-bold uppercase tracking-[0.2em]">{{ cd.activities_section_label }}</span>
                <h2 v-if="cd.activities_title" class="text-3xl md:text-4xl font-black text-gray-900 uppercase tracking-tight mt-2">
                    {{ cd.activities_title }}
                </h2>
                <div class="w-12 h-1 bg-savino-fucsia mx-auto mt-4"></div>
            </div>
            <div class="flex flex-wrap justify-center gap-8">
                <div
                    v-for="(activity, index) in activities"
                    :key="index"
                    class="w-full sm:w-[calc(50%-1rem)] lg:w-[calc(33.333%-1.334rem)] flex flex-col text-center bg-white rounded-xl p-6 shadow-sm hover:shadow-lg transition-all duration-300 hover:-translate-y-1 border border-gray-100"
                >
                    <span class="text-4xl block mb-4">{{ activity.icon }}</span>
                    <h3 class="text-lg font-bold text-gray-900 mb-2">
                        {{ activity.title }}
                    </h3>
                    <p class="text-gray-600 text-sm leading-relaxed">
                        {{ activity.description }}
                    </p>
                    <dl
                        v-if="prezziDellaFormula(activity).length"
                        class="mt-auto pt-6 grid gap-3"
                        :class="prezziDellaFormula(activity).length > 1 ? 'grid-cols-2' : 'grid-cols-1'"
                    >
                        <div
                            v-for="voce in prezziDellaFormula(activity)"
                            :key="voce.etichetta"
                            class="rounded-lg bg-savino-blue/5 border border-savino-blue/10 px-3 py-3"
                        >
                            <dt class="text-xs font-bold uppercase tracking-wider text-savino-blue">{{ voce.etichetta }}</dt>
                            <dd class="mt-1 text-2xl font-black text-gray-900">{{ voce.prezzo }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </section>

    <!-- Date e Locations -->
    <section v-if="locations.length || dates.length" class="py-20 bg-white">
        <div class="mx-auto px-4 sm:px-6 lg:px-8" :class="locations.length ? 'max-w-6xl' : 'max-w-4xl'">
            <div class="text-center mb-16">
                <span v-if="cd.dates_section_label" class="text-savino-fucsia text-sm font-bold uppercase tracking-[0.2em]">{{ cd.dates_section_label }}</span>
                <h2 v-if="cd.dates_title" class="text-3xl md:text-4xl font-black text-gray-900 uppercase tracking-tight mt-2">
                    {{ cd.dates_title }}
                </h2>
                <div class="w-12 h-1 bg-savino-fucsia mx-auto mt-4"></div>
            </div>

            <!-- Tre per riga, l'ultima riga centrata (5 location = 3 + 2). -->
            <div v-if="locations.length" class="flex flex-wrap justify-center gap-8">
                <article
                    v-for="(location, index) in locations"
                    :key="index"
                    class="w-full sm:w-[calc(50%-1rem)] lg:w-[calc(33.333%-1.334rem)] bg-gray-50 rounded-xl overflow-hidden border border-gray-100"
                >
                    <div class="aspect-[4/3] bg-gradient-to-br from-savino-blue/10 to-savino-fucsia/10">
                        <img
                            v-if="location.image"
                            :src="location.image"
                            :alt="location.name || ''"
                            loading="lazy"
                            class="w-full h-full object-cover"
                        />
                    </div>
                    <div class="p-6">
                        <h3 class="text-lg font-bold text-gray-900">{{ location.name }}</h3>
                        <ul v-if="Array.isArray(location.turni) && location.turni.length" class="mt-4 space-y-2" :aria-label="$t('summer_camp.location_dates')">
                            <li
                                v-for="(turno, i) in location.turni"
                                :key="i"
                                class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 pt-2 first:border-t-0 first:pt-0"
                            >
                                <span class="text-gray-700 text-sm font-semibold">{{ turno.dates }}</span>
                                <span
                                    v-if="turno.status"
                                    class="text-[11px] font-bold uppercase tracking-wider px-3 py-1 rounded-full"
                                    :class="classeDelloStato(turno.status)"
                                >
                                    {{ turno.status }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </article>
            </div>

            <div v-else class="space-y-4">
                <div
                    v-for="(dateInfo, index) in dates"
                    :key="index"
                    class="flex flex-col sm:flex-row items-start sm:items-center justify-between bg-gray-50 rounded-xl p-6 border border-gray-100 hover:border-savino-blue/30 transition-colors"
                >
                    <div class="flex items-center gap-4 mb-3 sm:mb-0">
                        <span class="w-10 h-10 rounded-full bg-savino-blue/10 flex items-center justify-center text-savino-blue font-bold text-sm">
                            {{ index + 1 }}
                        </span>
                        <div>
                            <h4 class="font-bold text-gray-900">{{ dateInfo.period }}</h4>
                            <p class="text-gray-500 text-sm">{{ dateInfo.dates }}</p>
                        </div>
                    </div>
                    <span
                        class="text-xs font-bold uppercase tracking-wider px-4 py-1.5 rounded-full"
                        :class="classeDelloStato(dateInfo.status)"
                    >
                        {{ dateInfo.status }}
                    </span>
                </div>
            </div>
        </div>
    </section>

    <!-- Iscriviti / Contattaci -->
    <section v-if="cd.cta_text || mostraContattaci" class="pb-16 bg-white">
        <div class="flex flex-wrap items-start justify-center gap-4 px-4">
            <a
                v-if="cd.cta_text"
                :href="iscrivitiUrl"
                :class="[classePulsante, 'bg-savino-fucsia border-savino-fucsia text-white hover:bg-savino-fucsia/90']"
            >
                {{ cd.cta_text }}
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                </svg>
            </a>
            <a
                v-if="mostraContattaci && contattaciLink"
                :href="contattaciLink"
                :class="[classePulsante, 'border-savino-blue text-savino-blue hover:bg-savino-blue hover:text-white']"
            >
                {{ cd.contact_cta_text }}
            </a>
            <PulsanteContattaci
                v-else-if="mostraContattaci"
                :etichetta="cd.contact_cta_text"
                :email="contattaciEmail"
                :telefono="contattaciTelefono"
                :classe-pulsante="classePulsante + ' border-savino-blue text-savino-blue hover:bg-savino-blue hover:text-white'"
            />
        </div>
    </section>

    <GalleriaAScorrimento :images="page?.gallery_images ?? []" />

    <!-- Dynamic Content -->
    <section v-if="page?.content" class="py-20 bg-gray-50">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="prose prose-lg max-w-none" v-html="safeContent"></div>
        </div>
    </section>
</template>

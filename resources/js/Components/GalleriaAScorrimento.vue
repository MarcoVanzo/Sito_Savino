<script setup>
/**
 * Striscia di foto che scorre in orizzontale (Summer Camp).
 *
 * Non scorre da sola (WCAG 2.2.2): si sposta col dito, con la rotella, con le
 * frecce della tastiera quando ha il fuoco o con i due pulsanti ai lati. Lo
 * scatto alla foto successiva lo fa il CSS (scroll-snap).
 */
import { useTranslations } from '@/Composables/useTranslations.js';
import { ref } from 'vue';

const $t = useTranslations();

defineProps({
    images: {
        type: Array,
        default: () => [],
    },
    titolo: {
        type: String,
        default: '',
    },
});

const striscia = ref(null);

function scorri(verso) {
    const el = striscia.value;
    if (!el) {
        return;
    }
    el.scrollBy({ left: verso * el.clientWidth * 0.8, behavior: 'smooth' });
}
</script>

<template>
    <section v-if="images.length" class="pb-16 bg-white" :aria-label="titolo || $t('content_page.gallery_title')">
        <div class="relative">
            <div
                ref="striscia"
                class="flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-smooth px-4 sm:px-6 lg:px-8 pb-2 galleria-senza-barra"
                tabindex="0"
                role="region"
                :aria-label="$t('summer_camp.gallery_scroll')"
            >
                <figure
                    v-for="(image, idx) in images"
                    :key="idx"
                    class="snap-center shrink-0 h-56 sm:h-72 lg:h-80 aspect-[3/2] overflow-hidden rounded-2xl bg-gray-100"
                >
                    <img
                        :src="image.url"
                        :alt="image.name || ''"
                        loading="lazy"
                        class="w-full h-full object-cover"
                    />
                </figure>
            </div>

            <button
                type="button"
                class="hidden sm:flex absolute left-3 top-1/2 -translate-y-1/2 w-11 h-11 items-center justify-center rounded-full bg-white/90 text-savino-blue shadow-lg hover:bg-white transition-colors"
                :aria-label="$t('summer_camp.gallery_prev')"
                @click="scorri(-1)"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </button>
            <button
                type="button"
                class="hidden sm:flex absolute right-3 top-1/2 -translate-y-1/2 w-11 h-11 items-center justify-center rounded-full bg-white/90 text-savino-blue shadow-lg hover:bg-white transition-colors"
                :aria-label="$t('summer_camp.gallery_next')"
                @click="scorri(1)"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </button>
        </div>
    </section>
</template>

<style scoped>
.galleria-senza-barra {
    scrollbar-width: none;
}
.galleria-senza-barra::-webkit-scrollbar {
    display: none;
}
</style>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useTranslations } from '@/Composables/useTranslations.js';
import { safeUrl } from '@/Composables/useSafeUrl.js';
import { isExternalLink, externalLinkAttrs } from '@/Support/menuLinks.js';

const $t = useTranslations();

const props = defineProps({
    // PublicController::bannerPromozionale(): { immagine, url, alt } o null.
    banner: {
        type: Object,
        default: null,
    },
});

const href = computed(() => (props.banner?.url ? safeUrl(props.banner.url) : null));
const esterno = computed(() => Boolean(href.value) && isExternalLink(href.value));
// È pubblicità di terzi: per i motori di ricerca è un link «sponsored».
const attributiDelLink = computed(() => {
    const attributi = externalLinkAttrs(href.value);

    return attributi.rel ? { ...attributi, rel: `sponsored ${attributi.rel}` } : attributi;
});
</script>

<template>
    <section v-if="banner?.immagine" class="bg-white py-12 md:py-16">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <component
                :is="esterno ? 'a' : Link"
                v-if="href"
                :href="href"
                v-bind="attributiDelLink"
                class="block rounded-xl overflow-hidden shadow-lg ring-1 ring-gray-200 transition-shadow hover:shadow-xl focus-visible:outline focus-visible:outline-4 focus-visible:outline-offset-4 focus-visible:outline-savino-blue"
            >
                <img :src="banner.immagine" :alt="banner.alt || ''" loading="lazy" class="block w-full h-auto" />
                <span v-if="esterno" class="sr-only">{{ $t('home.banner_nuova_scheda') }}</span>
            </component>
            <img v-else :src="banner.immagine" :alt="banner.alt || ''" loading="lazy" class="block w-full h-auto rounded-xl shadow-lg ring-1 ring-gray-200" />
        </div>
    </section>
</template>

<script setup>
/**
 * "Contattaci" che apre un riquadro con email e telefono scritti per esteso.
 *
 * Un `mailto:` diretto, senza programma di posta, non fa niente al clic: qui
 * i recapiti si vedono sempre, si possono copiare, e da telefono si toccano
 * per scrivere o chiamare. Il riquadro sta sotto il pulsante, nel flusso
 * della pagina (niente Teleport: la pagina passa dall'SSR).
 */
import { computed, ref, useId } from 'vue'
import { useTranslations } from '@/Composables/useTranslations.js'
import { indirizzoDiPosta, numeroDiTelefono } from '@/Support/recapiti.js'

const props = defineProps({
    etichetta: { type: String, required: true },
    email: { type: [String, null], default: null },
    telefono: { type: [String, null], default: null },
    // Classi del pulsante: ogni pagina ha il suo stile.
    classePulsante: { type: String, default: '' },
    // Dove si apre il riquadro rispetto al pulsante.
    allineamento: { type: String, default: 'centro' },
})

const $t = useTranslations()
const aperto = ref(false)
const idRiquadro = `contattaci-${useId()}`

const posta = computed(() => indirizzoDiPosta(props.email))
const numero = computed(() => numeroDiTelefono(props.telefono))
const haRecapiti = computed(() => posta.value !== null || numero.value !== null)

function chiudiConEsc(evento) {
    if (evento.key === 'Escape') {
        aperto.value = false
    }
}
</script>

<template>
    <div v-if="haRecapiti" class="flex flex-col" :class="allineamento === 'sinistra' ? 'items-start' : 'items-center'">
        <button
            type="button"
            :class="classePulsante"
            :aria-expanded="aperto ? 'true' : 'false'"
            :aria-controls="idRiquadro"
            @click="aperto = !aperto"
            @keydown="chiudiConEsc"
        >
            {{ etichetta }}
            <svg class="w-5 h-5 transition-transform" :class="{ 'rotate-180': aperto }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
        </button>
        <div
            v-show="aperto"
            :id="idRiquadro"
            class="mt-3 w-full max-w-sm rounded-xl border border-gray-200 bg-white p-4 text-left shadow-lg"
        >
            <ul class="space-y-3">
                <li v-if="posta">
                    <span class="block text-xs font-bold uppercase tracking-wider text-gray-600">{{ $t('common.email') }}</span>
                    <a :href="'mailto:' + posta" class="break-all font-semibold text-savino-blue underline hover:text-[#B8066A]" @keydown="chiudiConEsc">{{ posta }}</a>
                </li>
                <li v-if="numero">
                    <span class="block text-xs font-bold uppercase tracking-wider text-gray-600">{{ $t('common.phone') }}</span>
                    <a :href="numero.href" class="font-semibold text-savino-blue underline hover:text-[#B8066A]" @keydown="chiudiConEsc">{{ numero.testo }}</a>
                </li>
            </ul>
        </div>
    </div>
</template>

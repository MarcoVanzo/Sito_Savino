import { indirizzoDiPosta, numeroDiTelefono } from './recapiti.js'

/**
 * I progetti sociali come li mostra la pagina: la scheda chiude con un solo
 * pulsante, che e' "Contattaci" quando il progetto ha un referente a cui
 * scrivere e "Scopri" quando invece si racconta in una pagina.
 *
 * Un recapito (email o telefono) vince sul link: per Volley4Kids e Volley4All la
 * redazione non ha una pagina da aprire, ha una persona da far contattare.
 *
 * @param {unknown} raw content_data.projects
 * @param {{safeUrl: (url: unknown) => string|null|undefined}} deps
 */
export function progettiSociali(raw, { safeUrl }) {
    if (!Array.isArray(raw)) {
        return []
    }

    return raw
        .filter(progetto => progetto && typeof progetto === 'object')
        .map(progetto => ({ ...progetto, cta: azioneDelProgetto(progetto, safeUrl) }))
}

/**
 * @param {Record<string, unknown>} progetto
 * @param {(url: unknown) => string|null|undefined} safeUrl
 */
function azioneDelProgetto(progetto, safeUrl) {
    const email = indirizzoDiPosta(progetto.contact_email)
    const telefono = numeroDiTelefono(progetto.contact_phone)

    // Con un recapito il pulsante apre il riquadro con email e telefono
    // scritti per esteso (PulsanteContattaci): un mailto nudo, senza
    // programma di posta, al clic non faceva niente.
    if (email !== null || telefono !== null) {
        return { tipo: 'contatti', email, telefono: telefono?.testo ?? null }
    }

    const link = safeUrl(progetto.link) || null

    return link !== null ? { tipo: 'link', href: link } : null
}

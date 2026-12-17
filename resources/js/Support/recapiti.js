/**
 * Email e telefono scritti in redazione, resi utilizzabili in pagina.
 *
 * I pulsanti "Contattaci" erano un `mailto:` nudo: su un computer senza
 * programma di posta il clic non faceva niente e chi visitava non vedeva
 * nemmeno l'indirizzo (segnalato dalla segreteria il 17/12/2026). Ora il
 * pulsante mostra i recapiti scritti per esteso, e questi sono i controlli
 * che decidono se un valore è davvero un recapito.
 */

/**
 * L'indirizzo, se è davvero un indirizzo: nel campo era finita una frase
 * intera ("Per maggiori informazioni: ...") e un mailto costruito su quella
 * non apre niente.
 *
 * @param {unknown} valore
 * @returns {string|null}
 */
export function indirizzoDiPosta(valore) {
    if (typeof valore !== 'string') {
        return null
    }

    const pulito = valore.trim().replace(/^mailto:/i, '')

    // Ogni pezzo esclude il punto: così non c'è modo di spezzare lo stesso
    // indirizzo in due maniere diverse, che è quello che fa impazzire il
    // motore delle espressioni regolari su un testo lungo senza chiocciola.
    return /^[^\s@,;:<>]+@[^\s@,;:<>.]+(?:\.[^\s@,;:<>.]+)+$/.test(pulito) ? pulito : null
}

/**
 * Il numero com'è scritto (per leggerlo) e la sua forma per `tel:` (per
 * chiamarlo dal telefono). Accetta spazi, punti, trattini, barre e parentesi;
 * il `+` solo in testa.
 *
 * @param {unknown} valore
 * @returns {{testo: string, href: string}|null}
 */
export function numeroDiTelefono(valore) {
    if (typeof valore !== 'string') {
        return null
    }

    const testo = valore.trim()

    if (!/^\+?[\d\s.\-/()]+$/.test(testo)) {
        return null
    }

    const cifre = testo.replace(/\D/g, '')

    if (cifre.length < 6 || cifre.length > 15) {
        return null
    }

    return { testo, href: `tel:${testo.startsWith('+') ? '+' : ''}${cifre}` }
}

/**
 * Indirizzi del sito che fanno da chiave.
 *
 * Il token del reset della password, quello dell'ordine (apre nome,
 * indirizzi, telefono e codice fiscale senza accesso), quello del checkout
 * dell'asta, il link di verifica dell'email, la disiscrizione e la ricevuta
 * del recesso firmate. La query porta email, firme e il token di PayPal.
 *
 * Chi riceve l'indirizzo di una pagina (Sentry, GA4, il pixel di Meta) non
 * deve ricevere la chiave: un report di GA4 aperto da un collaboratore
 * basterebbe a leggere gli ordini.
 */

const SEGMENTI_SEGRETI =
    /\/(reset-password|asta|conferma|confirmed|annullato|cancelled|ordine|order|retry|verify-email|disiscriviti|unsubscribe|confirm|ricevuta|receipt)\/[^/?#]+(\/[0-9a-f]{20,})?/gi;

/**
 * Parametri che possono restare nell'indirizzo mandato alle statistiche:
 * l'attribuzione delle campagne e i filtri delle pagine pubbliche. Tutto il
 * resto (`token`, `signature`, `email`, `ordine`, `PayerID`…) si toglie.
 */
const PARAMETRI_PUBBLICI = new Set([
    'utm_source',
    'utm_medium',
    'utm_campaign',
    'utm_term',
    'utm_content',
    'utm_id',
    'gclid',
    'gbraid',
    'wbraid',
    'page',
    'categoria',
    'category',
    'squadra',
]);

/**
 * Parametri che sono una chiave o un dato personale. Il pixel deve restare
 * sulle pagine d'arrivo delle inserzioni (`fbclid`, `utm_*`), quindi qui si
 * elencano i parametri da temere, non quelli ammessi.
 */
const PARAMETRI_RISERVATI = new Set(['token', 'signature', 'expires', 'email', 'ordine', 'order', 'hash', 'payerid', 'paymentid', 'session_id']);

const UN_SEGMENTO_SEGRETO = new RegExp(SEGMENTI_SEGRETI.source, 'i');

function nascondiISegmenti(percorso) {
    return percorso.replace(SEGMENTI_SEGRETI, (_, segmento) => `/${segmento}/[nascosto]`);
}

/**
 * L'indirizzo senza query, frammento né segmenti segreti: per la diagnostica,
 * a cui i parametri non servono.
 */
export function ripulisciIndirizzo(indirizzo) {
    if (typeof indirizzo !== 'string' || indirizzo === '') {
        return indirizzo;
    }

    return nascondiISegmenti(indirizzo.replace(/[?#].*$/, ''));
}

/**
 * L'indirizzo assoluto da mandare alle statistiche: segmenti segreti
 * nascosti, solo i parametri di `PARAMETRI_PUBBLICI`, niente frammento.
 */
export function indirizzoPerLeStatistiche(indirizzo, base = undefined) {
    let url;

    try {
        url = new URL(indirizzo, base);
    } catch {
        return '';
    }

    const parametri = new URLSearchParams();

    for (const [nome, valore] of url.searchParams) {
        if (PARAMETRI_PUBBLICI.has(nome)) parametri.append(nome, valore);
    }

    const query = parametri.toString();

    return `${url.origin}${nascondiISegmenti(url.pathname)}${query ? `?${query}` : ''}`;
}

/**
 * Se l'indirizzo porta una chiave. Serve dove non si può riscrivere ciò che
 * parte (il pixel di Meta legge da sé l'indirizzo della pagina): lì, su
 * queste pagine, non si manda niente.
 */
export function eIndirizzoRiservato(indirizzo, base = undefined) {
    let url;

    try {
        url = new URL(indirizzo, base);
    } catch {
        return true;
    }

    if (UN_SEGMENTO_SEGRETO.test(url.pathname)) return true;

    for (const nome of url.searchParams.keys()) {
        if (PARAMETRI_RISERVATI.has(nome.toLowerCase())) return true;
    }

    return false;
}

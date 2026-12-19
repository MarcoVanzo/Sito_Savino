/**
 * Alcuni indirizzi del sito sono credenziali: il token del reset della
 * password, quello dell'ordine (apre indirizzi e articoli), quello del
 * checkout dell'asta, il link di verifica dell'email. La query porta email,
 * firme e il token di PayPal. Nessun servizio esterno deve riceverli: da qui
 * passano sia Sentry (`diagnostica.js`) sia Google (`analytics.js`).
 */
const SEGMENTI_SEGRETI =
    /\/(reset-password|asta|conferma|confirmed|annullato|cancelled|ordine|order|retry|verify-email)\/[^/?#]+(\/[0-9a-f]{20,})?/gi;

const PARAMETRI_SEGRETI = new Set([
    'token',
    'ba_token',
    'payerid',
    'paymentid',
    'session_id',
    'signature',
    'expires',
    'email',
    'ordine',
    'code',
    'state',
]);

function senzaSegmentiSegreti(percorso) {
    return percorso.replace(SEGMENTI_SEGRETI, (_, segmento) => `/${segmento}/[nascosto]`);
}

/** Per Sentry: solo il percorso, la query si toglie tutta. */
export function ripulisciIndirizzo(indirizzo) {
    if (typeof indirizzo !== 'string' || indirizzo === '') {
        return indirizzo;
    }

    return senzaSegmentiSegreti(indirizzo.replace(/[?#].*$/, ''));
}

/**
 * Per le statistiche: la query resta, perche' porta le campagne (`utm_*`,
 * `gclid`) e i filtri, meno i parametri che identificano una persona o un
 * ordine.
 *
 * @param {string} indirizzo assoluto, o relativo alla pagina corrente
 * @returns {URL}
 */
export function indirizzoPerLeStatistiche(indirizzo) {
    const url = new URL(indirizzo, window.location.href);

    for (const nome of [...url.searchParams.keys()]) {
        if (PARAMETRI_SEGRETI.has(nome.toLowerCase())) url.searchParams.delete(nome);
    }

    url.pathname = senzaSegmentiSegreti(url.pathname);

    return url;
}

<?php

namespace App\Support;

/**
 * Indirizzi del sito che fanno da chiave: il token dell'ordine (apre nome,
 * indirizzi, telefono e codice fiscale senza accesso), del checkout
 * dell'asta e del reset della password, i link firmati di disiscrizione,
 * verifica dell'email e ricevuta del recesso.
 *
 * Gemello di `resources/js/Support/indirizziRiservati.js`: stessi segmenti,
 * stessi parametri ammessi. Cambiarli insieme.
 */
final class IndirizziRiservati
{
    private const SEGMENTI_SEGRETI = '#/(reset-password|asta|conferma|confirmed|annullato|cancelled|ordine|order|retry|verify-email|disiscriviti|unsubscribe|confirm|ricevuta|receipt)/[^/?\#]+(/[0-9a-f]{20,})?#i';

    /**
     * Parametri che restano: l'attribuzione delle campagne e i filtri delle
     * pagine pubbliche. Tutto il resto (`token`, `signature`, `email`,
     * `ordine`, `PayerID`…) si toglie.
     */
    private const PARAMETRI_PUBBLICI = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
        'gclid', 'gbraid', 'wbraid', 'page', 'categoria', 'category', 'squadra',
    ];

    /**
     * L'indirizzo con i segmenti segreti nascosti, solo i parametri ammessi e
     * senza frammento. Un valore che non è un indirizzo esce com'è.
     */
    public static function ripulisci(?string $indirizzo): ?string
    {
        if ($indirizzo === null || $indirizzo === '') {
            return $indirizzo;
        }

        $parti = parse_url($indirizzo);

        if ($parti === false) {
            return null;
        }

        $inizio = isset($parti['host'])
            ? ($parti['scheme'] ?? 'https').'://'.$parti['host'].(isset($parti['port']) ? ':'.$parti['port'] : '')
            : '';
        $percorso = preg_replace(self::SEGMENTI_SEGRETI, '/$1/[nascosto]', $parti['path'] ?? '') ?? '';

        parse_str($parti['query'] ?? '', $parametri);
        $ammessi = array_intersect_key($parametri, array_flip(self::PARAMETRI_PUBBLICI));
        $query = http_build_query($ammessi);

        return $inizio.$percorso.($query !== '' ? '?'.$query : '');
    }
}

<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Indirizzo canonico di una pagina: il percorso senza query, tranne la
 * pagina di un elenco (`?page=N` da 2 in su).
 *
 * Con `url()->current()` anche `/news?page=2` dichiarava `/news` come
 * canonico: contenuti diversi, Google ignorava la dichiarazione e in
 * Search Console usciva «Google ha scelto una pagina canonica diversa».
 * Gli altri parametri (filtri, utm, ordinamenti) restano fuori: quelle
 * varianti si riconducono alla pagina base.
 */
class IndirizzoCanonico
{
    public static function perRichiesta(Request $request): string
    {
        return self::conLaPagina(url()->current(), $request);
    }

    /**
     * Aggiunge `?page=N` a un indirizzo senza query, se la richiesta e' oltre
     * la prima pagina di un elenco.
     */
    public static function conLaPagina(string $indirizzo, Request $request): string
    {
        $pagina = $request->query('page');

        if (! is_string($pagina) || ! ctype_digit($pagina) || (int) $pagina < 2) {
            return $indirizzo;
        }

        return $indirizzo.'?page='.(int) $pagina;
    }
}

<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Riconosce le richieste degli scanner automatici (`/.env`, `/secrets.yml`,
 * `/phpinfo.php`…), che sul 404 ricevono una risposta di testo invece della
 * pagina d'errore del sito.
 *
 * La pagina d'errore costa quanto una pagina vera (props condivise, menu,
 * SSR, ~147 KB): il 30/11/2026 uno scanner a ~300 richieste al minuto ha
 * occupato il web e `/` e `/up` hanno risposto 504 per qualche minuto.
 *
 * Restano fuori di proposito immagini e PDF (`/wp-content/uploads/…`): sono
 * vecchi link del sito che una persona può aprire davvero.
 */
class SondaDiUnoScanner
{
    /**
     * Estensioni che nel sito non corrispondono mai a una pagina.
     */
    private const ESTENSIONI = 'env|ya?ml|ini|json|py|rb|sh|csv|sql|bak|old|orig|save|swp|log|conf|cfg|config|js|map|php\d?|phtml|asp|aspx|jsp|cgi|pl|xml|txt|zip|tar|gz|tgz|rar|7z|key|pem|crt';

    public static function riconosce(Request $request): bool
    {
        $percorso = strtolower(rawurldecode($request->getPathInfo()));

        // Un segmento che comincia col punto (`/.env`, `/x/.git/config`),
        // tranne `/.well-known/`, che ha rotte sue.
        if (preg_match('#/\.(?!well-known(/|$))#', $percorso) === 1) {
            return true;
        }

        // Il punto codificato due volte (`/%252eenv`): dopo una
        // decodifica resta `%2e`.
        if (str_contains($percorso, '%2e')) {
            return true;
        }

        return preg_match('#\.('.self::ESTENSIONI.')$#', $percorso) === 1;
    }
}

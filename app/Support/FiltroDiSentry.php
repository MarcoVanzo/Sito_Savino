<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\Tracing\Span;
use Throwable;

/**
 * Ultimo passaggio prima che un evento parta verso Sentry (`before_send` e
 * `before_send_transaction` in config/sentry.php).
 *
 * `send_default_pii = false` toglie cookie, IP e utente, ma non il corpo della
 * richiesta: un errore sul POST di accesso spediva email e password in
 * chiaro. L'informativa dichiara a Sentry solo indirizzo, browser e traccia
 * tecnica, quindi qui si toglie il resto:
 *
 * - il corpo, i cookie e le intestazioni che portano credenziali o l'IP;
 * - token e firme dagli indirizzi (`IndirizziRiservati`): il reset della
 *   password porta token ed email, la conferma d'ordine il token che apre
 *   l'ordine;
 * - i valori dai messaggi degli errori SQL, che Laravel scrive con i dati
 *   veri al posto dei segnaposto;
 * - la query delle chiamate HTTP verso terzi (il token di Meta sta lì).
 */
final class FiltroDiSentry
{
    private const INTESTAZIONI_RISERVATE = ['cookie', 'authorization', 'x-xsrf-token', 'x-csrf-token', 'php-auth-pw', 'proxy-authorization'];

    /**
     * L'IP del visitatore. `send_default_pii` spento copre solo
     * `X-Forwarded-For` e `X-Real-IP`: App Platform lo scrive in
     * `DO-Connecting-IP`, che fino al 20/12/2026 arrivava a Sentry, contro
     * l'informativa («non riceve il tuo indirizzo IP»).
     */
    private const INTESTAZIONI_CON_L_IP = ['do-connecting-ip', 'x-forwarded-for', 'x-real-ip', 'cf-connecting-ip', 'cf-connecting-ipv6', 'cf-pseudo-ipv4', 'true-client-ip', 'x-client-ip', 'client-ip', 'x-cluster-client-ip', 'forwarded'];

    public static function evento(Event $evento, ?EventHint $suggerimento = null): Event
    {
        self::ripulisciLaRichiesta($evento);
        self::ripulisciLeEccezioni($evento, $suggerimento?->exception);
        self::ripulisciIBreadcrumb($evento);

        return $evento;
    }

    public static function transazione(Event $evento, ?EventHint $suggerimento = null): Event
    {
        self::ripulisciLaRichiesta($evento);
        self::ripulisciIBreadcrumb($evento);

        foreach ($evento->getSpans() as $span) {
            self::ripulisciLoSpan($span);
        }

        return $evento;
    }

    /**
     * Un messaggio d'errore SQL senza i valori: i dati di `Duplicate entry`
     * e `Incorrect … value` e la query con i valori sostituiti ai
     * segnaposto. Pubblico perché vale anche per i log e gli avvisi.
     */
    public static function senzaValoriSql(string $messaggio, ?string $sqlConSegnaposto = null): string
    {
        $messaggio = preg_replace("/\\b(entry|value:?) '(?:[^'\\\\]|\\\\.)*'/i", "$1 '[nascosto]'", $messaggio) ?? $messaggio;

        if (! str_contains($messaggio, 'SQL: ')) {
            return $messaggio;
        }

        $sostituto = $sqlConSegnaposto ?? '[nascosto]';

        return preg_replace('/(SQL: ).*\)$/s', '${1}'.addcslashes($sostituto, '\\$').')', $messaggio) ?? $messaggio;
    }

    /**
     * Il messaggio di un'eccezione da scrivere in un log o in un avviso, senza
     * i valori di un errore SQL.
     */
    public static function messaggioSenzaValori(Throwable $eccezione): string
    {
        return self::senzaValoriSql($eccezione->getMessage(), self::sqlConSegnaposto($eccezione));
    }

    private static function sqlConSegnaposto(?Throwable $eccezione): ?string
    {
        for ($corrente = $eccezione; $corrente !== null; $corrente = $corrente->getPrevious()) {
            if ($corrente instanceof QueryException) {
                return $corrente->getSql();
            }
        }

        return null;
    }

    private static function ripulisciLaRichiesta(Event $evento): void
    {
        $richiesta = $evento->getRequest();

        if ($richiesta === []) {
            return;
        }

        unset($richiesta['data'], $richiesta['cookies'], $richiesta['env']);

        if (isset($richiesta['url']) && is_string($richiesta['url'])) {
            $richiesta['url'] = IndirizziRiservati::ripulisci($richiesta['url']);
        }

        if (isset($richiesta['query_string'])) {
            $pulito = IndirizziRiservati::ripulisci('/?'.(is_array($richiesta['query_string']) ? http_build_query($richiesta['query_string']) : (string) $richiesta['query_string']));
            $richiesta['query_string'] = (string) substr((string) $pulito, 2);
        }

        if (isset($richiesta['headers']) && is_array($richiesta['headers'])) {
            foreach ($richiesta['headers'] as $nome => $valore) {
                $minuscolo = strtolower((string) $nome);

                if (in_array($minuscolo, [...self::INTESTAZIONI_RISERVATE, ...self::INTESTAZIONI_CON_L_IP], true)) {
                    unset($richiesta['headers'][$nome]);
                } elseif ($minuscolo === 'referer') {
                    $richiesta['headers'][$nome] = IndirizziRiservati::ripulisci(is_array($valore) ? (string) reset($valore) : (string) $valore);
                }
            }
        }

        $evento->setRequest($richiesta);
    }

    private static function ripulisciLeEccezioni(Event $evento, ?Throwable $eccezione): void
    {
        $sql = self::sqlConSegnaposto($eccezione);

        foreach ($evento->getExceptions() as $dati) {
            $dati->setValue(self::senzaValoriSql($dati->getValue(), $sql));
        }
    }

    private static function ripulisciIBreadcrumb(Event $evento): void
    {
        $breadcrumb = array_map(function (Breadcrumb $voce): Breadcrumb {
            $messaggio = $voce->getMessage();
            if ($messaggio !== null && $messaggio !== '') {
                $voce = $voce->withMessage(self::senzaValoriSql($messaggio));
            }

            if (array_key_exists('http.query', $voce->getMetadata())) {
                $voce = $voce->withoutMetadata('http.query');
            }

            foreach (['url', 'from', 'to'] as $campo) {
                $valore = $voce->getMetadata()[$campo] ?? null;
                if (is_string($valore)) {
                    $voce = $voce->withMetadata($campo, IndirizziRiservati::ripulisci($valore));
                }
            }

            return $voce;
        }, $evento->getBreadcrumbs());

        $evento->setBreadcrumb($breadcrumb);
    }

    private static function ripulisciLoSpan(Span $span): void
    {
        $dati = [];

        if ($span->getData('http.query') !== null) {
            $dati['http.query'] = null;
        }

        foreach (['url', 'http.url'] as $campo) {
            $valore = $span->getData($campo);
            if (is_string($valore)) {
                $dati[$campo] = IndirizziRiservati::ripulisci($valore);
            }
        }

        if ($dati !== []) {
            $span->setData($dati);
        }
    }
}

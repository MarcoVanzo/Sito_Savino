<?php

namespace App\Services\Lvf;

use App\Services\Lvf\Data\LvfMatch;
use Carbon\CarbonImmutable;
use DOMElement;
use DOMNode;

/**
 * Estrae le gare dalle pagine `/calendario/` e `/risultati/` della Lega.
 *
 * Le due pagine usano la stessa tabella `table.risultati` ma con intestazioni in
 * ordine diverso: il calendario espone competizione e giornata, i risultati
 * solo la giornata nel titolo `h3` sopra le tabelle, e solo i risultati portano
 * i set vinti in `th.num`. Per questo i campi vengono
 * riconosciuti dalla loro forma (codice gara, data, ora, giornata) e non dalla
 * posizione nella riga: un cambio d'ordine a monte non rompe il parser.
 */
class LvfMatchParser
{
    private const VOCI_DEL_FILTRO = "//ul[@aria-labelledby='filtroCompetizione']//a";

    /**
     * @return list<LvfMatch>
     */
    public function parse(string $html): array
    {
        $document = LvfDocument::fromHtml($html);

        $matches = [];

        foreach ($document->xpath->query("//table[contains(@class, 'risultati')]") ?: [] as $table) {
            $match = $this->parseTable($document, $table);

            if ($match instanceof LvfMatch) {
                $matches[] = $match;
            }
        }

        return $matches;
    }

    /**
     * Le competizioni della pagina risultati diverse da quella mostrata, dal
     * filtro «Competizione» (Coppa Italia, Supercoppa).
     *
     * @return list<int>
     */
    public function altreCompetizioni(string $html): array
    {
        $document = LvfDocument::fromHtml($html);
        $trovate = [];

        foreach ($document->xpath->query(self::VOCI_DEL_FILTRO."[not(contains(concat(' ', @class, ' '), ' active '))]/@href") ?: [] as $href) {
            if (preg_match('/[?&]campionato=([1-9]\d*)/', $href->nodeValue ?? '', $m) === 1) {
                $trovate[] = (int) $m[1];
            }
        }

        return array_values(array_unique($trovate));
    }

    private function parseTable(LvfDocument $document, DOMNode $table): ?LvfMatch
    {
        $header = $this->parseHeader($document, $table);

        if ($header['matchCenterId'] === null || $header['date'] === null) {
            // Senza identificativo del Match Center non esiste una chiave stabile
            // per l'upsert, e senza data la gara non è collocabile: si scarta.
            return null;
        }

        $teams = $this->parseTeams($document, $table);

        if (count($teams) !== 2) {
            return null;
        }

        [$home, $away] = $teams;

        return new LvfMatch(
            lvfMatchId: $header['matchCenterId'],
            code: $header['code'],
            playedAt: $header['date'],
            homeClubId: $home['clubId'],
            homeName: $home['name'],
            awayClubId: $away['clubId'],
            awayName: $away['name'],
            homeSets: $home['sets'],
            awaySets: $away['sets'],
            location: $header['location'],
            matchday: $header['matchday'],
            phase: $header['phase'],
            competition: $header['competition'],
        );
    }

    /**
     * @return array{matchCenterId: int|null, code: string|null, date: CarbonImmutable|null, location: string|null, matchday: int|null, phase: string|null, competition: string|null}
     */
    private function parseHeader(LvfDocument $document, DOMNode $table): array
    {
        $result = [
            'matchCenterId' => null,
            'code' => null,
            'date' => null,
            'location' => null,
            'matchday' => null,
            'phase' => null,
            'competition' => null,
        ];

        $day = null;
        $time = null;
        $candidates = [];

        foreach ($document->xpath->query('.//thead//th', $table) ?: [] as $cell) {
            $text = LvfDocument::text($cell);

            $matchCenterId = $this->matchCenterId($document, $cell);

            if ($matchCenterId !== null) {
                $result['matchCenterId'] = $matchCenterId;
            }

            if ($text === '') {
                continue;
            }

            if (preg_match('/^#(\S+)$/u', $text, $m) === 1) {
                $result['code'] = $m[1];

                continue;
            }

            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $text, $m) === 1) {
                $day = $m;

                continue;
            }

            if (preg_match('/^(\d{1,2}):(\d{2})$/', $text, $m) === 1) {
                $time = $m;

                continue;
            }

            $giornata = $this->giornataFaseECompetizione($text);

            if ($giornata !== null) {
                $result = [...$result, ...$giornata];

                continue;
            }

            // Quel che resta e non è il link al Match Center è l'impianto.
            if (mb_stripos($text, 'match center') === false) {
                $candidates[] = $text;
            }
        }

        // La pagina risultati non ha la giornata nelle intestazioni: la scrive
        // nel titolo sopra le tabelle di quella giornata. Sul calendario il
        // titolo e' la data e non risponde allo schema. Nemmeno la competizione
        // e' nelle intestazioni: e' la voce attiva del filtro, e senza una gara
        // di Coppa Italia passerebbe per campionato.
        if ($result['matchday'] === null && $result['phase'] === null) {
            $competizione = LvfDocument::text($document->primo(
                self::VOCI_DEL_FILTRO."[contains(concat(' ', @class, ' '), ' active ')]"
            ));
            $giornata = $this->giornataFaseECompetizione(
                trim($competizione.' '.LvfDocument::text($document->primo('preceding::h3[1]', $table)))
            );

            if ($giornata !== null) {
                $result['matchday'] = $giornata['matchday'];
                $result['phase'] = $giornata['phase'];
                $result['competition'] = $giornata['competition'];
            }
        }

        $result['date'] = $this->dataEOra($day, $time);

        $result['location'] = $candidates[0] ?? null;

        return $result;
    }

    /**
     * Identificativo della gara nel Match Center, dal link nella cella.
     */
    private function matchCenterId(LvfDocument $document, DOMNode $cell): ?int
    {
        foreach ($document->xpath->query('.//a/@href', $cell) ?: [] as $href) {
            if (preg_match('#/match-center/(\d+)#', $href->nodeValue ?? '', $m) === 1) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /**
     * "Serie A1 3a Giornata - Andata" da' competizione, giornata e fase.
     *
     * La Lega numera le giornate da 1 sia all'andata sia al ritorno: senza la
     * fase, la prima di ritorno e la prima di andata sono indistinguibili.
     *
     * Le coppe a eliminazione scrivono il turno al posto della fase
     * ("Supercoppa Italiana 1a Giornata - Finale"): la "giornata" li' non
     * significa niente e la fase e' competizione e turno, come per la CEV
     * ("Supercoppa Italiana · Finale"). Prima il titolo finiva nell'impianto.
     *
     * @return array{matchday: int|null, phase: string, competition: string|null}|null
     */
    private function giornataFaseECompetizione(string $text): ?array
    {
        if (preg_match('/(\d+)\s*a?\s*Giornata\s*-\s*(\p{L}.*?)\s*$/ui', $text, $m) !== 1) {
            return null;
        }

        $competition = trim(mb_substr($text, 0, (int) mb_strpos($text, $m[0])));
        $fase = ucfirst(mb_strtolower(trim($m[2])));

        if (in_array($fase, ['Andata', 'Ritorno'], true)) {
            return [
                'matchday' => (int) $m[1],
                'phase' => $fase,
                'competition' => $competition !== '' ? $competition : null,
            ];
        }

        return [
            'matchday' => null,
            'phase' => $competition !== '' ? "{$competition} · {$fase}" : $fase,
            'competition' => $competition !== '' ? $competition : null,
        ];
    }

    /**
     * Data e ora della gara. L'ora puo' mancare, e allora vale mezzanotte.
     *
     * @param  array<int, string>|null  $day
     * @param  array<int, string>|null  $time
     */
    private function dataEOra(?array $day, ?array $time): ?CarbonImmutable
    {
        if ($day === null) {
            return null;
        }

        return CarbonImmutable::create(
            (int) $day[3], (int) $day[2], (int) $day[1],
            $time !== null ? (int) $time[1] : 0,
            $time !== null ? (int) $time[2] : 0,
        );
    }

    /**
     * @return list<array{clubId: int, name: string, sets: int|null}>
     */
    private function parseTeams(LvfDocument $document, DOMNode $table): array
    {
        $teams = [];

        foreach ($document->xpath->query('.//tbody/tr', $table) ?: [] as $row) {
            $link = $document->primo(".//a[contains(@href, '/club/')]", $row);

            if (! $link instanceof DOMElement) {
                continue;
            }

            $clubId = LvfDocument::clubIdFromHref($link->getAttribute('href'));
            $name = LvfDocument::text($link);

            if ($clubId === null || $name === '') {
                continue;
            }

            // Presente solo sulla pagina risultati; sul calendario le gare non
            // hanno ancora un punteggio e la cella non viene emessa affatto.
            $setsCell = $document->primo(".//th[contains(@class, 'num')]", $row);
            $setsText = LvfDocument::text($setsCell);

            $teams[] = [
                'clubId' => $clubId,
                'name' => $name,
                'sets' => is_numeric($setsText) ? (int) $setsText : null,
            ];
        }

        return $teams;
    }
}

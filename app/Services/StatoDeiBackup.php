<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Lo stato dei backup leggibile da fuori (docs/STANDARD_BACKUP_LOG.md §5 e §6).
 *
 * I tre workflow (`backup-db.yml`, `backup-media.yml`, `verifica-restore.yml`)
 * dicono qui cosa è arrivato e dove, con un POST autenticato
 * (StatoDeiBackupController). Il sito non guarda i bucket: registra l'ora in
 * cui il workflow ha riletto la copia, e l'esito si calcola a ogni lettura,
 * così un workflow che smette di girare fa diventare rosso lo stato da solo.
 *
 * Solo date, esiti e dimensioni: niente nomi di bucket, di file o di host. Il
 * repository e la rotta sono pubblici.
 *
 * Ogni dato ha una chiave sua nello store `persistente` (non svuotato dai
 * rilasci): i due job della verifica del restore scrivono in parallelo, e con
 * un record unico l'ultimo arrivato cancellerebbe l'esito dell'altro.
 */
class StatoDeiBackup
{
    public const SISTEMA = 'sito-savino';

    /** §6: oltre questo, il giornaliero non è arrivato sul cloud. */
    public const ORE_MASSIME_DAL_BACKUP = 26;

    /** §6: una prova di ripristino più vecchia non conta. */
    public const GIORNI_MASSIMI_DALLA_PROVA = 8;

    /** La copia su R2 è quella con il bucket lock: la copia immutabile. */
    public const DESTINAZIONE_IMMUTABILE = 'r2';

    /** @var list<string> */
    public const DESTINAZIONI = ['spaces', 'r2'];

    public const ESITO_PROVA_OK = 'ok';

    public const ESITO_PROVA_FALLITA = 'fallita';

    private const PREFISSO = 'stato-backup:';

    /**
     * Il backup del database è stato riletto sulle destinazioni indicate.
     *
     * @param  list<string>  $destinazioni
     */
    public function registraBackupDelDatabase(array $destinazioni, ?int $dimensione = null, ?string $meseDelMensile = null): void
    {
        $destinazioni = array_values(array_intersect(self::DESTINAZIONI, $destinazioni));

        if ($destinazioni === []) {
            return;
        }

        $adesso = $this->adesso();

        foreach ($destinazioni as $destinazione) {
            $this->memoria()->forever(self::PREFISSO.'db:'.$destinazione, $adesso);
        }

        $this->memoria()->forever(self::PREFISSO.'db:ultimo', $adesso);

        if ($dimensione !== null) {
            $this->memoria()->forever(self::PREFISSO.'db:dimensione', $dimensione);
        }

        if ($meseDelMensile !== null) {
            $this->memoria()->forever(self::PREFISSO.'db:mensile', $meseDelMensile);
        }
    }

    /**
     * La copia dei media è finita sulle destinazioni indicate.
     *
     * @param  list<string>  $destinazioni
     */
    public function registraBackupDeiMedia(array $destinazioni): void
    {
        $adesso = $this->adesso();

        foreach (array_intersect(self::DESTINAZIONI, $destinazioni) as $destinazione) {
            $this->memoria()->forever(self::PREFISSO.'media:'.$destinazione, $adesso);
        }
    }

    /** Un job di `verifica-restore.yml` ha finito, bene o male. */
    public function registraProvaDiRipristino(string $fonte, bool $riuscita): void
    {
        if (! in_array($fonte, self::DESTINAZIONI, true)) {
            return;
        }

        $this->memoria()->forever(self::PREFISSO.'ripristino:'.$fonte, [
            'data' => $this->adesso(),
            'esito' => $riuscita ? self::ESITO_PROVA_OK : self::ESITO_PROVA_FALLITA,
        ]);
    }

    /**
     * Lo stato nello schema del §5, con l'esito del §6.
     *
     * @return array{
     *     sistema: string,
     *     ultimo_backup: ?string,
     *     ultimo_backup_cloud: array<string, ?string>,
     *     ultima_copia_immutabile: ?string,
     *     ultima_prova_ripristino: ?string,
     *     esito_prova_ripristino: ?string,
     *     esito: string,
     *     motivo: ?string,
     *     dimensione_ultimo_backup: ?int,
     *     ultimo_backup_mensile: ?string,
     *     ultimo_backup_media: array<string, ?string>,
     *     generato_il: string,
     * }
     */
    public function stato(): array
    {
        $adesso = now()->toImmutable()->utc();

        $cloud = [];
        $media = [];
        $prove = [];

        foreach (self::DESTINAZIONI as $destinazione) {
            $cloud[$destinazione] = $this->data('db:'.$destinazione);
            $media[$destinazione] = $this->data('media:'.$destinazione);
            $prove[$destinazione] = $this->prova($destinazione);
        }

        $ultimaProva = $this->provaPiuVecchia($prove);
        $esitoProva = $this->esitoDelleProve($prove);
        $motivi = $this->motiviDelRosso($adesso, $cloud, $prove, $ultimaProva);

        $dimensione = $this->memoria()->get(self::PREFISSO.'db:dimensione');
        $mensile = $this->memoria()->get(self::PREFISSO.'db:mensile');

        return [
            'sistema' => self::SISTEMA,
            'ultimo_backup' => $this->data('db:ultimo'),
            'ultimo_backup_cloud' => $cloud,
            'ultima_copia_immutabile' => $cloud[self::DESTINAZIONE_IMMUTABILE],
            'ultima_prova_ripristino' => $ultimaProva,
            'esito_prova_ripristino' => $esitoProva,
            'esito' => $motivi === [] ? 'verde' : 'rosso',
            'motivo' => $motivi === [] ? null : implode('; ', $motivi),
            'dimensione_ultimo_backup' => is_int($dimensione) ? $dimensione : null,
            'ultimo_backup_mensile' => is_string($mensile) ? $mensile : null,
            'ultimo_backup_media' => $media,
            'generato_il' => $adesso->toIso8601ZuluString(),
        ];
    }

    /**
     * Le regole del §6, una frase per ciascuna che non è rispettata.
     *
     * @param  array<string, ?string>  $cloud
     * @param  array<string, array{data: string, esito: string}|null>  $prove
     * @return list<string>
     */
    private function motiviDelRosso(CarbonImmutable $adesso, array $cloud, array $prove, ?string $ultimaProva): array
    {
        $limiteBackup = $adesso->subHours(self::ORE_MASSIME_DAL_BACKUP);
        $motivi = [];

        $arrivati = array_filter($cloud, fn (?string $data): bool => $this->dopo($data, $limiteBackup));

        if ($arrivati === []) {
            $motivi[] = sprintf('nessun backup arrivato sul cloud nelle ultime %d ore', self::ORE_MASSIME_DAL_BACKUP);
        }

        if (! $this->dopo($cloud[self::DESTINAZIONE_IMMUTABILE], $limiteBackup)) {
            $motivi[] = sprintf('copia immutabile assente da più di %d ore', self::ORE_MASSIME_DAL_BACKUP);
        }

        foreach ($prove as $fonte => $prova) {
            if ($prova !== null && $prova['esito'] === self::ESITO_PROVA_FALLITA) {
                $motivi[] = "ultima prova di ripristino fallita ({$fonte})";
            }
        }

        if (! $this->dopo($ultimaProva, $adesso->subDays(self::GIORNI_MASSIMI_DALLA_PROVA))) {
            $motivi[] = sprintf('nessuna prova di ripristino negli ultimi %d giorni su tutte le copie', self::GIORNI_MASSIMI_DALLA_PROVA);
        }

        return $motivi;
    }

    /**
     * La prova più vecchia fra le copie: se una smette di essere verificata,
     * è lei a far scadere lo stato. Manca anche una sola copia, manca la prova.
     *
     * @param  array<string, array{data: string, esito: string}|null>  $prove
     */
    private function provaPiuVecchia(array $prove): ?string
    {
        $date = [];

        foreach ($prove as $prova) {
            if ($prova === null) {
                return null;
            }

            $date[] = $prova['data'];
        }

        sort($date);

        return $date[0] ?? null;
    }

    /** @param  array<string, array{data: string, esito: string}|null>  $prove */
    private function esitoDelleProve(array $prove): ?string
    {
        $esiti = array_map(fn (?array $prova): ?string => $prova['esito'] ?? null, $prove);

        if (in_array(self::ESITO_PROVA_FALLITA, $esiti, true)) {
            return self::ESITO_PROVA_FALLITA;
        }

        return in_array(null, $esiti, true) ? null : self::ESITO_PROVA_OK;
    }

    private function dopo(?string $data, CarbonImmutable $limite): bool
    {
        return $data !== null && CarbonImmutable::parse($data)->greaterThanOrEqualTo($limite);
    }

    private function data(string $chiave): ?string
    {
        $valore = $this->memoria()->get(self::PREFISSO.$chiave);

        return is_string($valore) ? $valore : null;
    }

    /** @return array{data: string, esito: string}|null */
    private function prova(string $fonte): ?array
    {
        $valore = $this->memoria()->get(self::PREFISSO.'ripristino:'.$fonte);

        if (! is_array($valore) || ! is_string($valore['data'] ?? null) || ! is_string($valore['esito'] ?? null)) {
            return null;
        }

        return ['data' => $valore['data'], 'esito' => $valore['esito']];
    }

    private function adesso(): string
    {
        return now()->toImmutable()->utc()->toIso8601ZuluString();
    }

    /** Lo store che il `cache:clear` dei rilasci non svuota (config/cache.php). */
    private function memoria(): Repository
    {
        return Cache::store('persistente');
    }
}

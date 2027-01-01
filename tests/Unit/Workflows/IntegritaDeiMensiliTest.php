<?php

namespace Tests\Unit\Workflows;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Il passo «Verifica l'ultimo mensile» di verifica-restore.yml: ogni
 * settimana l'ultimo mensile si scarica, si confronta col suo checksum e si
 * decifra fino alla riga di chiusura di mysqldump.
 */
class IntegritaDeiMensiliTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const BUCKET = 'sito-savino-backups';

    private const PASSPHRASE = 'passphrase-di-prova';

    private string $gnupg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
        $this->gnupg = $this->s3.'/.gnupg';
        File::ensureDirectoryExists($this->gnupg, 0700);
    }

    #[Test]
    public function l_ultimo_mensile_integro_passa(): void
    {
        $this->mensile('2026-12', "-- MySQL dump\nINSERT INTO t VALUES (1);\n-- Dump completed on 2026-12-01\n");
        $this->mensile('2027-01', "-- MySQL dump\nINSERT INTO t VALUES (2);\n-- Dump completed on 2027-01-01\n");

        $esito = $this->verifica();

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame('db-mensili/2027-01/backup-2027-01-01T030000Z.sql.gz.gpg', $esito['uscite']['chiave']);
    }

    #[Test]
    public function un_mensile_troncato_ferma_il_passo(): void
    {
        $this->mensile('2027-01', "-- MySQL dump\nINSERT INTO t VALUES (2");

        $esito = $this->verifica();

        $this->assertSame(1, $esito['esito'], $esito['output']);
        $this->assertStringContainsString('troncato', $esito['output']);
    }

    #[Test]
    public function un_mensile_che_non_combacia_col_checksum_ferma_il_passo(): void
    {
        $chiave = $this->mensile('2027-01', "-- Dump completed on 2027-01-01\n");
        $this->mettiNelBucket(self::BUCKET, $chiave, 'alterato');

        $this->assertNotSame(0, $this->verifica()['esito']);
    }

    #[Test]
    public function un_mensile_cifrato_con_un_altra_passphrase_ferma_il_passo(): void
    {
        $this->mensile('2027-01', "-- Dump completed on 2027-01-01\n", 'altra-passphrase');

        $this->assertSame(1, $this->verifica()['esito']);
    }

    #[Test]
    public function il_mensile_del_mese_scorso_basta_il_primo_del_mese(): void
    {
        $this->mensile('2026-12', "-- Dump completed on 2026-12-01\n");

        $this->assertSame(0, $this->verifica(['OROLOGIO' => '1798761605'])['esito']);
    }

    #[Test]
    public function un_mensile_di_mesi_fa_vuol_dire_che_non_se_ne_creano_piu(): void
    {
        $this->mensile('2026-10', "-- Dump completed on 2026-10-01\n");

        $esito = $this->verifica();

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('non si stanno creando', $esito['output']);
    }

    #[Test]
    public function un_elenco_fallito_non_passa_per_bucket_senza_mensili(): void
    {
        $this->mensile('2027-01', "-- Dump completed on 2027-01-01\n");

        $esito = $this->verifica(['LS_GUASTO' => '1']);

        $this->assertNotSame(0, $esito['esito']);
        $this->assertStringNotContainsString('Nessun mensile', $esito['output']);
    }

    #[Test]
    public function il_mensile_si_verifica_anche_se_il_ripristino_e_fallito(): void
    {
        $passi = array_column(Yaml::parseFile(base_path('.github/workflows/verifica-restore.yml'))['jobs']['verifica']['steps'], null, 'id');

        $this->assertMatchesRegularExpression('/!\s*cancelled\(\)|always\(\)/', (string) ($passi['mensile']['if'] ?? ''));
    }

    #[Test]
    public function con_il_prefisso_vuoto_il_passo_lo_dice(): void
    {
        File::ensureDirectoryExists($this->s3.'/'.self::BUCKET.'/db');

        $esito = $this->verifica();

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('Nessun mensile', $esito['output']);
    }

    #[Test]
    public function senza_mensili_il_passo_lo_dice(): void
    {
        $this->mettiNelBucket(self::BUCKET, 'db-mensili/.keep', '');

        $esito = $this->verifica();

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('Nessun mensile', $esito['output']);
    }

    /**
     * Mette nel bucket un mensile cifrato come lo cifra backup-db.yml, con il
     * suo `.sha256`.
     */
    private function mensile(string $mese, string $dump, string $passphrase = self::PASSPHRASE): string
    {
        $nome = "backup-{$mese}-01T030000Z.sql.gz.gpg";
        $chiave = "db-mensili/{$mese}/{$nome}";
        $percorso = "{$this->s3}/".self::BUCKET."/{$chiave}";
        File::ensureDirectoryExists(dirname($percorso));

        $cifra = new Process([
            'gpg', '--homedir', $this->gnupg, '--symmetric', '--batch', '--yes',
            '--passphrase', $passphrase, '--pinentry-mode', 'loopback',
            '--cipher-algo', 'AES256', '--compress-algo', 'none', '--output', $percorso,
        ]);
        $cifra->setInput(gzencode($dump))->mustRun();

        $this->mettiNelBucket(self::BUCKET, $chiave.'.sha256', hash_file('sha256', $percorso)."  {$nome}\n");

        return $chiave;
    }

    /**
     * Di norma il 2 gennaio 2027.
     *
     * @param  array<string, string>  $ambiente
     * @return array{esito: int, output: string, uscite: array<string, string>}
     */
    private function verifica(array $ambiente = []): array
    {
        return $this->eseguiIlPasso('verifica-restore.yml', 'verifica', 'mensile', [
            'BUCKET' => self::BUCKET,
            'ENDPOINT' => 'https://spaces.invalid',
            'GPG_PASSPHRASE' => self::PASSPHRASE,
            'GNUPGHOME' => $this->gnupg,
            'OROLOGIO' => '1798858800',
            ...$ambiente,
        ]);
    }
}

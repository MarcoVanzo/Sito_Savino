<?php

namespace Tests\Unit\Workflows;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * `scripts/verify-backup.sh`, lo script che si lancia a mano per aprire un
 * backup: quale dump sceglie, la passphrase letta così com'è, i messaggi
 * d'errore che `set -e` non deve inghiottire.
 */
class ScriptDiVerificaDelBackupTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const BUCKET = 'sito-savino-backups';

    /** Con una barra rovesciata: `read` senza -r la toglieva. */
    private const PASSPHRASE = 'prova\\con-barra';

    private string $gnupg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
        $this->gnupg = $this->s3.'/.gnupg';
        File::ensureDirectoryExists($this->gnupg, 0700);
    }

    #[Test]
    public function apre_l_ultimo_dump_per_nome_con_la_passphrase_intera(): void
    {
        $this->dump('2027/01/backup-2027-01-01T030000Z', '2027-01-01 03:05:00');
        $this->dump('2026/11/backup-2026-11-01T030000Z', '2027-01-01 10:00:00');

        $esito = $this->verifica();

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertStringContainsString('Backup trovato: db/2027/01/backup-2027-01-01T030000Z', $esito['output']);
        $this->assertStringContainsString('VERIFICA COMPLETATA', $esito['output']);
    }

    #[Test]
    public function la_data_chiesta_e_quella_del_dump_non_del_caricamento(): void
    {
        $this->dump('2027/01/backup-2027-01-01T030000Z', '2027-01-01 03:05:00');
        $this->dump('2026/12/backup-2026-12-31T030000Z', '2027-01-01 05:00:00');

        $esito = $this->verifica(['2027-01-01']);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertStringContainsString('Backup trovato: db/2027/01/backup-2027-01-01T030000Z', $esito['output']);
    }

    #[Test]
    public function una_passphrase_sbagliata_lo_dice(): void
    {
        $this->dump('2027/01/backup-2027-01-01T030000Z', '2027-01-01 03:05:00');

        $esito = $this->verifica([], 'sbagliata');

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('Decifratura fallita', $esito['output']);
    }

    #[Test]
    public function senza_backup_lo_dice(): void
    {
        $this->mettiNelBucket(self::BUCKET, 'db/.keep', '');

        $esito = $this->verifica();

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('Nessun backup trovato', $esito['output']);
    }

    #[Test]
    public function un_elenco_fallito_non_passa_per_bucket_vuoto(): void
    {
        $this->dump('2027/01/backup-2027-01-01T030000Z', '2027-01-01 03:05:00');

        $esito = $this->eseguiLoScript('verify-backup.sh', [], self::PASSPHRASE."\n", [
            'GNUPGHOME' => $this->gnupg,
            'LS_GUASTO' => '1',
        ]);

        $this->assertNotSame(0, $esito['esito']);
        $this->assertStringNotContainsString('Nessun backup trovato', $esito['output']);
    }

    #[Test]
    public function restore_elenca_i_backup_in_ordine_di_nome(): void
    {
        $this->dump('2027/01/backup-2027-01-01T030000Z', '2027-01-01 03:05:00');
        $this->dump('2026/11/backup-2026-11-01T030000Z', '2027-01-01 10:00:00');

        $esito = $this->eseguiLoScript('restore-db.sh');

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertLessThan(
            strpos($esito['output'], 'backup-2027-01-01T030000Z'),
            strpos($esito['output'], 'backup-2026-11-01T030000Z'),
        );
    }

    /** Un dump cifrato come lo cifra backup-db.yml, con il suo `.sha256`. */
    private function dump(string $percorso, string $caricatoIl): void
    {
        $chiave = "db/{$percorso}.sql.gz.gpg";
        $file = "{$this->s3}/".self::BUCKET."/{$chiave}";
        File::ensureDirectoryExists(dirname($file));

        $cifra = new Process([
            'gpg', '--homedir', $this->gnupg, '--symmetric', '--batch', '--yes',
            '--passphrase', self::PASSPHRASE, '--pinentry-mode', 'loopback',
            '--cipher-algo', 'AES256', '--compress-algo', 'none', '--output', $file,
        ]);
        $cifra->setInput(gzencode("-- MySQL dump\nCREATE TABLE t (id int);\n-- Dump completed on 2027-01-01\n"))->mustRun();

        $this->mettiNelBucket(self::BUCKET, $chiave.'.sha256', hash_file('sha256', $file).'  '.basename($chiave)."\n");
        touch($file, strtotime($caricatoIl));
        touch($file.'.sha256', strtotime($caricatoIl));
    }

    /**
     * @param  list<string>  $argomenti
     * @return array{esito: int, output: string}
     */
    private function verifica(array $argomenti = [], string $passphrase = self::PASSPHRASE): array
    {
        return $this->eseguiLoScript('verify-backup.sh', $argomenti, $passphrase."\n", [
            'GNUPGHOME' => $this->gnupg,
        ]);
    }
}

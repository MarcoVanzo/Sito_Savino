<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il passo «Copia mensile su Spaces» di backup-db.yml: il primo backup
 * riuscito del mese si copia sotto `db-mensili/AAAA-MM/`, con il suo checksum,
 * e il giorno dopo R2 lo copia e lo blocca per un anno. Un mensile sbagliato
 * resta lì: questi casi non devono produrne.
 */
class MensiliDelBackupDelDatabaseTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const BUCKET = 'sito-savino-backups';

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
    }

    #[Test]
    public function il_primo_backup_del_mese_diventa_il_mensile_con_il_suo_checksum(): void
    {
        $esito = $this->giorno('2027-01-01T030000Z');

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame('2027-01', $esito['uscite']['mese']);
        $this->assertSame([
            'db-mensili/2027-01/backup-2027-01-01T030000Z.sql.gz.gpg',
            'db-mensili/2027-01/backup-2027-01-01T030000Z.sql.gz.gpg.sha256',
        ], $this->chiaviNelBucket(self::BUCKET, 'db-mensili/'));
    }

    #[Test]
    public function il_secondo_backup_del_mese_non_ne_crea_un_altro(): void
    {
        $this->giorno('2027-01-01T030000Z');
        $esito = $this->giorno('2027-01-02T030000Z');

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertCount(2, $this->chiaviNelBucket(self::BUCKET, 'db-mensili/2027-01/'));
    }

    #[Test]
    public function una_copia_del_checksum_fallita_non_lascia_un_mensile_senza_checksum(): void
    {
        $primo = $this->giorno('2027-01-01T030000Z', ['FAIL_KEY' => 'db-mensili/.*\.sha256$']);
        $secondo = $this->giorno('2027-01-02T030000Z');

        $this->assertNotSame(0, $primo['esito']);
        $this->assertSame(0, $secondo['esito'], $secondo['output']);

        foreach ($this->chiaviNelBucket(self::BUCKET, 'db-mensili/') as $chiave) {
            if (str_ends_with($chiave, '.gpg')) {
                $this->assertContains($chiave.'.sha256', $this->chiaviNelBucket(self::BUCKET, 'db-mensili/'));
            }
        }
    }

    #[Test]
    public function un_mensile_gia_presente_senza_checksum_ferma_il_passo_e_lo_dice(): void
    {
        $this->mettiNelBucket(self::BUCKET, 'db-mensili/2027-01/backup-2027-01-01T030000Z.sql.gz.gpg', str_repeat('x', 2000));

        $esito = $this->giorno('2027-01-02T030000Z');

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('non ha il suo .sha256', $esito['output']);
    }

    #[Test]
    public function un_elenco_fallito_non_fa_nascere_un_secondo_mensile(): void
    {
        $this->giorno('2027-01-01T030000Z');

        $esito = $this->giorno('2027-01-02T030000Z', ['LS_GUASTO' => '1']);

        $this->assertNotSame(0, $esito['esito']);
        $this->assertSame([
            'db-mensili/2027-01/backup-2027-01-01T030000Z.sql.gz.gpg',
            'db-mensili/2027-01/backup-2027-01-01T030000Z.sql.gz.gpg.sha256',
        ], $this->chiaviNelBucket(self::BUCKET, 'db-mensili/'));
    }

    #[Test]
    public function il_dump_nato_a_fine_mese_e_il_mensile_del_suo_mese(): void
    {
        $naming = $this->eseguiIlPasso('backup-db.yml', 'backup', 'naming', [
            'BUCKET_NAME' => self::BUCKET,
            // 31/12/2026 23:59:59 UTC: la chiamata dopo è già il 2027.
            'OROLOGIO' => '1798761599',
        ]);

        $this->assertSame('2026-12', $naming['uscite']['mese']);
        $this->assertSame('db/2026/12/backup-2026-12-31T235959Z.sql.gz.gpg', $naming['uscite']['s3_path']);

        $this->mettiNelBucket(self::BUCKET, $naming['uscite']['s3_path'], str_repeat('x', 2000));
        $this->mettiNelBucket(self::BUCKET, $naming['uscite']['s3_path'].'.sha256', 'sha');

        $esito = $this->eseguiIlPasso('backup-db.yml', 'backup', 'mensile', [
            'BUCKET_NAME' => self::BUCKET,
            'SPACES_ENDPOINT' => 'https://spaces.invalid',
            'S3_PATH' => $naming['uscite']['s3_path'],
            'FILENAME' => $naming['uscite']['filename'],
            'MESE' => $naming['uscite']['mese'],
        ]);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame(['db-mensili/2026-12/'], array_values(array_unique(array_map(
            fn (string $chiave): string => substr($chiave, 0, strlen('db-mensili/2026-12/')),
            $this->chiaviNelBucket(self::BUCKET, 'db-mensili/'),
        ))));
    }

    /**
     * Il backup giornaliero del giorno (dump e checksum sotto `db/`), poi il
     * passo mensile.
     *
     * @param  array<string, string>  $ambiente
     * @return array{esito: int, output: string, uscite: array<string, string>}
     */
    private function giorno(string $timestamp, array $ambiente = []): array
    {
        $anno = substr($timestamp, 0, 4);
        $mese = substr($timestamp, 5, 2);
        $nome = "backup-{$timestamp}.sql.gz.gpg";
        $chiave = "db/{$anno}/{$mese}/{$nome}";

        $this->mettiNelBucket(self::BUCKET, $chiave, str_repeat('x', 2000));
        $this->mettiNelBucket(self::BUCKET, $chiave.'.sha256', "sha  {$nome}");

        return $this->eseguiIlPasso('backup-db.yml', 'backup', 'mensile', [
            'BUCKET_NAME' => self::BUCKET,
            'SPACES_ENDPOINT' => 'https://spaces.invalid',
            'S3_PATH' => $chiave,
            'FILENAME' => $nome,
            'MESE' => "{$anno}-{$mese}",
            ...$ambiente,
        ]);
    }
}

<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Il passo «Confronta la dimensione col backup precedente» di backup-db.yml:
 * un dump molto più piccolo del giorno prima fa diventare rosso il run,
 * dopo che il backup è già stato caricato.
 */
class DimensioneDelDumpTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const BUCKET = 'sito-savino-backups';

    private const OGGI = 'db/2027/01/backup-2027-01-02T030000Z.sql.gz.gpg';

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
    }

    #[Test]
    public function un_dump_dimezzato_rispetto_a_ieri_ferma_il_run(): void
    {
        $this->mettiNelBucket(self::BUCKET, 'db/2027/01/backup-2027-01-01T030000Z.sql.gz.gpg', str_repeat('x', 10000));
        $this->mettiNelBucket(self::BUCKET, self::OGGI, str_repeat('x', 4000));

        $esito = $this->confronta(4000);

        $this->assertSame(1, $esito['esito'], $esito['output']);
        $this->assertStringContainsString('backup-2027-01-01T030000Z', $esito['output']);
    }

    #[Test]
    public function un_dump_simile_a_ieri_passa(): void
    {
        $this->mettiNelBucket(self::BUCKET, 'db/2027/01/backup-2027-01-01T030000Z.sql.gz.gpg', str_repeat('x', 10000));
        $this->mettiNelBucket(self::BUCKET, self::OGGI, str_repeat('x', 9000));

        $this->assertSame(0, $this->confronta(9000)['esito']);
    }

    #[Test]
    public function il_precedente_si_sceglie_per_nome_non_per_data_di_caricamento(): void
    {
        // Ieri piccolo (il confronto passa), un dump vecchio e grande
        // ricaricato dopo: letto come precedente farebbe fallire il passo.
        $this->mettiNelBucket(self::BUCKET, 'db/2027/01/backup-2027-01-01T030000Z.sql.gz.gpg', str_repeat('x', 5000), '2027-01-01 03:05:00');
        $this->mettiNelBucket(self::BUCKET, 'db/2026/11/backup-2026-11-01T030000Z.sql.gz.gpg', str_repeat('x', 50000), '2027-01-02 02:00:00');
        $this->mettiNelBucket(self::BUCKET, self::OGGI, str_repeat('x', 5000), '2027-01-02 03:05:00');

        $esito = $this->confronta(5000);

        $this->assertSame(0, $esito['esito'], $esito['output']);
    }

    #[Test]
    public function il_primo_backup_non_ha_con_chi_confrontarsi(): void
    {
        $this->mettiNelBucket(self::BUCKET, self::OGGI, str_repeat('x', 4000));

        $esito = $this->confronta(4000);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertStringContainsString('Nessun backup precedente', $esito['output']);
    }

    #[Test]
    public function un_elenco_fallito_ferma_il_passo(): void
    {
        $this->mettiNelBucket(self::BUCKET, self::OGGI, str_repeat('x', 4000));

        $this->assertNotSame(0, $this->confronta(4000, ['LS_GUASTO' => '1'])['esito']);
    }

    #[Test]
    public function un_dump_sospetto_non_diventa_il_mensile(): void
    {
        $passi = array_column(Yaml::parseFile(base_path('.github/workflows/backup-db.yml'))['jobs']['backup']['steps'], null, 'id');
        $ordine = array_flip(array_keys($passi));

        // Prima dei mensili, che partono solo se il confronto è passato
        // (nessun `if:` con always() o failure()).
        foreach (['mensile', 'mensile_r2'] as $mensile) {
            $this->assertLessThan($ordine[$mensile], $ordine['confronto']);
            $this->assertDoesNotMatchRegularExpression('/always\(\)|failure\(\)|!\s*cancelled/', (string) ($passi[$mensile]['if'] ?? ''));
        }
    }

    /**
     * @param  array<string, string>  $ambiente
     * @return array{esito: int, output: string, uscite: array<string, string>}
     */
    private function confronta(int $dimensione, array $ambiente = []): array
    {
        return $this->eseguiIlPasso('backup-db.yml', 'backup', 'confronto', [
            'BUCKET_NAME' => self::BUCKET,
            'SPACES_ENDPOINT' => 'https://spaces.invalid',
            'S3_PATH' => self::OGGI,
            'DIMENSIONE' => (string) $dimensione,
            'SOGLIA_PERCENTO' => '50',
            ...$ambiente,
        ]);
    }
}

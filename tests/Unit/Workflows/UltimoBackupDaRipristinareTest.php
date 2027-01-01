<?php

namespace Tests\Unit\Workflows;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il passo «Trova l'ultimo backup» di verifica-restore.yml: l'ultimo è quello
 * col timestamp più recente nel nome, non l'ultimo caricato. Un dump vecchio
 * ricaricato oggi (una copia a mano, un riallineamento di R2) non deve
 * prendere il suo posto e far fallire la verifica come «giornaliero fermo».
 */
class UltimoBackupDaRipristinareTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const BUCKET = 'sito-savino-backups';

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
    }

    #[Test]
    public function sceglie_il_backup_col_nome_piu_recente_anche_se_un_altro_e_stato_caricato_dopo(): void
    {
        $oggi = now()->utc();
        $recente = $this->chiave($oggi->copy()->subHours(2));
        $vecchio = $this->chiave($oggi->copy()->subDays(3));

        $this->mettiNelBucket(self::BUCKET, $recente, 'dump', $oggi->copy()->subHours(2)->toDateTimeString());
        $this->mettiNelBucket(self::BUCKET, $vecchio, 'dump', $oggi->copy()->subMinutes(5)->toDateTimeString());

        $esito = $this->trova();

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame($recente, $esito['uscite']['chiave']);
    }

    #[Test]
    public function senza_backup_lo_dice(): void
    {
        $this->mettiNelBucket(self::BUCKET, 'db/.keep', '');

        $esito = $this->trova();

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('Nessun backup trovato', $esito['output']);
    }

    #[Test]
    public function con_il_prefisso_vuoto_lo_dice(): void
    {
        File::ensureDirectoryExists($this->s3.'/'.self::BUCKET);

        $esito = $this->trova();

        $this->assertSame(1, $esito['esito']);
        $this->assertStringContainsString('Nessun backup trovato', $esito['output']);
    }

    #[Test]
    public function un_elenco_fallito_non_passa_per_bucket_vuoto(): void
    {
        $this->mettiNelBucket(self::BUCKET, $this->chiave(now()->utc()->subHours(2)), 'dump');

        $esito = $this->trova(['LS_GUASTO' => '1']);

        $this->assertNotSame(0, $esito['esito']);
        $this->assertStringNotContainsString('Nessun backup trovato', $esito['output']);
    }

    /**
     * @param  array<string, string>  $ambiente
     * @return array{esito: int, output: string, uscite: array<string, string>}
     */
    private function trova(array $ambiente = []): array
    {
        return $this->eseguiIlPasso('verifica-restore.yml', 'verifica', 'ultimo', [
            'BUCKET' => self::BUCKET,
            'ENDPOINT' => 'https://spaces.invalid',
            ...$ambiente,
        ]);
    }

    private function chiave(CarbonInterface $quando): string
    {
        return sprintf('db/%s/backup-%s.sql.gz.gpg', $quando->format('Y/m'), $quando->format('Y-m-d\THis\Z'));
    }
}

<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il passo «Upload manifest e log» di backup-media.yml: manifest e log vanno
 * nella cartella del mese in cui il manifest è nato.
 */
class ManifestDeiMediaTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const BUCKET = 'sito-savino-backups';

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
    }

    #[Test]
    public function il_manifest_delle_23_59_del_31_resta_nel_suo_mese(): void
    {
        file_put_contents($this->s3.'/.lavoro/manifest-2026-12-31T235959Z.txt', "# Media Backup Manifest\n");
        file_put_contents($this->s3.'/.lavoro/rclone-sync.log', "log\n");

        $esito = $this->eseguiIlPasso('backup-media.yml', 'backup-media', 'Upload manifest e log', [
            'BACKUP_BUCKET' => self::BUCKET,
            'BACKUP_ENDPOINT' => 'https://spaces.invalid',
            'TIMESTAMP' => '2026-12-31T235959Z',
            'MANIFEST_FILE' => 'manifest-2026-12-31T235959Z.txt',
            // L'orologio è già al 2027 quando il passo parte.
            'OROLOGIO' => '1798761605',
        ]);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame([
            'media/_logs/2026/12/sync-2026-12-31T235959Z.log',
            'media/_manifests/2026/12/manifest-2026-12-31T235959Z.txt',
        ], $this->chiaviNelBucket(self::BUCKET, 'media/'));
    }
}

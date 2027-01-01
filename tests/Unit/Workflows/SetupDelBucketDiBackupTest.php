<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `scripts/setup-backup-space.sh` usa una chiave ad accesso completo: il
 * profilo si dichiara a ogni lancio, non se ne prende uno lasciato sulla
 * macchina.
 */
class SetupDelBucketDiBackupTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparaIlBucketFinto();
    }

    #[Test]
    public function senza_aws_profile_si_ferma_prima_di_chiamare_spaces(): void
    {
        $esito = $this->eseguiLoScript('setup-backup-space.sh');

        $this->assertNotSame(0, $esito['esito']);
        $this->assertStringContainsString('AWS_PROFILE=<profilo>', $esito['output']);
        $this->assertSame('', trim((string) file_get_contents($this->s3.'/.chiamate')));
    }
}

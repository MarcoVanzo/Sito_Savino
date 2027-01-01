<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il passo «Conta file sorgente» di backup-media.yml decide se copiare: con
 * zero file salta la copia e il job finisce verde. Un elenco che non riesce
 * (rete, credenziali) non deve sembrare un bucket vuoto.
 */
class ConteggioDeiMediaDaCopiareTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    #[Test]
    public function con_i_file_in_produzione_la_copia_parte(): void
    {
        $esito = $this->eseguiIlPasso('backup-media.yml', 'backup-media', 'pre_sync', ['PROD_BUCKET' => 'media']);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame('3', $esito['uscite']['prod_count']);
        $this->assertSame('false', $esito['uscite']['skip_sync']);
    }

    #[Test]
    public function il_bucket_davvero_vuoto_salta_la_copia(): void
    {
        $esito = $this->eseguiIlPasso('backup-media.yml', 'backup-media', 'pre_sync', ['PROD_BUCKET' => 'media', 'RCLONE_FILE' => '0']);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame('true', $esito['uscite']['skip_sync']);
    }

    #[Test]
    public function un_elenco_fallito_ferma_il_passo_invece_di_saltare_la_copia(): void
    {
        $esito = $this->eseguiIlPasso('backup-media.yml', 'backup-media', 'pre_sync', ['PROD_BUCKET' => 'media', 'RCLONE_GUASTO' => '1']);

        $this->assertNotSame(0, $esito['esito']);
        $this->assertArrayNotHasKey('skip_sync', $esito['uscite']);
    }
}

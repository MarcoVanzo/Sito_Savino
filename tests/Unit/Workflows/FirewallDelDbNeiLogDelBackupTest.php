<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il backup apre il firewall del DB di produzione all'IP del runner e poi lo
 * richiude (backup-db.yml). Il repository è pubblico, e con lui i log delle
 * run: l'elenco delle Trusted Sources (IP di sviluppo, UUID del cluster), che
 * `doctl` stampa a ogni modifica, non deve comparirci.
 */
class FirewallDelDbNeiLogDelBackupTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const NON_PUBBLICI = ['203.0.113.77', '198.51.100.23', 'cccccccc-1111-2222-3333-444444444444'];

    #[Test]
    public function aprire_il_firewall_non_stampa_le_altre_trusted_sources(): void
    {
        $esito = $this->eseguiIlPasso('backup-db.yml', 'backup', 'Whitelist IP runner nel firewall del DB', [
            'RUNNER_IP' => '192.0.2.10',
        ]);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertNessunDatoNonPubblico($esito['output']);
    }

    #[Test]
    public function richiudere_il_firewall_non_stampa_le_altre_trusted_sources(): void
    {
        $esito = $this->eseguiIlPasso('backup-db.yml', 'backup', 'Rimuovi IP runner dal firewall del DB', [
            'RUNNER_IP' => '192.0.2.10',
            'CLUSTER_ID' => 'cccccccc-1111-2222-3333-444444444444',
        ]);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertStringContainsString('rimosso dalle Trusted Sources', $esito['output']);
        $this->assertNessunDatoNonPubblico($esito['output']);
    }

    private function assertNessunDatoNonPubblico(string $output): void
    {
        foreach (self::NON_PUBBLICI as $dato) {
            $this->assertStringNotContainsString($dato, $output);
        }
    }
}

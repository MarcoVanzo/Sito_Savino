<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * App Platform compila la testa di main, non il commit provato dalla run: un
 * deploy deve partire solo se nessuna run più recente è arrivata, anche se è
 * rimasto in coda nel gruppo `deploy-production` (ci.yml).
 */
class TurnoDiDeployTest extends TestCase
{
    use EseguePassiDeiWorkflow;

    private const RUN_SU_MAIN = '{"workflow_runs":[{"run_number":1131},{"run_number":1130},{"run_number":1129}]}';

    #[Test]
    public function il_deploy_in_coda_si_fa_da_parte_se_nel_frattempo_e_arrivata_una_run_piu_recente(): void
    {
        $esito = $this->eseguiIlPasso('ci.yml', 'deploy', 'turno', [
            'GH_RISPOSTA' => self::RUN_SU_MAIN,
            'QUESTA' => '1130',
            'GITHUB_REPOSITORY' => 'proprietario/repo',
        ]);

        $this->assertSame(0, $esito['esito'], $esito['output']);
        $this->assertSame('1', $esito['uscite']['successive']);
    }

    #[Test]
    public function il_deploy_della_run_piu_recente_parte(): void
    {
        $esito = $this->eseguiIlPasso('ci.yml', 'deploy', 'turno', [
            'GH_RISPOSTA' => self::RUN_SU_MAIN,
            'QUESTA' => '1131',
            'GITHUB_REPOSITORY' => 'proprietario/repo',
        ]);

        $this->assertSame('0', $esito['uscite']['successive']);
    }

    #[Test]
    public function checkout_e_deploy_dipendono_dal_ricontrollo_fatto_dentro_il_gruppo(): void
    {
        $job = Yaml::parseFile(base_path('.github/workflows/ci.yml'))['jobs']['deploy'];

        $this->assertSame('deploy-production', $job['concurrency']['group']);
        $this->assertSame('turno', $job['steps'][0]['id']);

        foreach (array_slice($job['steps'], 1) as $step) {
            $this->assertSame("steps.turno.outputs.successive == '0'", $step['if'] ?? null, $step['name']);
        }
    }
}

<?php

namespace Tests\Unit\Services;

use App\Services\Cev\GuastiDelPortaleCev;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il portale CEV cade a tratti di qualche ora e torna da solo: si avvisa solo
 * quando il guasto dura mezza giornata, poi una volta al giorno (#298).
 */
class GuastiDelPortaleCevTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cache.stores.persistente', ['driver' => 'array', 'serialize' => false]);
    }

    #[Test]
    public function un_guasto_di_poche_ore_non_avvisa(): void
    {
        $guasti = new GuastiDelPortaleCev;

        foreach (range(1, 11) as $giro) {
            $this->assertFalse($guasti->daSegnalare($guasti->registra()), "giro {$giro}");
        }
    }

    #[Test]
    public function avvisa_al_dodicesimo_giro_di_fila_e_poi_una_volta_al_giorno(): void
    {
        $guasti = new GuastiDelPortaleCev;
        $avvisi = [];

        foreach (range(1, 60) as $giro) {
            if ($guasti->daSegnalare($guasti->registra())) {
                $avvisi[] = $giro;
            }
        }

        $this->assertSame([12, 36, 60], $avvisi);
    }

    #[Test]
    public function un_giro_riuscito_azzera_il_conto(): void
    {
        $guasti = new GuastiDelPortaleCev;

        foreach (range(1, 8) as $giro) {
            $guasti->registra();
        }

        $guasti->azzera();

        $this->assertSame(1, $guasti->registra());
    }
}

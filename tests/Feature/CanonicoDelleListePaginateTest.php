<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `/news?page=2` dichiarava `/news` come canonico: Google lo ignorava e
 * Search Console segnalava «pagina canonica diversa da quella specificata».
 */
class CanonicoDelleListePaginateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function la_seconda_pagina_delle_notizie_e_canonica_di_se_stessa(): void
    {
        $html = $this->get('/news?page=2')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="'.url('/news').'?page=2">', $html);
        $this->assertStringContainsString('hreflang="it" href="'.url('/news').'?page=2"', $html);
    }

    #[Test]
    public function filtri_e_prima_pagina_tornano_all_indirizzo_base(): void
    {
        foreach (['/news?page=1', '/news?utm_source=x', '/news?page=abc'] as $indirizzo) {
            $html = $this->get($indirizzo)->assertOk()->getContent();

            $this->assertStringContainsString('<link rel="canonical" href="'.url('/news').'">', $html, $indirizzo);
        }
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Il 30/11/2026 uno scanner a ~300 richieste al minuto ha mandato in 504 il
 * sito: ogni 404 costruiva la pagina d'errore intera. Le sonde evidenti
 * prendono un 404 di testo; i vecchi link aperti da persone no.
 */
class SondeDegliScannerSenzaPaginaTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function le_sonde_degli_scanner_ricevono_un_404_di_testo(): void
    {
        foreach ([
            '/phpmyadmin/.env?v=RrpJM',
            '/%252eenv%252esave',
            '/secrets.yml',
            '/server/index.js',
            '/s3_credentials.csv',
            '/php-info.php',
            '/shop/.env',
        ] as $percorso) {
            $risposta = $this->get($percorso)->assertNotFound();

            $this->assertSame('Not Found', $risposta->getContent(), $percorso);
        }
    }

    #[Test]
    public function un_indirizzo_qualsiasi_ha_ancora_la_pagina_del_sito(): void
    {
        $this->get('/indirizzo-che-non-esiste')->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('Error'));
        $this->get('/wp-content/uploads/2018/08/download.jpg')->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('Error'));
    }
}

<?php

namespace Tests\Unit\Support;

use App\Support\IndirizziRiservati;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class IndirizziRiservatiTest extends TestCase
{
    #[Test]
    public function nasconde_i_token_e_toglie_i_parametri_che_non_sono_campagne_o_filtri(): void
    {
        $this->assertSame('https://sito.test/shop/checkout/conferma/[nascosto]', IndirizziRiservati::ripulisci('https://sito.test/shop/checkout/conferma/9f8e?token=PAYPAL&PayerID=X'));
        $this->assertSame('https://sito.test/reset-password/[nascosto]', IndirizziRiservati::ripulisci('https://sito.test/reset-password/abc?email=a%40b.it'));
        $this->assertSame('https://sito.test/recesso', IndirizziRiservati::ripulisci('https://sito.test/recesso?ordine=SDB-1&token=abc#modulo'));
        $this->assertSame('http://localhost:8000/news?categoria=a1&page=2', IndirizziRiservati::ripulisci('http://localhost:8000/news?categoria=a1&page=2&fbclid=x'));
        $this->assertSame('/verify-email/[nascosto]', IndirizziRiservati::ripulisci('/verify-email/12/0123456789abcdef0123456789abcdef'));
    }

    #[Test]
    public function un_valore_vuoto_resta_vuoto(): void
    {
        $this->assertNull(IndirizziRiservati::ripulisci(null));
        $this->assertSame('', IndirizziRiservati::ripulisci(''));
    }
}

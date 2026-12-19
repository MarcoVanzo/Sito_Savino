import { describe, expect, it } from 'vitest';
import { indirizzoPerLeStatistiche, ripulisciIndirizzo } from './indirizziSenzaSegreti.js';

describe('ripulisciIndirizzo', () => {
    it('non manda token ed email contenuti negli indirizzi', () => {
        expect(ripulisciIndirizzo('https://sito.test/reset-password/abc123?email=a%40b.it')).toBe(
            'https://sito.test/reset-password/[nascosto]',
        );
        expect(ripulisciIndirizzo('/shop/checkout/conferma/9f8e?token=PAYPAL&PayerID=X')).toBe(
            '/shop/checkout/conferma/[nascosto]',
        );
        expect(ripulisciIndirizzo('/en/shop/order/tok/receipt')).toBe('/en/shop/order/[nascosto]/receipt');
        expect(ripulisciIndirizzo('/shop/checkout/asta/uuid-1/annullato')).toBe('/shop/checkout/asta/[nascosto]/annullato');
        expect(ripulisciIndirizzo('/verify-email/12/0123456789abcdef0123456789abcdef')).toBe('/verify-email/[nascosto]');
        // Il «riprova» è una POST col token dell'ordine: finisce nei breadcrumb XHR.
        expect(ripulisciIndirizzo('/shop/checkout/retry/9f8e-uuid')).toBe('/shop/checkout/retry/[nascosto]');
        expect(ripulisciIndirizzo('/news/una-notizia')).toBe('/news/una-notizia');
    });
});

describe('indirizzoPerLeStatistiche', () => {
    const ripulito = (indirizzo) => {
        const url = indirizzoPerLeStatistiche(indirizzo);

        return url.pathname + url.search;
    };

    it('nasconde il token dell\'ordine e dell\'asta, e i parametri del gateway', () => {
        expect(ripulito('/shop/checkout/conferma/9f8e-uuid?token=PAYPAL&PayerID=X')).toBe('/shop/checkout/conferma/[nascosto]');
        expect(ripulito('/en/shop/checkout/confirmed/9f8e-uuid?session_id=cs_live_1')).toBe('/en/shop/checkout/confirmed/[nascosto]');
        expect(ripulito('/shop/checkout/asta/9f8e-uuid/conferma')).toBe('/shop/checkout/asta/[nascosto]/conferma');
    });

    it('toglie email, firme e numero d\'ordine dalla query', () => {
        expect(ripulito('/reset-password/abc?email=a%40b.it')).toBe('/reset-password/[nascosto]');
        expect(ripulito('/newsletter/disiscriviti/7?signature=abc&expires=1')).toBe('/newsletter/disiscriviti/7');
        expect(ripulito('/recesso?ordine=SDB-1')).toBe('/recesso');
    });

    it('conserva campagne e filtri', () => {
        expect(ripulito('/shop?utm_source=ig&gclid=G1&token=x&categoria=maglie')).toBe('/shop?utm_source=ig&gclid=G1&categoria=maglie');
        expect(ripulito('/news/una-notizia')).toBe('/news/una-notizia');
    });
});

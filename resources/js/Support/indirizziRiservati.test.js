import { describe, expect, it } from 'vitest';
import { eIndirizzoRiservato, indirizzoPerLeStatistiche, ripulisciIndirizzo } from './indirizziRiservati.js';

describe('indirizzi riservati', () => {
    it('alle statistiche il link dell\'ordine arriva senza token', () => {
        expect(indirizzoPerLeStatistiche('https://sito.test/shop/checkout/conferma/9f8e-uuid?token=PAYPAL&PayerID=X')).toBe(
            'https://sito.test/shop/checkout/conferma/[nascosto]',
        );
        expect(indirizzoPerLeStatistiche('https://sito.test/en/shop/order/SDB-2026-0001')).toBe(
            'https://sito.test/en/shop/order/[nascosto]',
        );
    });

    it('toglie email e firme da reset della password, disiscrizione e recesso', () => {
        expect(indirizzoPerLeStatistiche('https://sito.test/reset-password/abc?email=a%40b.it')).toBe(
            'https://sito.test/reset-password/[nascosto]',
        );
        expect(indirizzoPerLeStatistiche('https://sito.test/newsletter/disiscriviti/12?expires=1&signature=f00')).toBe(
            'https://sito.test/newsletter/disiscriviti/[nascosto]',
        );
        expect(indirizzoPerLeStatistiche('https://sito.test/recesso?ordine=SDB-1&token=abc')).toBe('https://sito.test/recesso');
        expect(indirizzoPerLeStatistiche('https://sito.test/recesso/ricevuta/7?signature=f00')).toBe(
            'https://sito.test/recesso/ricevuta/[nascosto]',
        );
    });

    it('tiene le campagne e i filtri delle pagine pubbliche', () => {
        expect(indirizzoPerLeStatistiche('https://sito.test/news?categoria=a1&page=2&utm_source=fb&fbclid=xyz#top')).toBe(
            'https://sito.test/news?categoria=a1&page=2&utm_source=fb',
        );
    });

    it('per la diagnostica toglie tutta la query', () => {
        expect(ripulisciIndirizzo('/shop/checkout/asta/uuid-1/annullato?x=1')).toBe('/shop/checkout/asta/[nascosto]/annullato');
        expect(ripulisciIndirizzo('/news/una-notizia')).toBe('/news/una-notizia');
    });

    it('riconosce le pagine su cui il pixel non deve partire', () => {
        expect(eIndirizzoRiservato('https://sito.test/shop/checkout/conferma/9f8e')).toBe(true);
        expect(eIndirizzoRiservato('https://sito.test/recesso?ordine=SDB-1&token=abc')).toBe(true);
        expect(eIndirizzoRiservato('https://sito.test/verify-email/12/abc?expires=1&signature=f')).toBe(true);
        expect(eIndirizzoRiservato('https://sito.test/shop/prodotto/maglia?fbclid=xyz&utm_source=fb')).toBe(false);
        expect(eIndirizzoRiservato('https://sito.test/shop/aste')).toBe(false);
    });
});

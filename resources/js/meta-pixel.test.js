import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Il comportamento che vale la pena bloccare è la deduplica di `Purchase`: la
 * pagina di conferma si ricarica da sola finché il webhook del pagamento non
 * arriva, e senza il blocco lo stesso ordine verrebbe contato una decina di
 * volte. Nessuno se ne accorgerebbe guardando il sito — solo il ritorno delle
 * campagne risulterebbe il triplo di quello vero.
 */
async function freshModule() {
    vi.resetModules();
    document.head.innerHTML = '';
    delete window.fbq;
    delete window._fbq;
    sessionStorage.clear();

    return import('./meta-pixel.js');
}

function calls() {
    return window.fbq?.queue ? [...window.fbq.queue].map((args) => [...args]) : [];
}

function pixelScripts() {
    return [...document.head.querySelectorAll('script')]
        .filter((script) => script.src.includes('connect.facebook.net'));
}

describe('meta pixel', () => {
    beforeEach(() => {
        document.title = 'Pagina di prova';
    });

    it('senza ID non carica niente', async () => {
        const { initMetaPixel, trackPageView } = await freshModule();

        initMetaPixel(null);
        trackPageView();

        expect(window.fbq).toBeUndefined();
        expect(pixelScripts()).toHaveLength(0);
    });

    it('si carica subito quando il consenso non è richiesto', async () => {
        const { initMetaPixel } = await freshModule();

        initMetaPixel('2048882385693445');

        expect(pixelScripts()).toHaveLength(1);
        expect(calls()[0]).toEqual(['set', 'autoConfig', false, '2048882385693445']);
        expect(calls()[1]).toEqual(['init', '2048882385693445']);
        expect(calls()[2]).toEqual(['track', 'PageView', {}, { eventID: expect.any(String) }]);
    });

    it('sulle pagine con il token dell\'ordine non manda niente, nemmeno l\'acquisto', async () => {
        // Lo script di Meta allega da sé l'indirizzo della pagina: l'acquisto
        // arriva a Meta dal server, senza token.
        const { initMetaPixel, trackPageView, trackPurchase } = await freshModule();

        window.history.pushState({}, '', '/shop/checkout/conferma/9f8e-uuid');
        initMetaPixel('2048882385693445');
        trackPageView();
        trackPurchase({ orderNumber: 'SDB-2026-0009', value: 10 });

        expect(calls().filter((call) => call[0] === 'track')).toHaveLength(0);

        window.history.pushState({}, '', '/shop?fbclid=xyz');
        trackPageView();
        expect(calls().filter((call) => call[1] === 'PageView')).toHaveLength(1);
        window.history.pushState({}, '', '/');
    });

    it('spegne l\'advanced matching automatico prima di init', async () => {
        // Senza, lo script di Meta legge da solo i campi dei moduli (l'email
        // del checkout): deve arrivare prima di `init`, o non vale.
        const { initMetaPixel } = await freshModule();

        initMetaPixel('2048882385693445');

        const chiamate = calls();
        const autoConfig = chiamate.findIndex((c) => c[0] === 'set' && c[1] === 'autoConfig');
        const init = chiamate.findIndex((c) => c[0] === 'init');

        expect(autoConfig).toBeGreaterThanOrEqual(0);
        expect(chiamate[autoConfig]).toEqual(['set', 'autoConfig', false, '2048882385693445']);
        expect(autoConfig).toBeLessThan(init);
    });

    it('dopo la revoca non manda più eventi, e lo dice allo script', async () => {
        const { initMetaPixel, updateMarketingConsent, trackPageView, trackAddToCart } = await freshModule();

        initMetaPixel('2048882385693445', { needsConsent: true, hasConsent: true });
        document.cookie = '_fbp=fb.1.123.456; path=/';

        updateMarketingConsent(false);
        const primaDellaRevoca = calls().length;

        trackPageView();
        trackAddToCart({ id: 1, name: 'Maglia', value: 50 });

        expect(calls().slice(primaDellaRevoca - 1)).toEqual([['consent', 'revoke']]);
        expect(document.cookie).not.toContain('_fbp=');

        updateMarketingConsent(true);
        trackPageView();

        expect(calls().slice(-2)).toEqual([['consent', 'grant'], ['track', 'PageView', {}, { eventID: expect.any(String) }]]);
    });

    it('con il consenso richiesto aspetta il consenso', async () => {
        const { initMetaPixel, updateMarketingConsent } = await freshModule();

        initMetaPixel('2048882385693445', { needsConsent: true, hasConsent: false });
        expect(pixelScripts()).toHaveLength(0);

        updateMarketingConsent(true);
        expect(pixelScripts()).toHaveLength(1);
    });

    it('invia gli eventi del funnel con valore e valuta', async () => {
        const { initMetaPixel, trackViewContent, trackAddToCart, trackInitiateCheckout } = await freshModule();

        initMetaPixel('2048882385693445');
        trackViewContent({ id: 12, name: 'Maglia gara', value: 79.9 });
        trackAddToCart({ id: 12, name: 'Maglia gara', value: 159.8, quantity: 2 });
        trackInitiateCheckout({ value: 159.8, numItems: 2 });

        const events = calls().filter((call) => call[0] === 'track');

        expect(events[1]).toEqual(['track', 'ViewContent', expect.objectContaining({
            content_ids: ['12'], value: 79.9, currency: 'EUR',
        }), { eventID: expect.any(String) }]);
        expect(events[2][2].contents).toEqual([{ id: '12', quantity: 2 }]);
        expect(events[3][2]).toEqual(expect.objectContaining({ value: 159.8, num_items: 2 }));
    });

    it('conta un ordine una volta sola anche se la pagina si ricarica', async () => {
        const { initMetaPixel, trackPurchase } = await freshModule();

        initMetaPixel('2048882385693445');

        const ordine = {
            orderNumber: 'SDB-2026-0001',
            value: 159.8,
            items: [{ id: 12, quantity: 2 }],
        };

        trackPurchase(ordine);
        trackPurchase(ordine);
        trackPurchase(ordine);

        const purchases = calls().filter((call) => call[1] === 'Purchase');

        expect(purchases).toHaveLength(1);
        expect(purchases[0][2]).toEqual(expect.objectContaining({
            value: 159.8,
            num_items: 2,
            content_ids: ['12'],
        }));
    });

    it('ordini diversi restano conversioni diverse', async () => {
        const { initMetaPixel, trackPurchase } = await freshModule();

        initMetaPixel('2048882385693445');
        trackPurchase({ orderNumber: 'SDB-2026-0001', value: 10 });
        trackPurchase({ orderNumber: 'SDB-2026-0002', value: 20 });

        expect(calls().filter((call) => call[1] === 'Purchase')).toHaveLength(2);
    });

    it('senza numero d_ordine non inventa una conversione', async () => {
        const { initMetaPixel, trackPurchase } = await freshModule();

        initMetaPixel('2048882385693445');
        trackPurchase({ orderNumber: null, value: 10 });

        expect(calls().filter((call) => call[1] === 'Purchase')).toHaveLength(0);
    });

    it('un Purchase non partito per mancanza di consenso non blocca quello successivo', async () => {
        const { initMetaPixel, updateMarketingConsent, trackPurchase } = await freshModule();

        initMetaPixel('2048882385693445', { needsConsent: true, hasConsent: false });
        const ordine = { orderNumber: 'SDB-2026-0003', value: 30 };

        trackPurchase(ordine);
        expect(sessionStorage.getItem('meta-pixel-purchase-SDB-2026-0003')).toBeNull();

        updateMarketingConsent(true);
        trackPurchase(ordine);

        expect(calls().filter((call) => call[1] === 'Purchase')).toHaveLength(1);
        expect(sessionStorage.getItem('meta-pixel-purchase-SDB-2026-0003')).toBe('1');
    });

    it('ogni evento ha un eventID suo', async () => {
        const { initMetaPixel, trackPageView, trackAddToCart } = await freshModule();

        initMetaPixel('2048882385693445');
        trackPageView();
        trackAddToCart({ id: 1, name: 'Maglia', value: 50 });

        const id = calls().filter((call) => call[0] === 'track').map((call) => call[3]?.eventID);

        expect(id).toHaveLength(3);
        id.forEach((valore) => expect(valore).toMatch(/\S{8,}/));
        expect(new Set(id).size).toBe(3);
    });

    it('l\'eventID del Purchase viene dal numero d\'ordine, come sul server', async () => {
        const { initMetaPixel, trackPurchase } = await freshModule();

        initMetaPixel('2048882385693445');
        trackPurchase({ orderNumber: 'SDB-2026-0007', value: 10 });

        const acquisto = calls().find((call) => call[1] === 'Purchase');
        expect(acquisto[3]).toEqual({ eventID: 'purchase-SDB-2026-0007' });
    });
});

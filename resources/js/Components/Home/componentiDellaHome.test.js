import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import { inertiaFinto, opzioniGlobali, pagina, violazioniAxe } from '@/testing/paginaDiProva.js';
import { salvaIlConsenso } from '@/consenso.js';
import StrisciaSponsor from './StrisciaSponsor.vue';
import EventiInHome from './EventiInHome.vue';
import PopupMatchDay from './PopupMatchDay.vue';
import BannerPromozionale from './BannerPromozionale.vue';

vi.mock('@inertiajs/vue3', () => inertiaFinto());

const VERSIONE = '2026-09-22';

const sponsor = (n) => Array.from({ length: n }, (_, i) => ({
    id: i + 1,
    name: `Sponsor ${i + 1}`,
    website_url: `https://sponsor${i + 1}.example`,
    logo_url: `/logo-${i + 1}.png`,
}));

const monta = (componente, props) => mount(componente, { props, global: opzioniGlobali(), attachTo: document.body });

describe('StrisciaSponsor', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('scorre con una seconda copia fuori dal Tab e dagli screen reader', async () => {
        const striscia = monta(StrisciaSponsor, { sponsor: sponsor(8) });

        const copie = striscia.findAll('li[aria-hidden="true"]');
        expect(copie).toHaveLength(8);
        copie.forEach((voce) => {
            expect(voce.find('a').attributes('tabindex')).toBe('-1');
        });
        // Anche la copia porta il nome: aria-hidden la toglie agli screen
        // reader, ma per i motori un logo con alt vuoto e' un logo muto.
        expect(copie.map((voce) => voce.find('img').attributes('alt'))).toEqual(sponsor(8).map((s) => s.name));
        expect(striscia.find('li:not([aria-hidden]) img').attributes('alt')).toBe('Sponsor 1');
        expect(striscia.find('li:not([aria-hidden]) a').attributes('rel')).toContain('sponsored');
        expect(await violazioniAxe(striscia.element)).toEqual([]);
    });

    it('il logo usa il testo alternativo scritto dalla redazione, altrimenti il nome', () => {
        const elenco = sponsor(2);
        elenco[0].logo_alt = 'Estra, energia per lo sport';
        const fermi = monta(StrisciaSponsor, { sponsor: elenco });

        expect(fermi.findAll('img').map((img) => img.attributes('alt'))).toEqual(['Estra, energia per lo sport', 'Sponsor 2']);
    });

    it('in pausa mostra tutti i loghi fermi, una volta sola', async () => {
        const striscia = monta(StrisciaSponsor, { sponsor: sponsor(8), fermo: true });

        expect(striscia.find('.striscia').exists()).toBe(false);
        expect(striscia.findAll('img')).toHaveLength(8);
        expect(striscia.find('button').text()).toBe('Riprendi le animazioni');

        await striscia.find('button').trigger('click');
        expect(striscia.emitted('alterna')).toHaveLength(1);
    });

    it('con pochi sponsor non scorre e non offre la pausa; senza sponsor sparisce', () => {
        const pochi = monta(StrisciaSponsor, { sponsor: sponsor(3) });
        expect(pochi.find('.striscia').exists()).toBe(false);
        expect(pochi.find('button').exists()).toBe(false);

        expect(monta(StrisciaSponsor, { sponsor: [] }).find('section').exists()).toBe(false);
    });
});

describe('EventiInHome', () => {
    it('senza eventi la sezione non c\'è', () => {
        expect(monta(EventiInHome, { eventi: [] }).find('section').exists()).toBe(false);
    });

    it('mostra data, titolo e un link che dice a quale evento porta', async () => {
        const eventi = monta(EventiInHome, {
            eventi: [{
                id: 1,
                titolo: 'Presentazione della squadra',
                descrizione: 'Squadra e tifosi insieme.',
                luogo: 'Palazzetto',
                inizia_il: '2026-10-10T18:30:00+02:00',
                finisce_il: null,
                link: 'https://biglietti.example/evento',
                immagine: '',
            }],
        });

        expect(eventi.find('time').attributes('datetime')).toBe('2026-10-10T18:30:00+02:00');
        expect(eventi.find('[aria-hidden="true"] .text-2xl').text()).toBe('10');
        const link = eventi.find('a[href="https://biglietti.example/evento"]');
        expect(link.text()).toContain('Presentazione della squadra');
        expect(await violazioniAxe(eventi.element)).toEqual([]);
        document.body.innerHTML = '';
    });
});

describe('PopupMatchDay', () => {
    const popup = { titolo: 'Oggi si gioca!', testo: 'Vieni al palazzetto.', pulsante: 'Acquista i biglietti', url: '' };

    beforeEach(() => {
        vi.useFakeTimers();
        localStorage.clear();
        sessionStorage.clear();
        pagina.props.consensoCookie = { versione: VERSIONE };
        HTMLDialogElement.prototype.showModal ??= function showModal() { this.open = true; };
        HTMLDialogElement.prototype.close ??= function close() { this.open = false; };
    });

    afterEach(() => {
        vi.useRealTimers();
        document.body.innerHTML = '';
    });

    it('aspetta la risposta al banner dei cookie, poi si apre una volta sola', async () => {
        const finestra = monta(PopupMatchDay, { popup });

        vi.advanceTimersByTime(5000);
        await nextTick();
        expect(finestra.find('dialog').element.open).toBe(false);

        salvaIlConsenso({ statistiche: false, marketing: false, versione: VERSIONE });
        vi.advanceTimersByTime(1000);
        await nextTick();
        await nextTick();
        expect(finestra.find('dialog').element.open).toBe(true);
        // Senza indirizzo dalla redazione porta alla Biglietteria.
        expect(finestra.find('a').attributes('href')).toBe('/ticketing.page/biglietteria');
        // axe usa setTimeout: con i timer finti non finirebbe mai.
        vi.useRealTimers();
        expect(await violazioniAxe(finestra.element)).toEqual([]);
        vi.useFakeTimers();

        finestra.unmount();
        const seconda = monta(PopupMatchDay, { popup });
        vi.advanceTimersByTime(5000);
        await nextTick();
        expect(seconda.find('dialog').element.open).toBe(false);
    });

    it('senza biglietti da vendere porta alla diretta, con un ricordo suo', async () => {
        salvaIlConsenso({ statistiche: false, marketing: false, versione: VERSIONE });
        // Visto il pop-up dei biglietti al mattino, quello della diretta arriva lo stesso.
        sessionStorage.setItem('match-day-popup-visto', new Date().toLocaleDateString('sv'));
        const finestra = monta(PopupMatchDay, { popup: null, diretta: true });

        vi.advanceTimersByTime(2000);
        await nextTick();
        await nextTick();

        expect(finestra.find('dialog').element.open).toBe(true);
        expect(finestra.find('a').exists()).toBe(false);
        await finestra.find('[data-popup-diretta]').trigger('click');
        expect(finestra.emitted('guarda')).toHaveLength(1);
        expect(finestra.find('dialog').element.open).toBe(false);
        vi.useRealTimers();
        expect(await violazioniAxe(finestra.element)).toEqual([]);
    });

    it('con il consenso già dato si apre da solo e porta al link della redazione', async () => {
        salvaIlConsenso({ statistiche: false, marketing: false, versione: VERSIONE });
        const finestra = monta(PopupMatchDay, { popup: { ...popup, url: 'https://www.vivaticket.com/partita' } });

        vi.advanceTimersByTime(2000);
        await nextTick();
        await nextTick();

        expect(finestra.find('dialog').element.open).toBe(true);
        const link = finestra.find('a');
        expect(link.attributes('href')).toBe('https://www.vivaticket.com/partita');
        expect(link.attributes('target')).toBe('_blank');
    });
});

describe('BannerPromozionale', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('senza banner la sezione non c\'è', () => {
        expect(monta(BannerPromozionale, { banner: null }).find('section').exists()).toBe(false);
    });

    it('il link esterno si apre in una nuova scheda, è sponsorizzato e lo dice', async () => {
        const banner = monta(BannerPromozionale, {
            banner: { immagine: '/guida.jpg', url: 'https://www.dallarivolley.com/guida', alt: 'Guida al Volley 2027' },
        });

        const link = banner.find('a');
        expect(link.attributes('href')).toBe('https://www.dallarivolley.com/guida');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.attributes('rel')).toContain('sponsored');
        expect(link.find('img').attributes('alt')).toBe('Guida al Volley 2027');
        expect(link.find('.sr-only').text()).toBe('(si apre in una nuova scheda)');
        expect(await violazioniAxe(banner.element)).toEqual([]);
    });

    it('senza link resta la sola immagine', () => {
        const banner = monta(BannerPromozionale, { banner: { immagine: '/guida.jpg', url: null, alt: 'Guida' } });

        expect(banner.find('a').exists()).toBe(false);
        expect(banner.find('img').attributes('alt')).toBe('Guida');
    });
});

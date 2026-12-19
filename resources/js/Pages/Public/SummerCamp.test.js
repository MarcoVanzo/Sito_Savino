import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { opzioniGlobali } from '@/testing/paginaDiProva.js';

vi.mock('@inertiajs/vue3', async () => (await import('@/testing/paginaDiProva.js')).inertiaFinto());

const { default: SummerCamp } = await import('./SummerCamp.vue');

const monta = (page) => mount(SummerCamp, { props: { page }, global: opzioniGlobali() });

describe('riquadro accanto alla descrizione del Summer Camp', () => {
    let page;

    beforeEach(() => {
        page = { title: 'Summer Camp', content_data: { camp_badge_title: 'Summer Camp 2027', camp_badge_subtitle: 'Edizione speciale' } };
    });

    it('mostra la copertina caricata dal pannello al posto del pallone', () => {
        const wrapper = monta({ ...page, cover_url: 'https://esempio.test/copertina.jpg' });
        const immagine = wrapper.get('img[src="https://esempio.test/copertina.jpg"]');

        expect(immagine.attributes('alt')).toBe('Summer Camp 2027');
        expect(wrapper.text()).not.toContain('🏐');
        expect(wrapper.text()).not.toContain('Edizione speciale');
    });

    it('senza copertina resta il riquadro col pallone e il badge', () => {
        const wrapper = monta({ ...page, cover_url: null });

        expect(wrapper.text()).toContain('🏐');
        expect(wrapper.text()).toContain('Edizione speciale');
    });
});

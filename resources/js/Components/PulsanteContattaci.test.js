import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import PulsanteContattaci from './PulsanteContattaci.vue';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { locale: 'it' } }),
}));

/**
 * "Contattaci" era un mailto nudo: senza programma di posta il clic non
 * faceva niente. Ora apre un riquadro con i recapiti scritti per esteso.
 */
describe('PulsanteContattaci', () => {
    it('al clic mostra email e telefono, con Esc si richiude', async () => {
        const pulsante = mount(PulsanteContattaci, {
            props: { etichetta: 'Contattaci', email: 'federico.latanza@savinodelbenevolley.it', telefono: '331 666 6683' },
        });

        const bottone = pulsante.find('button');
        expect(bottone.attributes('aria-expanded')).toBe('false');

        await bottone.trigger('click');
        expect(bottone.attributes('aria-expanded')).toBe('true');

        const link = pulsante.findAll('a');
        expect(link.map(a => a.attributes('href'))).toEqual([
            'mailto:federico.latanza@savinodelbenevolley.it',
            'tel:3316666683',
        ]);
        expect(pulsante.text()).toContain('federico.latanza@savinodelbenevolley.it');
        expect(pulsante.text()).toContain('331 666 6683');

        await bottone.trigger('keydown', { key: 'Escape' });
        expect(bottone.attributes('aria-expanded')).toBe('false');
    });

    it('senza recapiti validi non c\'è pulsante', () => {
        const pulsante = mount(PulsanteContattaci, {
            props: { etichetta: 'Contattaci', email: 'scriveteci', telefono: '' },
        });

        expect(pulsante.find('button').exists()).toBe(false);
    });
});

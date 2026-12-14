import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import GalleriaAScorrimento from './GalleriaAScorrimento.vue';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { locale: 'it' } }),
}));

/**
 * La striscia del Summer Camp non scorre da sola: si muove coi pulsanti, che
 * spostano la vista di poco meno di una larghezza. Senza foto non c'è.
 */
describe('GalleriaAScorrimento', () => {
    it('senza foto non disegna nulla', () => {
        const galleria = mount(GalleriaAScorrimento, { props: { images: [] } });

        expect(galleria.find('section').exists()).toBe(false);
    });

    it('mostra le foto e scorre coi pulsanti', async () => {
        const galleria = mount(GalleriaAScorrimento, {
            props: { images: [{ url: '/a.jpg', name: 'Allenamento' }, { url: '/b.jpg', name: 'Piscina' }] },
        });

        const immagini = galleria.findAll('img');
        expect(immagini).toHaveLength(2);
        expect(immagini[0].attributes('alt')).toBe('Allenamento');

        const striscia = galleria.find('[role="region"]');
        expect(striscia.attributes('tabindex')).toBe('0');

        const scrollBy = vi.fn();
        striscia.element.scrollBy = scrollBy;
        Object.defineProperty(striscia.element, 'clientWidth', { value: 1000 });

        await galleria.find('button[aria-label="Foto successive"]').trigger('click');
        await galleria.find('button[aria-label="Foto precedenti"]').trigger('click');

        expect(scrollBy).toHaveBeenNthCalledWith(1, { left: 800, behavior: 'smooth' });
        expect(scrollBy).toHaveBeenNthCalledWith(2, { left: -800, behavior: 'smooth' });
    });
});

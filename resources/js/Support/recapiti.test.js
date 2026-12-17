import { describe, expect, it } from 'vitest'
import { indirizzoDiPosta, numeroDiTelefono } from './recapiti.js'

describe('indirizzoDiPosta', () => {
    it('accetta un indirizzo, anche scritto con mailto: davanti', () => {
        expect(indirizzoDiPosta(' federico.latanza@savinodelbenevolley.it ')).toBe('federico.latanza@savinodelbenevolley.it')
        expect(indirizzoDiPosta('mailto:info@savinodelbenevolley.it')).toBe('info@savinodelbenevolley.it')
    })

    it('rifiuta frasi, link e valori vuoti', () => {
        expect(indirizzoDiPosta('Per info: info@savinodelbenevolley.it')).toBeNull()
        expect(indirizzoDiPosta('https://www.experiencecamp.it/')).toBeNull()
        expect(indirizzoDiPosta(null)).toBeNull()
    })
})

describe('numeroDiTelefono', () => {
    it('tiene il numero com\'è scritto e ne fa un tel: con le sole cifre', () => {
        expect(numeroDiTelefono('331 666 6683')).toEqual({ testo: '331 666 6683', href: 'tel:3316666683' })
        expect(numeroDiTelefono('+39 055/721503')).toEqual({ testo: '+39 055/721503', href: 'tel:+39055721503' })
    })

    it('rifiuta testo, numeri troppo corti e valori vuoti', () => {
        expect(numeroDiTelefono('chiamare in segreteria')).toBeNull()
        expect(numeroDiTelefono('123')).toBeNull()
        expect(numeroDiTelefono('')).toBeNull()
        expect(numeroDiTelefono(undefined)).toBeNull()
    })
})

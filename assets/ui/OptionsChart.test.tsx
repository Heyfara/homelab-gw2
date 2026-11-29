import { fireEvent, render, screen, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { boneChipOptions, longBoneOptions } from '../test-fixtures'
import { niceTicks, OptionsChart, tooltipLeft } from './OptionsChart'

describe('OptionsChart', () => {
  it('compare chaque option à « vendre », valeurs écrites en clair', () => {
    render(<OptionsChart comparison={longBoneOptions()} />)

    const chart = screen.getByRole('figure', { name: /Comparaison des options/ })
    expect(chart.getAttribute('aria-label')).toBe(
      'Comparaison des options avec « vendre » (13 or 67 a 9 c). Promouvoir : médiane 22 or 7 a 37 c, de 18 or 84 a 45 c à 25 or 16 a 25 c.',
    )
    expect(screen.getByText(/^Vendre/).textContent).toBe('Vendre 13 or 67 a 9 c')
    const row = within(chart).getByRole('group', { name: /Promouvoir/ })
    expect(row.textContent).toContain('recommandé')
    expect(within(row).getByTestId('median').textContent).toBe('22 or 7 a 37 c')
    expect(within(row).getByTestId('vs-sell').textContent).toBe('+8 or 40 a 28 c vs vendre')
  })

  it('borne l’infobulle au graphique pour qu’elle ne déborde pas', () => {
    expect(tooltipLeft('95.00%')).toBe('clamp(0px, calc(95.00% - 14rem / 2), calc(100% - min(14rem, 100%)))')
  })

  it('détaille la fourchette au survol ou au clavier', () => {
    render(<OptionsChart comparison={longBoneOptions()} />)

    const row = screen.getByRole('group', { name: /Promouvoir/ })
    expect(screen.queryByRole('tooltip')).toBeNull()
    fireEvent.focus(row)
    const tooltip = screen.getByRole('tooltip')
    expect(tooltip.textContent).toBe('8 fois sur 1018 or 84 a 45 c à 25 or 16 a 25 cmédiane 22 or 7 a 37 c')
    fireEvent.blur(row)
    expect(screen.queryByRole('tooltip')).toBeNull()
  })

  it('légende et graduations rondes', () => {
    render(<OptionsChart comparison={longBoneOptions()} />)

    expect(screen.getByText('8 fois sur 10')).toBeTruthy()
    expect(screen.getByText('médiane')).toBeTruthy()
    expect(screen.getByText('moins que vendre')).toBeTruthy()
    expect(screen.getAllByTestId('tick').map((t) => t.textContent)).toEqual(['14 or', '16 or', '18 or', '20 or', '22 or', '24 or'])
  })

  it('petit écart : seulement les unités utiles', () => {
    render(<OptionsChart comparison={boneChipOptions} />)

    const row = screen.getByRole('group', { name: /Enchaîner/ })
    expect(within(row).getByTestId('vs-sell').textContent).toBe('+4 a 10 c vs vendre')
  })

  it('niceTicks : pas de 1, 2 ou 5 × 10ⁿ', () => {
    expect(niceTicks(130_000, 260_000)).toEqual([140_000, 160_000, 180_000, 200_000, 220_000, 240_000, 260_000])
    expect(niceTicks(-120, 400)).toEqual([-100, 0, 100, 200, 300, 400])
  })
})

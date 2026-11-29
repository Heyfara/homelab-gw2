import { render } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { Coins } from './Coins'

describe('Coins', () => {
  it('une pièce par unité, unités lisibles par les lecteurs d’écran', () => {
    const { container } = render(<Coins value={84028} signed />)

    expect(container.textContent).toBe('+8 or 40 a 28 c')
    expect([...container.querySelectorAll('img')].map((i) => i.getAttribute('src'))).toEqual([
      expect.stringContaining('gold'),
      expect.stringContaining('silver'),
      expect.stringContaining('copper'),
    ])
  })

  it('négatif, zéro, unités nulles omises', () => {
    expect(render(<Coins value={-250} signed />).container.textContent).toBe('−2 a 50 c')
    expect(render(<Coins value={0} />).container.textContent).toBe('0 c')
    expect(render(<Coins value={1_230_000} />).container.textContent).toBe('123 or')
  })
})

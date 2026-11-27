import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { Quantity } from './Quantity'

describe('Quantity', () => {
  it('détaille compte et guilde au survol', () => {
    render(<Quantity total={650} sources={{ materials: 500, bank: 100, characters: 2, delivery: 8, guild: 40 }} />)

    const total = screen.getByText('650')
    expect(screen.getByRole('tooltip').textContent).toBe('Compte = 610 · Guilde = 40')
    expect(total.closest('[aria-describedby]')?.getAttribute('aria-describedby')).toBe(screen.getByRole('tooltip').id)
  })

  it('juste le nombre sans coffre de guilde', () => {
    render(<Quantity total={1610} sources={{ materials: 1610 }} />)

    expect(screen.getByText('1 610')).toBeTruthy()
    expect(screen.queryByRole('tooltip')).toBeNull()
  })
})

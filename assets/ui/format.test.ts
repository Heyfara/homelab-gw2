import { describe, expect, it } from 'vitest'
import { formatCoins } from './format'

describe('formatCoins', () => {
  it('affiche or, argent et cuivre comme en jeu', () => {
    expect(formatCoins(5)).toBe('5 c')
    expect(formatCoins(130)).toBe('1 a 30 c')
    expect(formatCoins(10000)).toBe('1 or')
    expect(formatCoins(1234567)).toBe('123 or 45 a 67 c')
    expect(formatCoins(10005)).toBe('1 or 5 c')
    expect(formatCoins(0)).toBe('0 c')
  })

  it('garde le signe d’une perte', () => {
    expect(formatCoins(-250)).toBe('−2 a 50 c')
  })
})

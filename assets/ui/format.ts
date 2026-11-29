const integer = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 })
const decimal = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 })

export const formatInt = (n: number) => integer.format(n)
export const formatDecimal = (n: number) => decimal.format(n)

export const CATEGORY_LABELS = {
  common: 'Matériaux de base',
  refined: 'Matériaux raffinés',
  fine: 'Matériaux fins',
} as const

/** « 112 mesures de cette recette », « 138 mesures du groupe », « aucune mesure ». */
export function measuresLabel(source: string, measures: number, long = false): string {
  if (source === 'none' || measures === 0) return 'aucune mesure'
  const n = `${formatInt(measures)} mesure${measures > 1 ? 's' : ''}`
  if (source === 'recipe') return long ? `${n} de cette recette` : n
  return `${n} du groupe`
}

export type CoinUnit = 'gold' | 'silver' | 'copper'
export const COIN_LABELS: Record<CoinUnit, string> = { gold: 'or', silver: 'a', copper: 'c' }

/** Cuivres → or, argent, cuivre non nuls (1 a = 100 c, 1 or = 100 a) ; 0 → « 0 c ». */
export function coinParts(copper: number): { negative: boolean; parts: { unit: CoinUnit; amount: string }[] } {
  let rest = Math.abs(Math.round(copper))
  const gold = Math.floor(rest / 10000)
  rest -= gold * 10000
  const silver = Math.floor(rest / 100)
  const parts = (
    [
      ['gold', gold],
      ['silver', silver],
      ['copper', rest % 100],
    ] as const
  )
    .filter(([, n]) => n > 0)
    .map(([unit, n]) => ({ unit, amount: integer.format(n) }))
  return { negative: copper < 0 && parts.length > 0, parts: parts.length ? parts : [{ unit: 'copper', amount: '0' }] }
}

/** Cuivres → « 123 or 45 a 67 c », comme en jeu. Pour les textes (aria-label…) ; à l'écran : <Coins>. */
export function formatCoins(copper: number): string {
  const { negative, parts } = coinParts(copper)
  return (negative ? '−' : '') + parts.map((p) => `${p.amount} ${COIN_LABELS[p.unit]}`).join(' ')
}

/** Gain signé : « +8 or 40 a », « −2 a 50 c », « 0 c ». */
export const formatGain = (copper: number) => (copper > 0 ? '+' : '') + formatCoins(copper)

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

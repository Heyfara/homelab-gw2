import type { Option, OptionsComparison, ValueRange } from '../http/types'
import { formatInt } from './format'

export function optionTitle(option: Option, comparison: OptionsComparison): string {
  const [first, second] = option.recipes
  switch (option.kind) {
    case 'sell':
      return `Vendre les ${formatInt(comparison.quantity)} ${comparison.material.name}`
    case 'promote':
      return first ? `Promouvoir en ${first.output.name}` : 'Promouvoir'
    case 'chain':
      return first && second ? `Enchaîner → ${first.output.name} → ${second.output.name}` : 'Enchaîner'
  }
}

export const optionShortTitle = (option: Option) =>
  option.kind === 'sell' ? 'Vendre' : option.kind === 'promote' ? 'Promouvoir' : 'Enchaîner'

/**
 * Ce que l'option demande et donne, ex. « 25 promotions · utilise 6 250 ·
 * donne ~1 150 ». Une promotion = un passage à la Forge mystique. null pour
 * « vendre ».
 */
export function optionSummary(o: {
  kind: Option['kind']
  promotions: number
  secondPromotions: ValueRange | null
  inputUsed: number
  outputQuantity: number | null
}): string | null {
  if (o.kind === 'sell' || o.promotions < 1) return null
  const second = o.secondPromotions
  const promotions =
    o.kind === 'chain' && second
      ? `${formatInt(o.promotions)} puis ${second.p10 === second.p90 ? formatInt(second.median) : `${formatInt(second.p10)} à ${formatInt(second.p90)}`} promotions`
      : `${formatInt(o.promotions)} promotion${o.promotions > 1 ? 's' : ''}`
  const output = o.outputQuantity === null ? '' : ` · donne ~${formatInt(o.outputQuantity)}`

  return `${promotions} · utilise ${formatInt(o.inputUsed)}${output}`
}

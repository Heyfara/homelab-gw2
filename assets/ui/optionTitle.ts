import type { Option, OptionsComparison } from '../http/types'
import { formatInt } from './format'

export function optionTitle(option: Option, comparison: OptionsComparison): string {
  const [first, second] = option.recipes
  switch (option.kind) {
    case 'sell':
      return `Vendre les ${formatInt(comparison.quantity)} ${comparison.material.name}`
    case 'promote':
      return first ? `Promouvoir ${option.promotions || ''} fois → ${first.output.name}`.replace('  ', ' ') : 'Promouvoir'
    case 'chain':
      return first && second ? `Enchaîner → ${first.output.name} → ${second.output.name}` : 'Enchaîner'
  }
}

export const optionShortTitle = (option: Option) =>
  option.kind === 'sell' ? 'Vendre' : option.kind === 'promote' ? 'Promouvoir' : 'Enchaîner'

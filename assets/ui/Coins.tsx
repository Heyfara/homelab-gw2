import { Fragment } from 'react'
import copper from './coins/copper.png'
import gold from './coins/gold.png'
import silver from './coins/silver.png'
import { coinParts, COIN_LABELS } from './format'

const ICONS = { gold, silver, copper }

/**
 * Montant en pièces d'or, d'argent et de cuivre, comme en jeu. Les unités
 * restent lisibles par les lecteurs d'écran (« 8 or 40 a 28 c »).
 * signed : « + » devant un gain positif.
 */
export function Coins({ value, signed = false }: { value: number; signed?: boolean }) {
  const { negative, parts } = coinParts(value)

  return (
    <span className="whitespace-nowrap tabular-nums">
      {negative ? '−' : signed && value > 0 ? '+' : ''}
      {parts.map((p, i) => (
        <Fragment key={p.unit}>
          {i > 0 && ' '}
          {p.amount}
          <span className="sr-only"> {COIN_LABELS[p.unit]}</span>
          <img src={ICONS[p.unit]} alt="" aria-hidden="true" className="ml-0.5 inline-block size-[1em] align-[-0.15em]" />
        </Fragment>
      ))}
    </span>
  )
}

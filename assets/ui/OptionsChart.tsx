import { useState } from 'react'
import type { OptionsComparison } from '../http/types'
import { formatCoins } from './format'
import { optionShortTitle } from './optionTitle'
import { Coins } from './Coins'

/**
 * Fourchette de chaque option (p10 → p90, point = médiane) face à « vendre »
 * (trait vertical). Série unique : --color-yield, validée en clair et en sombre.
 */
export function OptionsChart({ comparison }: { comparison: OptionsComparison }) {
  const [hover, setHover] = useState<number | null>(null)
  const sell = comparison.options[0]!.value.median
  const rows = comparison.options.map((o, i) => ({ o, i })).filter(({ o }) => o.available && o.kind !== 'sell')
  if (rows.length === 0) return null

  const lo = Math.min(sell, ...rows.map(({ o }) => o.value.p10))
  const hi = Math.max(sell, ...rows.map(({ o }) => o.value.p90))
  const pad = Math.max(1, (hi - lo) * 0.06)
  const x = (v: number) => `${(((v - (lo - pad)) / (hi - lo + 2 * pad)) * 100).toFixed(2)}%`
  const summary = rows
    .map(({ o }) => `${optionShortTitle(o)} : médiane ${formatCoins(o.value.median)}, de ${formatCoins(o.value.p10)} à ${formatCoins(o.value.p90)}`)
    .join(' ; ')

  return (
    <div role="img" aria-label={`Comparaison des options avec « vendre » (${formatCoins(sell)}). ${summary}.`} className="grid grid-cols-[6.5rem_1fr] gap-x-3">
      {/* Colonne des libellés, puis zone de tracé avec le trait « vendre » */}
      <span />
      <div className="relative h-5">
        <span className="absolute -translate-x-1/2 text-xs whitespace-nowrap text-zinc-600 dark:text-slate-400" style={{ left: x(sell) }}>
          vendre <Coins value={sell} />
        </span>
      </div>
      {rows.map(({ o, i }) => (
        <div key={i} className="contents" onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
          <span className={`flex h-9 items-center text-sm ${i === comparison.recommended ? 'font-semibold text-zinc-900 dark:text-slate-100' : ''}`}>
            {optionShortTitle(o)}
          </span>
          <div className="relative flex h-9 items-center" onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
            <div className="absolute inset-y-0 w-px bg-zinc-500 dark:bg-slate-400" style={{ left: x(sell) }} />
            <div
              className="absolute h-2 rounded-full bg-(--color-yield) opacity-35"
              style={{ left: x(o.value.p10), width: `calc(${x(o.value.p90)} - ${x(o.value.p10)})`, minWidth: '4px' }}
            />
            <div
              className="absolute size-3 -translate-x-1/2 rounded-full bg-(--color-yield) ring-2 ring-white dark:ring-slate-900"
              style={{ left: x(o.value.median) }}
            />
            {hover === i && (
              <div
                className="absolute -top-5 z-20 -translate-x-1/2 rounded bg-zinc-900 px-2 py-1 text-xs whitespace-nowrap text-white shadow dark:bg-slate-100 dark:text-slate-900"
                style={{ left: x(o.value.median) }}
              >
                <Coins value={o.value.p10} /> · <strong><Coins value={o.value.median} /></strong> · <Coins value={o.value.p90} />
              </div>
            )}
          </div>
        </div>
      ))}
      <span />
      <div className="flex justify-between text-xs text-zinc-500 dark:text-slate-400">
        <span><Coins value={lo} /></span>
        <span><Coins value={hi} /></span>
      </div>
    </div>
  )
}

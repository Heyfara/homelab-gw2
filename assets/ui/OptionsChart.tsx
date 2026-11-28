import { useState } from 'react'
import type { Option, OptionsComparison } from '../http/types'
import { Coins } from './Coins'
import { formatCoins } from './format'
import { optionShortTitle } from './optionTitle'

/** Au plus 7 graduations, pas de 1, 2 ou 5 × 10ⁿ cuivres (donc des montants ronds en or). */
export function niceTicks(lo: number, hi: number): number[] {
  const range = Math.max(1, hi - lo)
  let magnitude = 10 ** (Math.floor(Math.log10(range)) - 1)
  let step = magnitude
  for (;;) {
    const found = [1, 2, 5].map((m) => m * magnitude).find((s) => range / s <= 7)
    if (found) {
      step = found
      break
    }
    magnitude *= 10
  }
  const ticks: number[] = []
  for (let t = Math.ceil(lo / step) * step; t <= hi; t += step) ticks.push(t)
  return ticks
}

// Libellés et valeurs autour de la zone de tracé ; sur mobile, la zone prend toute la largeur.
const ROW = 'grid grid-cols-[1fr_auto] items-center gap-x-4 sm:grid-cols-[8rem_1fr_10rem]'
const PLOT = 'relative col-span-2 sm:col-span-1 sm:col-start-2 sm:row-start-1'

/** Position d'un libellé : centré, mais calé à gauche ou à droite près des bords pour ne pas déborder. */
/** Infobulle de largeur fixe centrée sur le point, bornée à la zone du graphique. */
const TOOLTIP_WIDTH = '14rem'
export const tooltipLeft = (left: string) => `clamp(0px, calc(${left} - ${TOOLTIP_WIDTH} / 2), calc(100% - min(${TOOLTIP_WIDTH}, 100%)))`

const anchor = (pct: number) => (pct < 12 ? 'translate-x-0' : pct > 88 ? '-translate-x-full' : '-translate-x-1/2')

/**
 * Ce que rapporte chaque option (p10 → p90, point = médiane) face à « vendre »
 * (trait pointillé, zone grisée = rapporte moins). Série unique : --color-yield,
 * validée en clair et en sombre ; textes dans les encres du thème.
 */
export function OptionsChart({ comparison }: { comparison: OptionsComparison }) {
  const [active, setActive] = useState<number | null>(null)
  const sell = comparison.options[0]!.value.median
  const rows = comparison.options.map((o, i) => ({ o, i })).filter(({ o }) => o.available && o.kind !== 'sell')
  if (rows.length === 0) return null

  const lo = Math.min(sell, ...rows.map(({ o }) => o.value.p10))
  const hi = Math.max(sell, ...rows.map(({ o }) => o.value.p90))
  const pad = Math.max(1, (hi - lo) * 0.04)
  const [from, to] = [lo - pad, hi + pad]
  const pct = (v: number) => ((v - from) / (to - from)) * 100
  const x = (v: number) => `${pct(v).toFixed(2)}%`
  const ticks = niceTicks(from, to)
  const summary = rows
    .map(({ o }) => `${optionShortTitle(o)} : médiane ${formatCoins(o.value.median)}, de ${formatCoins(o.value.p10)} à ${formatCoins(o.value.p90)}`)
    .join(' ; ')

  // Fond commun à chaque ligne : zone « moins que vendre », grille, trait « vendre ».
  const backdrop = (
    <>
      <div className="absolute inset-y-0 left-0 bg-zinc-100 dark:bg-slate-800/70" style={{ width: x(sell) }} />
      {ticks.map((t) => (
        <div key={t} className="absolute inset-y-0 w-px bg-zinc-200 dark:bg-slate-800" style={{ left: x(t) }} />
      ))}
      <div className="absolute inset-y-0 border-l-2 border-dashed border-zinc-400 dark:border-slate-500" style={{ left: x(sell) }} />
    </>
  )

  const row = (o: Option, i: number) => {
    const recommended = i === comparison.recommended
    const show = () => setActive(i)
    const hide = () => setActive(null)
    return (
      <div
        key={i}
        role="group"
        aria-label={optionShortTitle(o)}
        tabIndex={0}
        onMouseEnter={show}
        onMouseLeave={hide}
        onFocus={show}
        onBlur={hide}
        className={`${ROW} rounded py-1 outline-none focus-visible:ring-2 focus-visible:ring-(--color-yield) sm:py-0`}
      >
        <span className="text-sm sm:col-start-1 sm:row-start-1">
          <span className={recommended ? 'font-semibold text-zinc-900 dark:text-slate-100' : ''}>{optionShortTitle(o)}</span>
          {recommended && <span className="block text-xs text-(--color-yield)">recommandé</span>}
        </span>
        <span className="text-right sm:col-start-3 sm:row-start-1">
          <span data-testid="median" className="block text-sm font-semibold text-zinc-900 dark:text-slate-100">
            <Coins value={o.value.median} />
          </span>
          <span data-testid="vs-sell" className="block text-xs text-zinc-500 dark:text-slate-400">
            <Coins value={o.value.median - sell} signed /> vs vendre
          </span>
        </span>
        <div className={`${PLOT} h-12`}>
          {backdrop}
          <div
            className="absolute top-1/2 h-2.5 -translate-y-1/2 rounded-full bg-(--color-yield)/35"
            style={{ left: x(o.value.p10), width: `calc(${x(o.value.p90)} - ${x(o.value.p10)})`, minWidth: '6px' }}
          />
          <div
            className="absolute top-1/2 size-4 -translate-x-1/2 -translate-y-1/2 rounded-full bg-(--color-yield) ring-2 ring-white dark:ring-slate-900"
            style={{ left: x(o.value.median) }}
          />
          {active === i && (
            <div
              role="tooltip"
              className="absolute bottom-full z-20 mb-1 w-56 max-w-full rounded bg-zinc-900 px-2 py-1 text-xs text-white shadow dark:bg-slate-100 dark:text-slate-900"
              style={{ left: tooltipLeft(x(o.value.median)) }}
            >
              <span className="block font-semibold">8 fois sur 10</span>
              <span className="block whitespace-nowrap">
                <Coins value={o.value.p10} /> à <Coins value={o.value.p90} />
              </span>
              <span className="block">
                médiane <strong><Coins value={o.value.median} /></strong>
              </span>
            </div>
          )}
        </div>
      </div>
    )
  }

  return (
    <figure aria-label={`Comparaison des options avec « vendre » (${formatCoins(sell)}). ${summary}.`} className="flex flex-col gap-1 sm:gap-0">
      <figcaption className="mb-2 font-semibold text-zinc-900 dark:text-slate-100">Ce que rapporte chaque option</figcaption>

      <div className={ROW}>
        <div className={`${PLOT} h-7`}>
          <span
            className={`absolute top-0 rounded-full bg-zinc-100 px-2 py-0.5 text-xs whitespace-nowrap text-zinc-700 ring-1 ring-zinc-300 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600 ${anchor(pct(sell))}`}
            style={{ left: x(sell) }}
          >
            Vendre <Coins value={sell} />
          </span>
        </div>
      </div>

      {rows.map(({ o, i }) => row(o, i))}

      <div className={ROW}>
        <div className={`${PLOT} h-5`}>
          {ticks.map((t) => (
            <span
              key={t}
              data-testid="tick"
              className={`absolute top-0.5 text-xs whitespace-nowrap text-zinc-500 dark:text-slate-400 ${anchor(pct(t))}`}
              style={{ left: x(t) }}
            >
              {t === 0 ? '0' : <Coins value={t} />}
            </span>
          ))}
        </div>
      </div>

      <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-zinc-600 dark:text-slate-400">
        <li className="flex items-center gap-1.5">
          <span aria-hidden="true" className="h-2.5 w-6 rounded-full bg-(--color-yield)/35" />8 fois sur 10
        </li>
        <li className="flex items-center gap-1.5">
          <span aria-hidden="true" className="size-3 rounded-full bg-(--color-yield)" />
          médiane
        </li>
        <li className="flex items-center gap-1.5">
          <span aria-hidden="true" className="h-3.5 border-l-2 border-dashed border-zinc-400 dark:border-slate-500" />
          vendre tout
        </li>
        <li className="flex items-center gap-1.5">
          <span aria-hidden="true" className="size-3 rounded-sm bg-zinc-100 ring-1 ring-zinc-200 dark:bg-slate-800 dark:ring-slate-700" />
          moins que vendre
        </li>
      </ul>
    </figure>
  )
}

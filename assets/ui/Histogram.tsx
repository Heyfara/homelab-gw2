import { useState } from 'react'
import type { Distribution } from '../http/types'
import { formatInt } from './format'

/**
 * Distribution du total : une barre par classe, repères p10 / médiane / p90.
 * Couleur unique (série seule, pas de légende), validée en clair et en sombre
 * (skill dataviz) : --color-yield.
 */
const range = (from: number, to: number) => (from === to ? formatInt(from) : `${formatInt(from)} à ${formatInt(to)}`)

export function Histogram({ distribution: d }: { distribution: Distribution }) {
  const [hover, setHover] = useState<number | null>(null)
  const bins = d.histogram
  if (bins.length === 0) return null

  const total = bins.reduce((s, b) => s + b.count, 0)
  const max = Math.max(...bins.map((b) => b.count))
  const start = bins[0]!.from
  const end = bins[bins.length - 1]!.to + 1
  const x = (value: number) => `${(((value + 0.5 - start) / (end - start)) * 100).toFixed(2)}%`
  const unit = d.promotions === 1 ? 'des mesures' : 'des tirages'
  const markers = [
    { label: 'p10', value: d.p10 },
    { label: 'médiane', value: d.median },
    { label: 'p90', value: d.p90 },
  ]
  const hovered = hover === null ? null : bins[hover]

  return (
    <figure className="flex flex-col gap-2">
      <div className="relative h-56 pt-12">
        {/* Repères : trait fin + libellé au-dessus */}
        {markers.map((m) => (
          <div key={m.label} className="pointer-events-none absolute inset-y-0 z-10 -translate-x-1/2" style={{ left: x(m.value) }}>
            <span className="absolute top-6 left-1/2 -translate-x-1/2 text-xs whitespace-nowrap text-zinc-600 dark:text-slate-400">{m.label}</span>
            <div className="absolute top-11 bottom-0 left-1/2 w-px bg-zinc-500 dark:bg-slate-400" />
          </div>
        ))}
        <div className="flex h-full items-end gap-[2px] border-b border-zinc-300 dark:border-slate-700" onMouseLeave={() => setHover(null)}>
          {bins.map((b, i) => (
            <div
              key={b.from}
              data-testid="histogram-bar"
              className="flex h-full flex-1 items-end"
              onMouseEnter={() => setHover(i)}
              onFocus={() => setHover(i)}
              tabIndex={0}
              aria-label={`${range(b.from, b.to)} : ${formatInt(b.count)}`}
            >
              <div
                className={`w-full rounded-t bg-(--color-yield) ${hover === i ? 'opacity-100' : hover === null ? 'opacity-90' : 'opacity-60'}`}
                style={{ height: `${b.count === 0 ? 0 : Math.max(1, (b.count / max) * 100)}%` }}
              />
            </div>
          ))}
        </div>
        {hovered && (
          <div
            role="tooltip"
            className="absolute top-0 z-20 -translate-x-1/2 rounded bg-zinc-900 px-2 py-1 text-xs whitespace-nowrap text-white shadow dark:bg-slate-100 dark:text-slate-900"
            style={{ left: x((hovered.from + hovered.to) / 2) }}
          >
            {range(hovered.from, hovered.to)} : {Math.round((hovered.count / total) * 100)} % {unit}
          </div>
        )}
      </div>
      <div className="flex justify-between text-xs text-zinc-500 dark:text-slate-400">
        <span>{formatInt(start)}</span>
        <span>{formatInt(end - 1)}</span>
      </div>
      <figcaption className="sr-only">Distribution de la quantité totale obtenue</figcaption>
      <details className="text-sm">
        <summary className="cursor-pointer text-zinc-600 dark:text-slate-400">Voir les données</summary>
        <table aria-label="Distribution simulée" className="mt-2 w-full max-w-sm text-left">
          <thead>
            <tr className="text-zinc-500 dark:text-slate-400">
              <th className="font-normal">Quantité obtenue</th>
              <th className="text-right font-normal">Part {unit}</th>
            </tr>
          </thead>
          <tbody>
            {bins.map((b) => (
              <tr key={b.from}>
                <td>{range(b.from, b.to)}</td>
                <td className="text-right tabular-nums">{((b.count / total) * 100).toFixed(1).replace('.', ',')} %</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </figure>
  )
}

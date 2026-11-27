import { useId } from 'react'
import { formatInt } from './format'

/**
 * Quantité possédée. Avec un coffre de guilde (chef de guilde), le total
 * compte + guilde, détaillé au survol ou au focus.
 */
export function Quantity({ total, sources }: { total: number; sources: Record<string, number> }) {
  const id = useId()
  const guild = sources.guild ?? 0
  if (guild === 0) return <span className="tabular-nums">{formatInt(total)}</span>

  return (
    <span className="group relative inline-block">
      <span
        tabIndex={0}
        aria-describedby={id}
        className="cursor-help tabular-nums underline decoration-zinc-400 decoration-dotted underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-400 dark:decoration-slate-500"
      >
        {formatInt(total)}
      </span>
      <span
        role="tooltip"
        id={id}
        className="pointer-events-none invisible absolute right-0 bottom-full z-10 mb-1 rounded bg-zinc-900 px-2 py-1 text-xs font-normal whitespace-nowrap text-white shadow group-focus-within:visible group-hover:visible dark:bg-slate-100 dark:text-slate-900"
      >
        Compte = {formatInt(total - guild)} · Guilde = {formatInt(guild)}
      </span>
    </span>
  )
}

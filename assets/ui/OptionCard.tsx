import type { Option, OptionsComparison } from '../http/types'
import { formatInt } from './format'
import { ItemIcon } from './ItemIcon'
import { optionSummary, optionTitle } from './optionTitle'
import { Coins } from './Coins'

export function OptionCard({
  option: o,
  comparison,
  recommended,
  onRecord,
}: {
  option: Option
  comparison: OptionsComparison
  recommended: boolean
  /** Saisie du résultat : 1re promotion de l'option (recette, nombre de promotions). */
  onRecord?: (recipeId: string, promotions: number) => void
}) {
  const first = o.kind !== 'sell' && o.available ? o.recipes[0] : undefined
  const title = optionTitle(o, comparison)
  const titleId = `option-${comparison.options.indexOf(o)}`
  const summary = o.available ? optionSummary({ ...o, outputQuantity: o.outputQuantity?.median ?? null }) : null

  return (
    <article
      aria-labelledby={titleId}
      className={`flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 dark:bg-slate-900 ${recommended ? 'ring-2 ring-(--color-yield)' : 'ring-zinc-200 dark:ring-slate-800'} ${o.available ? '' : 'opacity-70'}`}
    >
      <header className="flex items-start justify-between gap-2">
        <h3 id={titleId} className="font-semibold text-zinc-900 dark:text-slate-100">
          {title}
        </h3>
        {recommended && <span className="rounded bg-(--color-yield) px-2 py-0.5 text-xs font-medium text-white">Recommandé</span>}
      </header>
      {summary && <p className="-mt-2 text-sm text-zinc-500 dark:text-slate-400">{summary}</p>}

      {!o.available ? (
        <p className="text-sm">{o.unavailableReason}</p>
      ) : (
        <>
          {o.kind === 'sell' ? (
            <p className="text-2xl font-semibold tabular-nums text-zinc-900 dark:text-slate-100"><Coins value={o.value.median} /></p>
          ) : (
            <div>
              <p data-testid="gain-median" className="text-2xl font-semibold tabular-nums text-zinc-900 dark:text-slate-100">
                <Coins value={o.gain.median} signed />
              </p>
              <p className="text-xs text-zinc-500 dark:text-slate-400">par rapport à vendre (médiane)</p>
            </div>
          )}

          {o.kind !== 'sell' && (
            <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
              <dt className="text-zinc-500 dark:text-slate-400">Rapporte</dt>
              <dd className="tabular-nums"><Coins value={o.value.median} /></dd>
              <dt className="text-zinc-500 dark:text-slate-400">Fourchette</dt>
              <dd className="tabular-nums">
                <Coins value={o.value.p10} /> à <Coins value={o.value.p90} />
                <span className="text-zinc-500 dark:text-slate-400"> (8 fois sur 10)</span>
              </dd>
            </dl>
          )}

          {o.purchases.length > 0 && (
            <div className="text-sm">
              <p className="text-zinc-500 dark:text-slate-400">À acheter{o.kind === 'chain' ? ' (nombre médian de 2es promotions)' : ''}</p>
              <ul>
                {o.purchases.map((p) => (
                  <li key={p.item.id} className="flex items-center justify-between gap-2">
                    <span className="flex items-center gap-1.5">
                      <ItemIcon item={p.item} />
                      {formatInt(p.quantity)} × {p.item.name}
                    </span>
                    <span className="tabular-nums whitespace-nowrap"><Coins value={p.cost} /></span>
                  </li>
                ))}
                {o.purchases.length > 1 && (
                  <li className="mt-1 flex justify-between gap-2 border-t border-zinc-100 pt-1 dark:border-slate-800">
                    <span className="text-zinc-500 dark:text-slate-400">Total</span>
                    <span className="tabular-nums whitespace-nowrap"><Coins value={o.purchases.reduce((sum, p) => sum + p.cost, 0)} /></span>
                  </li>
                )}
              </ul>
            </div>
          )}

          {o.fromStock.length > 0 && (
            <div className="text-sm">
              <p id={`${titleId}-stock`} className="text-zinc-500 dark:text-slate-400">
                Pris dans ton stock{o.kind === 'chain' ? ' (nombre médian de 2es promotions)' : ''}, à leur prix de vente
              </p>
              <ul aria-labelledby={`${titleId}-stock`}>
                {o.fromStock.map((p) => (
                  <li key={p.item.id} className="flex items-center justify-between gap-2">
                    <span className="flex items-center gap-1.5">
                      <ItemIcon item={p.item} />
                      {formatInt(p.quantity)} × {p.item.name}
                    </span>
                    <Coins value={p.cost} />
                  </li>
                ))}
                {o.fromStock.length > 1 && (
                  <li className="mt-1 flex justify-between gap-2 border-t border-zinc-100 pt-1 dark:border-slate-800">
                    <span className="text-zinc-500 dark:text-slate-400">Total</span>
                    <Coins value={o.fromStock.reduce((sum, p) => sum + p.cost, 0)} />
                  </li>
                )}
              </ul>
            </div>
          )}

          {o.bound.length > 0 && (
            <ul className="text-sm">
              {o.bound.map((b) => (
                <li key={b.item.id} className="flex items-center justify-between gap-2">
                  <span className="flex items-center gap-1.5">
                    <ItemIcon item={b.item} />
                    {formatInt(b.quantity)} × {b.item.name}
                  </span>
                  <span className="tabular-nums whitespace-nowrap text-zinc-500 dark:text-slate-400">{b.cost === 0 ? 'compté gratuit' : <Coins value={b.cost} />}</span>
                </li>
              ))}
            </ul>
          )}

          {/* Seulement pour une option tentante : si sa médiane perd déjà, le gain négatif suffit. */}
          {o.riskierThanSelling && o.gain.median > 0 && (
            <p className="text-sm text-amber-700 dark:text-amber-400">⚠ 1 fois sur 10, rapporte moins que vendre.</p>
          )}
          {o.unfilled > 0 && (
            <p className="text-sm text-amber-700 dark:text-amber-400">
              ⚠ Le carnet du comptoir ne suffit pas pour {formatInt(o.unfilled)} exemplaires.
            </p>
          )}
          {first && onRecord && (
            <div className="mt-auto">
              <button
                type="button"
                onClick={() => onRecord(first.id, o.promotions)}
                className="text-sm font-medium text-sky-700 hover:underline dark:text-sky-400"
              >
                Saisir le résultat
              </button>
            </div>
          )}
        </>
      )}
    </article>
  )
}

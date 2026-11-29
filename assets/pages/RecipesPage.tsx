import { useJson } from '../hooks/useJson'
import type { Recipe } from '../http/types'
import { CATEGORY_LABELS, formatDecimal, formatInt, measuresLabel } from '../ui/format'
import { ItemIcon } from '../ui/ItemIcon'

/** « Rendements » : toutes les recettes et ce que rapporte une promotion. */
export function RecipesPage({ onOpen }: { onOpen: (id: string) => void }) {
  const { data, error } = useJson<Recipe[]>('/api/recipes')

  if (error) return <p>Impossible de charger les recettes.</p>
  if (!data) return <p className="text-zinc-500">Chargement…</p>

  return (
    <div className="flex flex-col gap-8">
      <p className="text-sm text-zinc-600 dark:text-slate-400">
        Quantité obtenue pour <strong>une</strong> promotion. La médiane est ce qu’on obtient une fois sur deux ; la moyenne est tirée
        vers le haut par les gros coups de chance.
      </p>
      {(Object.keys(CATEGORY_LABELS) as (keyof typeof CATEGORY_LABELS)[]).map((category) => {
        const recipes = data.filter((r) => r.category === category)
        if (recipes.length === 0) return null
        const titleId = `category-${category}`
        return (
          <section key={category} aria-labelledby={titleId}>
            <h2 id={titleId} className="mb-2 text-lg font-semibold text-zinc-900 dark:text-slate-100">
              {CATEGORY_LABELS[category]}
            </h2>
            <div className="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
              <table className="w-full min-w-[52rem] text-sm">
                <thead className="text-left text-zinc-500 dark:text-slate-400">
                  <tr>
                    <th className="px-3 py-2 font-normal">Promotion</th>
                    <th className="px-3 py-2 text-right font-normal">Garanti</th>
                    <th className="px-3 py-2 text-right font-normal">p10</th>
                    <th className="px-3 py-2 text-right font-normal">Médiane</th>
                    <th className="px-3 py-2 text-right font-normal">p90</th>
                    <th className="px-3 py-2 text-right font-normal">Moyenne</th>
                    <th className="px-3 py-2 font-normal">Estimation</th>
                  </tr>
                </thead>
                <tbody>
                  {recipes.map((r) => (
                    <tr key={r.id} className="border-t border-zinc-100 hover:bg-zinc-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                      <td className="px-3 py-2">
                        <a
                          href={r.id}
                          onClick={(e) => {
                            e.preventDefault()
                            onOpen(r.id)
                          }}
                          className="flex items-center gap-2 hover:underline"
                        >
                          <span className="tabular-nums text-zinc-500 dark:text-slate-400">{r.inputQuantity}</span>
                          <ItemIcon item={r.input} />
                          <span className="text-zinc-500 dark:text-slate-400">{r.input.name}</span>
                          <span>→</span>
                          <ItemIcon item={r.output} />
                          <span className="font-medium text-zinc-900 dark:text-slate-100">{r.output.name}</span>
                        </a>
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums">{formatInt(r.yield.guaranteed)}</td>
                      <td className="px-3 py-2 text-right tabular-nums">{formatInt(r.yield.p10)}</td>
                      <td className="px-3 py-2 text-right font-semibold tabular-nums text-zinc-900 dark:text-slate-100">
                        {formatInt(r.yield.median)}
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums">{formatInt(r.yield.p90)}</td>
                      <td className="px-3 py-2 text-right tabular-nums">{formatDecimal(r.yield.mean)}</td>
                      <td className={`px-3 py-2 whitespace-nowrap ${r.yield.source === 'none' ? 'text-amber-700 dark:text-amber-400' : ''}`}>
                        {measuresLabel(r.yield.source, r.yield.measures)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )
      })}
    </div>
  )
}

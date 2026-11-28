import { useState } from 'react'
import { useJson } from '../hooks/useJson'
import type { RecipeDetail } from '../http/types'
import { formatDecimal, formatInt, measuresLabel } from '../ui/format'
import { Histogram } from '../ui/Histogram'
import { ItemIcon } from '../ui/ItemIcon'
import { PriceTable } from '../ui/PriceTable'

const MAX_PROMOTIONS = 1000
const SHORTCUTS = [1, 10, 40, 100]

/** Détail d'une recette : ingrédients et distribution du total pour k promotions. */
export function RecipeDetailPage({
  id,
  onBack,
  onCompare,
  onRecord,
}: {
  id: string
  onBack: () => void
  onCompare?: (itemId: number) => void
  onRecord?: (recipeId: string) => void
}) {
  const [input, setInput] = useState('1')
  const k = Number(input)
  const valid = Number.isInteger(k) && k >= 1 && k <= MAX_PROMOTIONS
  const [promotions, setPromotions] = useState(1)
  const { data, error, loading, refreshing } = useJson<RecipeDetail>(`/api/recipes/${encodeURIComponent(id)}?promotions=${promotions}`)

  const choose = (value: string) => {
    setInput(value)
    const n = Number(value)
    if (Number.isInteger(n) && n >= 1 && n <= MAX_PROMOTIONS) setPromotions(n)
  }

  if (error && !data) return <p>Recette introuvable.</p>
  if (!data) return <p className="text-zinc-500">Chargement…</p>

  const { recipe, distribution: d, prices, pricesError } = data
  const perPromotion = (total: number) => formatInt(Math.round(total / d.promotions))
  const stats = [
    { key: 'guaranteed', label: 'Garanti', value: d.guaranteed },
    { key: 'p10', label: '1 fois sur 10, moins de', value: d.p10 },
    { key: 'median', label: 'Médiane', value: d.median, strong: true },
    { key: 'p90', label: '1 fois sur 10, plus de', value: d.p90 },
  ]

  return (
    <div className="flex flex-col gap-6">
      <button type="button" onClick={onBack} className="self-start text-sm underline">
        ← Toutes les recettes
      </button>

      <header className="flex flex-col gap-3">
        <h2 className="flex flex-wrap items-center gap-2 text-xl font-semibold text-zinc-900 dark:text-slate-100">
          <ItemIcon item={recipe.input} size="md" />
          <span>
            {recipe.input.name} → {recipe.output.name}
          </span>
          <ItemIcon item={recipe.output} size="md" />
        </h2>
        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
          {recipe.ingredients.map((g) => (
            <li key={g.item.id} className="flex items-center gap-1.5">
              <span className="tabular-nums">{formatInt(g.quantity)}</span>
              <ItemIcon item={g.item} />
              <span>{g.item.name}</span>
            </li>
          ))}
        </ul>
        <div className="flex flex-wrap gap-4 text-sm">
          {onCompare && (
            <button type="button" onClick={() => onCompare(recipe.input.id)} className="underline">
              Vendre ou promouvoir mes {recipe.input.name} ? →
            </button>
          )}
          {onRecord && (
            <button type="button" onClick={() => onRecord(recipe.id)} className="underline">
              Saisir un résultat →
            </button>
          )}
        </div>
      </header>

      <section className="flex flex-col gap-4 rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
        <div className="flex flex-wrap items-end gap-3">
          <label className="flex flex-col gap-1 text-sm">
            Nombre de promotions
            <input
              type="number"
              min={1}
              max={MAX_PROMOTIONS}
              value={input}
              onChange={(e) => choose(e.target.value)}
              className={`w-28 rounded border bg-transparent px-2 py-1 tabular-nums ${valid ? 'border-zinc-300 dark:border-slate-700' : 'border-red-500'}`}
            />
          </label>
          <div className="flex gap-1">
            {SHORTCUTS.map((n) => (
              <button
                key={n}
                type="button"
                onClick={() => choose(String(n))}
                className={`rounded px-2 py-1 text-sm ring-1 ${promotions === n ? 'bg-zinc-900 text-white ring-zinc-900 dark:bg-slate-100 dark:text-slate-900' : 'ring-zinc-300 dark:ring-slate-700'}`}
              >
                {n}
              </button>
            ))}
          </div>
          <p className="text-sm text-zinc-500 dark:text-slate-400">
            soit {formatInt(recipe.inputQuantity * promotions)} × {recipe.input.name}
            {loading && ' · calcul…'}
            {!loading && refreshing && ' · mise à jour des prix…'}
          </p>
        </div>

        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
          {stats.map((s) => (
            <div key={s.key} data-testid={`stat-${s.key}`} className="rounded bg-zinc-50 p-3 dark:bg-slate-800/60">
              <dt className="text-xs text-zinc-500 dark:text-slate-400">{s.label}</dt>
              <dd className={`text-2xl tabular-nums ${s.strong ? 'font-semibold text-zinc-900 dark:text-slate-100' : ''}`}>{formatInt(s.value)}</dd>
              {d.promotions > 1 && <dd className="text-xs text-zinc-500 dark:text-slate-400">{perPromotion(s.value)} par promotion</dd>}
            </div>
          ))}
        </dl>

        <p className={`text-sm ${d.source === 'none' ? 'text-amber-700 dark:text-amber-400' : 'text-zinc-600 dark:text-slate-400'}`}>
          {d.source === 'none'
            ? `Aucune mesure pour cette recette ni son groupe (${recipe.yieldGroup.replace('x', '×')}) : seul le minimum garanti est connu. Tes saisies affineront l’estimation.`
            : `Estimation sur ${measuresLabel(d.source, d.measures, true)}${d.source === 'group' ? ` (${recipe.yieldGroup.replace('x', '×')})` : ''}, moyenne ${formatDecimal(d.mean)} par promotion.`}
          {d.promotions > 1 && d.source !== 'none' && ` ${formatInt(5000)} tirages simulés.`}
        </p>

        {d.source !== 'none' && <Histogram distribution={d} />}
      </section>

      <section className="flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
        <h3 className="font-semibold text-zinc-900 dark:text-slate-100">Prix du comptoir</h3>
        {prices ? (
          <PriceTable items={[recipe.output, ...recipe.ingredients.map((g) => g.item)]} prices={prices} />
        ) : (
          <p className="text-sm text-amber-700 dark:text-amber-400">{pricesError ?? 'Prix du comptoir indisponibles.'}</p>
        )}
      </section>
    </div>
  )
}

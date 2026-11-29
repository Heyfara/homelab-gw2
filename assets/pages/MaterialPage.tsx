import { useState } from 'react'
import { useJson } from '../hooks/useJson'
import type { OptionsComparison, PriceMode, Recipe } from '../http/types'
import { ItemIcon } from '../ui/ItemIcon'
import { EntryForm } from '../ui/EntryForm'
import { OptionCard } from '../ui/OptionCard'
import { OptionsChart } from '../ui/OptionsChart'
import { Quantity } from '../ui/Quantity'
import { SalesPanel } from '../ui/SalesPanel'

const MAX_QUANTITY = 1_000_000
const MAX_PROMOTIONS = 1000

const intIn = (value: string, max: number) => {
  const n = Number(value)
  return value !== '' && Number.isInteger(n) && n >= 1 && n <= max ? n : null
}

/** Détail d'un matériau : vendre, promouvoir ou enchaîner (docs/spec.md § 5, écran 2). */
/** « Mes ventes » occupe la place laissée libre par les cartes d'option sur leur dernière ligne. */
const MD_SPAN = ['md:col-span-2', 'md:col-span-1']
const LG_SPAN = ['lg:col-span-3', 'lg:col-span-2', 'lg:col-span-1']
const salesSpan = (cards: number) => `${MD_SPAN[cards % 2]} ${LG_SPAN[cards % 3]}`

export function MaterialPage({
  slug,
  itemId,
  initialQuantity = 1000,
}: {
  slug: string
  itemId: number
  initialQuantity?: number
}) {
  const [quantityInput, setQuantityInput] = useState(String(initialQuantity))
  const [promotionsInput, setPromotionsInput] = useState('')
  const [mode, setMode] = useState<PriceMode | null>(null)
  const [query, setQuery] = useState({ quantity: initialQuantity, promotions: null as number | null })

  const params = new URLSearchParams({ quantity: String(query.quantity) })
  if (query.promotions) params.set('promotions', String(query.promotions))
  if (mode) params.set('mode', mode)
  const { data, error, loading, refreshing } = useJson<OptionsComparison>(`/api/profiles/${slug}/materials/${itemId}/options?${params}`)
  const recipes = useJson<Recipe[]>('/api/recipes')
  // Saisie demandée depuis une carte d'option ; n change à chaque demande (remise à zéro du formulaire).
  const [entry, setEntry] = useState<{ recipeId: string; promotions: number; n: number } | null>(null)

  const changeQuantity = (value: string) => {
    setQuantityInput(value)
    const n = intIn(value, MAX_QUANTITY)
    if (n) setQuery((q) => ({ ...q, quantity: n }))
  }
  const changePromotions = (value: string) => {
    setPromotionsInput(value)
    if (value === '') setQuery((q) => ({ ...q, promotions: null }))
    const n = intIn(value, MAX_PROMOTIONS)
    if (n) setQuery((q) => ({ ...q, promotions: n }))
  }

  if (error && !data) return <p>Impossible de calculer les options (prix du comptoir indisponibles ?).</p>
  if (!data) return <p className="text-zinc-500">Calcul…</p>

  const currentMode = mode ?? data.mode
  // Recettes de ce matériau et 2es étapes des enchaînements.
  const firsts = (recipes.data ?? []).filter((r) => r.input.id === itemId)
  const firstOutputs = new Set(firsts.map((r) => r.output.id))
  const related = (recipes.data ?? []).filter((r) => r.input.id === itemId || firstOutputs.has(r.input.id))
  const suggested = [data.options[data.recommended], ...data.options].find((o) => o && o.kind !== 'sell' && o.available && o.recipes[0])
  const target = entry ?? (suggested ? { recipeId: suggested.recipes[0]!.id, promotions: suggested.promotions, n: 0 } : null)
  const input = 'w-32 rounded border bg-transparent px-2 py-1 tabular-nums'

  return (
    <div className="flex flex-col gap-6">
      <h2 className="flex items-center gap-2 text-xl font-semibold text-zinc-900 dark:text-slate-100">
        <ItemIcon item={data.material} size="md" />
        {data.material.name}
      </h2>

      {data.owned !== null && (
        <p className="flex flex-wrap items-center gap-3 text-sm">
          <span>
            Tu en as{' '}
            <strong>
              <Quantity total={data.owned} sources={data.ownedSources ?? {}} />
            </strong>
            {data.stockFetchedAt && (
              <span className="text-zinc-500 dark:text-slate-400">
                {' '}
                (stock relevé à {new Date(data.stockFetchedAt).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })})
              </span>
            )}
            .
          </span>
          {data.owned > 0 && data.owned !== query.quantity && (
            <button type="button" onClick={() => changeQuantity(String(data.owned))} className="underline">
              Utiliser mon stock
            </button>
          )}
        </p>
      )}

      <div className="flex flex-wrap items-end gap-4">
        <label className="flex flex-col gap-1 text-sm">
          Quantité
          <input
            type="number"
            min={1}
            max={MAX_QUANTITY}
            value={quantityInput}
            onChange={(e) => changeQuantity(e.target.value)}
            className={`${input} ${intIn(quantityInput, MAX_QUANTITY) ? 'border-zinc-300 dark:border-slate-700' : 'border-red-500'}`}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Promotions
          <input
            type="number"
            min={1}
            max={MAX_PROMOTIONS}
            placeholder="auto"
            value={promotionsInput}
            onChange={(e) => changePromotions(e.target.value)}
            className={`${input} ${promotionsInput === '' || intIn(promotionsInput, MAX_PROMOTIONS) ? 'border-zinc-300 dark:border-slate-700' : 'border-red-500'}`}
          />
        </label>
        <fieldset className="flex flex-col gap-1 text-sm">
          <legend className="mb-1">Prix</legend>
          <div role="radiogroup" className="flex rounded ring-1 ring-zinc-300 dark:ring-slate-700">
            {(['instant', 'patient'] as const).map((m) => (
              <button
                key={m}
                type="button"
                role="radio"
                aria-checked={currentMode === m}
                onClick={() => setMode(m)}
                className={`px-3 py-1 ${currentMode === m ? 'bg-zinc-900 text-white dark:bg-slate-100 dark:text-slate-900' : ''}`}
              >
                {m === 'instant' ? 'Immédiat' : 'Patient'}
              </button>
            ))}
          </div>
        </fieldset>
        {loading && <span className="text-sm text-zinc-500">calcul…</span>}
        {!loading && refreshing && <span className="text-sm text-zinc-500">mise à jour des prix…</span>}
      </div>

      <section className="rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
        <OptionsChart comparison={data} />
        <p className="mt-2 text-xs text-zinc-500 dark:text-slate-400">
          Ingrédients possédés comptés à leur prix de vente, manquants à leur prix d’achat. Survole une ligne pour le détail.
        </p>
      </section>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {data.options.map((o, i) => (
          <OptionCard
            key={i}
            option={o}
            comparison={data}
            recommended={i === data.recommended}
            onRecord={(recipeId, promotions) => setEntry((e) => ({ recipeId, promotions, n: (e?.n ?? 0) + 1 }))}
          />
        ))}
        <SalesPanel slug={slug} itemId={itemId} className={salesSpan(data.options.length)} />
      </div>

      {related.length > 0 && (
        <EntryForm
          key={target ? `${target.recipeId}-${target.promotions}-${target.n}` : 'aucune'}
          url={`/api/profiles/${slug}/observations`}
          recipes={related}
          initialRecipe={target?.recipeId}
          initialPromotions={target?.promotions}
          autoFocus={(target?.n ?? 0) > 0}
        />
      )}
    </div>
  )
}

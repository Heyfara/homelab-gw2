import { type ReactNode, useState } from 'react'
import { send } from '../http/send'
import type { Observation, Recipe } from '../http/types'
import { Coins } from './Coins'
import { CATEGORY_LABELS, formatInt } from './format'

export const FIELD = 'rounded border border-zinc-300 bg-transparent px-2 py-1 tabular-nums dark:border-slate-700'
const field = FIELD
const button = 'rounded bg-zinc-900 px-3 py-1.5 text-sm text-white disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900'
const luckLabel = (luck: number) => (
  <>
    {luck >= 0 ? 'chanceux' : 'malchanceux'} : <Coins value={luck} signed /> par rapport à la médiane
  </>
)

/** Saisie du résultat d'une promotion (docs/spec.md § 5, écran 4) : « Mes promotions » et détail d'un matériau. */
export function EntryForm({
  url,
  recipes,
  initialRecipe,
  initialPromotions,
  autoFocus = false,
  onSaved,
}: {
  url: string
  /** Recettes proposées (toutes, ou celles d'un matériau). */
  recipes: Recipe[]
  initialRecipe?: string
  initialPromotions?: number
  /** Curseur sur « Quantité obtenue » (saisie demandée depuis une carte d'option). */
  autoFocus?: boolean
  onSaved?: () => void
}) {
  const [recipeId, setRecipeId] = useState(initialRecipe ?? recipes[0]?.id ?? '')
  const [promotions, setPromotions] = useState(String(initialPromotions ?? 1))
  const [quantity, setQuantity] = useState('')
  const [status, setStatus] = useState<{ ok: boolean; text: ReactNode } | null>(null)
  const [busy, setBusy] = useState(false)
  const recipe = recipes.find((r) => r.id === recipeId)
  const k = Number(promotions)

  const save = async () => {
    setBusy(true)
    setStatus(null)
    try {
      const created = await send<Observation>('POST', url, { recipeId, promotions: Number(promotions), quantity: Number(quantity) })
      setStatus({ ok: true, text: <>Enregistré, {luckLabel(created!.luck)}.</> })
      setQuantity('')
      onSaved?.()
    } catch (e) {
      setStatus({ ok: false, text: (e as Error).message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <section aria-labelledby="entry-title" className="flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
      <h2 id="entry-title" className="font-semibold text-zinc-900 dark:text-slate-100">
        Saisir un résultat
      </h2>
      <div className="flex flex-wrap items-end gap-3">
        <label className="flex flex-col gap-1 text-sm">
          Recette
          <select value={recipeId} onChange={(e) => setRecipeId(e.target.value)} className={`${field} max-w-xs`}>
            {(Object.keys(CATEGORY_LABELS) as (keyof typeof CATEGORY_LABELS)[])
              .filter((c) => recipes.some((r) => r.category === c))
              .map((c) => (
              <optgroup key={c} label={CATEGORY_LABELS[c]}>
                {recipes
                  .filter((r) => r.category === c)
                  .map((r) => (
                    <option key={r.id} value={r.id}>
                      {r.input.name} → {r.output.name}
                    </option>
                  ))}
              </optgroup>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Promotions
          <input type="number" min={1} max={1000} value={promotions} onChange={(e) => setPromotions(e.target.value)} className={`${field} w-24`} />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Quantité obtenue
          <input type="number" min={1} value={quantity} autoFocus={autoFocus} onChange={(e) => setQuantity(e.target.value)} className={`${field} w-28`} />
        </label>
        <button type="button" onClick={save} disabled={busy || quantity === '' || !recipe} className={button}>
          Enregistrer
        </button>
      </div>
      {recipe && Number.isInteger(k) && k >= 1 && (
        <p className="text-xs text-zinc-500 dark:text-slate-400">
          {formatInt(recipe.inputQuantity * k)} × {recipe.input.name} consommés · au moins {formatInt(recipe.minimum * k)} garantis · médiane d’une promotion :{' '}
          {formatInt(recipe.yield.median)}
        </p>
      )}
      {status && <p className={`text-sm ${status.ok ? '' : 'text-red-700 dark:text-red-400'}`}>{status.text}</p>}
    </section>
  )
}

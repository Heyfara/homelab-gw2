import { type ReactNode, useCallback, useEffect, useState } from 'react'
import { useJson } from '../hooks/useJson'
import { send } from '../http/send'
import type { Observation, Recipe } from '../http/types'
import { CATEGORY_LABELS, formatInt } from '../ui/format'
import { ItemIcon } from '../ui/ItemIcon'
import { Coins } from '../ui/Coins'

const field = 'rounded border border-zinc-300 bg-transparent px-2 py-1 tabular-nums dark:border-slate-700'
const button = 'rounded bg-zinc-900 px-3 py-1.5 text-sm text-white disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900'
const luckLabel = (luck: number) => (
  <>
    {luck >= 0 ? 'chanceux' : 'malchanceux'} : <Coins value={luck} signed /> par rapport à la médiane
  </>
)

/** « Mes promotions » : saisir un résultat, voir profit réel et chance (docs/spec.md § 5, écran 4). */
export function ObservationsPage({ slug, initialRecipe, initialPromotions }: { slug: string; initialRecipe?: string; initialPromotions?: number }) {
  const url = `/api/profiles/${slug}/observations`
  const recipes = useJson<Recipe[]>('/api/recipes')
  const [entries, setEntries] = useState<Observation[] | null>(null)
  const [error, setError] = useState<string | null>(null)

  const reload = useCallback(async () => {
    try {
      const response = await fetch(url)
      if (!response.ok) throw new Error(`Erreur ${response.status}`)
      setEntries((await response.json()) as Observation[])
    } catch (e) {
      setError((e as Error).message)
    }
  }, [url])
  useEffect(() => {
    void reload()
  }, [reload])

  const totalProfit = (entries ?? []).reduce((s, e) => s + e.profit, 0)
  const totalLuck = (entries ?? []).reduce((s, e) => s + e.luck, 0)

  return (
    <div className="flex flex-col gap-6">
      {recipes.data && <EntryForm url={url} recipes={recipes.data} initialRecipe={initialRecipe} initialPromotions={initialPromotions} onSaved={reload} />}

      {error && <p className="text-red-700 dark:text-red-400">{error}</p>}
      {entries && entries.length === 0 && <p>Aucune saisie pour l’instant.</p>}
      {entries && entries.length > 0 && (
        <>
          <p className="flex flex-wrap gap-x-6 text-sm">
            <span>
              Profit réel total : <strong className="tabular-nums"><Coins value={totalProfit} /></strong>
            </span>
            <span>
              Chance cumulée : <strong className="tabular-nums"><Coins value={totalLuck} signed /></strong>
            </span>
          </p>
          <div className="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
            <table className="w-full min-w-[48rem] text-sm">
              <thead className="text-left text-zinc-500 dark:text-slate-400">
                <tr>
                  <th className="px-3 py-2 font-normal">Date</th>
                  <th className="px-3 py-2 font-normal">Recette</th>
                  <th className="px-3 py-2 text-right font-normal">Promotions</th>
                  <th className="px-3 py-2 text-right font-normal">Obtenu / attendu</th>
                  <th className="px-3 py-2 text-right font-normal">Profit réel</th>
                  <th className="px-3 py-2 text-right font-normal">Chance</th>
                  <th className="px-3 py-2" />
                </tr>
              </thead>
              <tbody>
                {entries.map((e) => (
                  <EntryRow key={e.id} url={url} entry={e} onChanged={reload} />
                ))}
              </tbody>
            </table>
          </div>
          <p className="text-xs text-zinc-500 dark:text-slate-400">
            Profit : produits vendus − ingrédients consommés, tous au prix de vente net du moment de la saisie (mode de prix de la saisie) ;
            pierres et cristaux à la valeur réglée à ce moment-là.
          </p>
        </>
      )}
    </div>
  )
}

function EntryForm({
  url,
  recipes,
  initialRecipe,
  initialPromotions,
  onSaved,
}: {
  url: string
  recipes: Recipe[]
  initialRecipe?: string
  initialPromotions?: number
  onSaved: () => void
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
      onSaved()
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
            {(Object.keys(CATEGORY_LABELS) as (keyof typeof CATEGORY_LABELS)[]).map((c) => (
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
          <input type="number" min={1} value={quantity} onChange={(e) => setQuantity(e.target.value)} className={`${field} w-28`} />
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

function EntryRow({ url, entry: e, onChanged }: { url: string; entry: Observation; onChanged: () => void }) {
  const [editing, setEditing] = useState(false)
  const [promotions, setPromotions] = useState(String(e.promotions))
  const [quantity, setQuantity] = useState(String(e.quantity))
  const [error, setError] = useState<string | null>(null)

  const save = async () => {
    try {
      await send('PUT', `${url}/${e.id}`, { promotions: Number(promotions), quantity: Number(quantity) })
      setEditing(false)
      setError(null)
      onChanged()
    } catch (err) {
      setError((err as Error).message)
    }
  }
  const remove = async () => {
    try {
      await send('DELETE', `${url}/${e.id}`)
      onChanged()
    } catch (err) {
      setError((err as Error).message)
    }
  }

  return (
    <tr className="border-t border-zinc-100 align-top dark:border-slate-800">
      <td className="px-3 py-2 whitespace-nowrap">{new Date(e.observedAt).toLocaleDateString('fr-FR')}</td>
      <td className="px-3 py-2">
        <span className="flex items-center gap-1.5">
          <ItemIcon item={e.recipe.input} />
          <span className="text-zinc-500 dark:text-slate-400">{e.recipe.input.name}</span> →
          <ItemIcon item={e.recipe.output} />
          {e.recipe.output.name}
        </span>
        {error && <span className="block text-red-700 dark:text-red-400">{error}</span>}
      </td>
      <td className="px-3 py-2 text-right tabular-nums">
        {editing ? (
          <input type="number" aria-label="Promotions" value={promotions} onChange={(ev) => setPromotions(ev.target.value)} className={`${field} w-20`} />
        ) : (
          e.promotions
        )}
      </td>
      <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
        {editing ? (
          <input type="number" aria-label="Quantité obtenue" value={quantity} onChange={(ev) => setQuantity(ev.target.value)} className={`${field} w-24`} />
        ) : (
          <>
            {formatInt(e.quantity)}
            <span className="text-zinc-500 dark:text-slate-400"> / {e.expectedQuantity === null ? '—' : formatInt(e.expectedQuantity)}</span>
          </>
        )}
      </td>
      <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums"><Coins value={e.profit} /></td>
      <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums"><Coins value={e.luck} signed /></td>
      <td className="px-3 py-2 text-right whitespace-nowrap">
        {editing ? (
          <button type="button" onClick={save} className="underline">
            Valider
          </button>
        ) : (
          <span className="flex justify-end gap-3">
            <button type="button" onClick={() => setEditing(true)} className="underline">
              Modifier
            </button>
            <button type="button" onClick={remove} className="underline">
              Supprimer
            </button>
          </span>
        )}
      </td>
    </tr>
  )
}

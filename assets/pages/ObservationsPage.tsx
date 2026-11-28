import { useCallback, useEffect, useState } from 'react'
import { useJson } from '../hooks/useJson'
import { send } from '../http/send'
import type { Observation, Recipe } from '../http/types'
import { EntryForm, FIELD as field } from '../ui/EntryForm'
import { formatInt } from '../ui/format'
import { ItemIcon } from '../ui/ItemIcon'
import { Coins } from '../ui/Coins'


/** « Mes promotions » : saisir un résultat, voir profit réel et chance (docs/spec.md § 5, écran 4). */
export function ObservationsPage({ slug, initialRecipe }: { slug: string; initialRecipe?: string }) {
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
      {recipes.data && <EntryForm url={url} recipes={recipes.data} initialRecipe={initialRecipe} onSaved={reload} />}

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

import { useCallback, useEffect, useRef, useState } from 'react'
import { isRefreshing, REFRESH_RETRIES, REFRESH_RETRY_MS } from '../http/refreshing'
import type { StockMaterial, StockOverview } from '../http/types'
import { formatInt } from '../ui/format'
import { ItemIcon } from '../ui/ItemIcon'
import { optionSummary } from '../ui/optionTitle'
import { Quantity } from '../ui/Quantity'
import { Coins } from '../ui/Coins'

const SOURCE_LABELS: Record<string, string> = {
  materials: 'stockage de matériaux',
  bank: 'banque',
  shared: 'inventaire partagé',
  characters: 'sacs des personnages',
  delivery: 'livraisons du comptoir',
  guild: 'coffre de guilde',
}

const bestLabel = (m: StockMaterial) => {
  const outputs = m.best.outputs.map((o) => o.name)
  switch (m.best.kind) {
    case 'sell':
      return 'Vendre'
    case 'promote':
      return `Promouvoir en ${outputs[0]}`
    case 'chain':
      return `Enchaîner → ${outputs.join(' → ')}`
  }
}

function formatTime(iso: string): string {
  return new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
}

/** « Mon stock » (docs/spec.md § 5, écran 1) : accueil d'un profil. */
export function StockPage({ slug, onOpen, onSettings }: { slug: string; onOpen: (itemId: number, quantity: number) => void; onSettings: () => void }) {
  const [data, setData] = useState<StockOverview | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState(false)
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined)

  // attempt > 0 : relecture silencieuse de données servies périmées (useJson fait pareil).
  const load = useCallback(
    async (refresh: boolean, attempt = 0) => {
      clearTimeout(timer.current)
      if (attempt === 0) {
        setLoading(true)
        setError(null)
      }
      try {
        const response = await fetch(`/api/profiles/${slug}/stock${refresh ? '?refresh=1' : ''}`)
        const body = await response.json()
        if (!response.ok) throw new Error(body.detail ?? `Erreur ${response.status}`)
        setData(body as StockOverview)
        const again = isRefreshing(response) && attempt < REFRESH_RETRIES
        setRefreshing(again)
        if (again) timer.current = setTimeout(() => void load(false, attempt + 1), REFRESH_RETRY_MS)
      } catch (e) {
        setRefreshing(false)
        if (attempt === 0) setError((e as Error).message)
      } finally {
        if (attempt === 0) setLoading(false)
      }
    },
    [slug],
  )
  useEffect(() => {
    void load(false)
    return () => clearTimeout(timer.current)
  }, [load])

  if (error && !data) return <p className="text-red-700 dark:text-red-400">Stock illisible : {error}</p>
  if (!data) return <p className="text-zinc-500">Lecture du stock et des prix… (jusqu’à quelques secondes la première fois)</p>

  if (!data.hasKey) {
    return (
      <div className="flex flex-col items-start gap-3">
        <p>Pour connaître ton stock, l’appli a besoin d’une clé d’API GW2.</p>
        <button type="button" onClick={onSettings} className="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white dark:bg-slate-100 dark:text-slate-900">
          Ajouter ma clé GW2
        </button>
      </div>
    )
  }

  const potential = data.materials.reduce((sum, m) => sum + Math.max(0, m.best.gain), 0)

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-slate-400">
        {data.fetchedAt && <span>Stock relevé à {formatTime(data.fetchedAt)}</span>}
        {data.pricesFetchedAt && <span>Prix relevés à {formatTime(data.pricesFetchedAt)}</span>}
        {refreshing && <span>mise à jour…</span>}
        {data.spiritShards !== null && (
          <span>
            {formatInt(data.spiritShards)} éclats d’esprit (soit {formatInt(data.spiritShards * 10)} pierres)
          </span>
        )}
        {data.bound.map((b) => (
          <span key={b.item.id}>
            {formatInt(b.quantity)} × {b.item.name}
          </span>
        ))}
        <button type="button" onClick={() => void load(true)} disabled={loading} className="underline disabled:opacity-50">
          Rafraîchir
        </button>
        {loading && <span>lecture…</span>}
      </div>

      {data.skipped.length > 0 && (
        <p className="text-sm text-amber-700 dark:text-amber-400">
          ⚠ Sources non lues, la clé n’a pas les droits : {data.skipped.map((s) => SOURCE_LABELS[s] ?? s).join(', ')}.{' '}
          <button type="button" onClick={onSettings} className="underline">
            Réglages
          </button>
        </p>
      )}
      {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}

      <p className="text-lg">
        Gain possible : <strong className="tabular-nums text-zinc-900 dark:text-slate-100"><Coins value={potential} signed /></strong>
        <span className="text-sm text-zinc-500 dark:text-slate-400"> en suivant les recommandations (médiane, par rapport à tout vendre)</span>
      </p>

      {data.materials.length === 0 ? (
        <p>Aucun matériau promouvable dans ton stock.</p>
      ) : (
        <div className="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800">
          <table className="w-full min-w-[44rem] text-sm">
            <thead className="text-left text-zinc-500 dark:text-slate-400">
              <tr>
                <th className="px-3 py-2 font-normal">Matériau</th>
                <th className="px-3 py-2 text-right font-normal">Quantité</th>
                <th className="px-3 py-2 text-right font-normal">Vendre</th>
                <th className="px-3 py-2 font-normal">Meilleure option</th>
                <th className="px-3 py-2 text-right font-normal">Gain médian</th>
              </tr>
            </thead>
            <tbody>
              {data.materials.map((m) => (
                <tr key={m.item.id} className="border-t border-zinc-100 hover:bg-zinc-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                  <td className="px-3 py-2">
                    <a
                      href={`/${slug}/materiau/${m.item.id}?quantite=${m.quantity}`}
                      onClick={(e) => {
                        e.preventDefault()
                        onOpen(m.item.id, m.quantity)
                      }}
                      className="flex items-center gap-2 font-medium text-zinc-900 hover:underline dark:text-slate-100"
                    >
                      <ItemIcon item={m.item} />
                      {m.item.name}
                    </a>
                  </td>
                  <td className="px-3 py-2 text-right">
                    <Quantity total={m.quantity} sources={m.sources} />
                  </td>
                  <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums"><Coins value={m.sellValue} /></td>
                  <td className="px-3 py-2">
                    <span
                      className={`rounded px-2 py-0.5 text-xs ${m.best.kind === 'sell' ? 'ring-1 ring-zinc-300 dark:ring-slate-700' : 'bg-(--color-yield) text-white'}`}
                    >
                      {bestLabel(m)}
                    </span>
                    {m.best.riskierThanSelling && m.best.gain > 0 && <span className="ml-2 text-xs text-amber-700 dark:text-amber-400">⚠ risqué</span>}
                    {optionSummary(m.best) && <p className="mt-1 text-xs text-zinc-500 dark:text-slate-400">{optionSummary(m.best)}</p>}
                  </td>
                  <td className="px-3 py-2 text-right font-semibold whitespace-nowrap tabular-nums text-zinc-900 dark:text-slate-100">
                    {m.best.gain === 0 ? '—' : <Coins value={m.best.gain} signed />}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}

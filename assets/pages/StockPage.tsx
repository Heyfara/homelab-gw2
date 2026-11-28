import { useCallback, useEffect, useRef, useState } from 'react'
import { isRefreshing, REFRESH_RETRIES, REFRESH_RETRY_MS } from '../http/refreshing'
import type { StockMaterial, StockOverview } from '../http/types'
import { formatInt } from '../ui/format'
import { ItemIcon } from '../ui/ItemIcon'
import { optionSummary } from '../ui/optionTitle'
import { Quantity } from '../ui/Quantity'
import { Coins } from '../ui/Coins'
import { RecordLink } from '../ui/RecordLink'
import { recordPath } from '../paths'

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

const CARD = 'rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800'
const CARD_TITLE = 'text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-slate-400'
/** Icône de la monnaie 23 (/v2/currencies/23). */
const SPIRIT_SHARD_ICON = 'https://render.guildwars2.com/file/0AD608DE7FDEE0B909905C0AF9401321CF65CD94/1010701.png'

function formatTime(iso: string): string {
  return new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
}

/** « Mon stock » (docs/spec.md § 5, écran 1) : accueil d'un profil. */
export function StockPage({
  slug,
  onOpen,
  onRecord,
  onSettings,
}: {
  slug: string
  onOpen: (itemId: number, quantity: number) => void
  onRecord: (recipeId: string, promotions: number) => void
  onSettings: () => void
}) {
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
  const toPromote = data.materials.filter((m) => m.best.kind !== 'sell' && m.best.gain > 0).length

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-zinc-600 dark:text-slate-400">
        <p role="status" className="flex items-center gap-2">
          <span aria-hidden="true" className={`size-2 rounded-full ${refreshing || loading ? 'animate-pulse bg-amber-500' : 'bg-emerald-500'}`} />
          <span>
            {loading ? 'Lecture…' : refreshing ? 'Mise à jour…' : 'À jour'}
            {data.fetchedAt && ` · stock ${formatTime(data.fetchedAt)}`}
            {data.pricesFetchedAt && ` · prix ${formatTime(data.pricesFetchedAt)}`}
          </span>
        </p>
        <button
          type="button"
          onClick={() => void load(true)}
          disabled={loading}
          className="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 ring-1 ring-zinc-300 hover:bg-zinc-100 disabled:opacity-50 dark:ring-slate-700 dark:hover:bg-slate-800"
        >
          <span aria-hidden="true" className={loading ? 'animate-spin' : ''}>↻</span>
          Rafraîchir
        </button>
      </div>

      {data.skipped.length > 0 && (
        <p className="rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900">
          Sources non lues, la clé n’a pas les droits : {data.skipped.map((s) => SOURCE_LABELS[s] ?? s).join(', ')}.{' '}
          <button type="button" onClick={onSettings} className="font-medium underline">
            Réglages
          </button>
        </p>
      )}
      {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}

      <div className="grid gap-4 sm:grid-cols-3">
        <section aria-labelledby="gain-title" className={`${CARD} sm:col-span-2`}>
          <h2 id="gain-title" className={CARD_TITLE}>
            Gain possible
          </h2>
          <p className="mt-1 text-3xl font-semibold text-emerald-700 dark:text-emerald-400">
            <Coins value={potential} signed />
          </p>
          <p className="mt-2 text-sm text-zinc-600 dark:text-slate-400">
            {toPromote} matériau{toPromote > 1 ? 'x' : ''} sur {data.materials.length} à promouvoir. Gain médian en suivant les recommandations, par rapport à tout vendre.
          </p>
        </section>

        {(data.spiritShards !== null || data.bound.length > 0) && (
          <section aria-labelledby="forge-title" className={CARD}>
            <h2 id="forge-title" className={CARD_TITLE}>
              Pour la forge
            </h2>
            <ul className="mt-2 flex flex-col gap-3">
              {data.spiritShards !== null && (
                <li className="flex items-center gap-3">
                  <img src={SPIRIT_SHARD_ICON} alt="" className="size-10 rounded" />
                  <div>
                    <p className="font-semibold tabular-nums text-zinc-900 dark:text-slate-100">
                      {formatInt(data.spiritShards)} <span className="font-normal">éclats d’esprit</span>
                    </p>
                    <p className="text-sm text-zinc-500 dark:text-slate-400">soit {formatInt(data.spiritShards * 10)} pierres philosophales</p>
                  </div>
                </li>
              )}
              {data.bound.map((b) => (
                <li key={b.item.id} className="flex items-center gap-3">
                  <ItemIcon item={b.item} size="md" />
                  <p className="font-semibold tabular-nums text-zinc-900 dark:text-slate-100">
                    {formatInt(b.quantity)} <span className="font-normal">{b.item.name}</span>
                  </p>
                </li>
              ))}
            </ul>
          </section>
        )}
      </div>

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
                    {m.best.kind !== 'sell' && m.best.recipes[0] && (
                      <RecordLink href={recordPath(slug, m.best.recipes[0], m.best.promotions)} onClick={() => onRecord(m.best.recipes[0]!, m.best.promotions)} />
                    )}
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

import { useJson } from '../hooks/useJson'
import type { Sales } from '../http/types'
import { formatInt } from './format'
import { Coins } from './Coins'

const dateTime = (iso: string) =>
  new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

/**
 * Mes ventes réelles d'un matériau (docs/spec.md § 9), relevées toutes les
 * heures. Sans lien avec une promotion précise : les stocks se mélangent.
 */
export function SalesPanel({ slug, itemId, className = '' }: { slug: string; itemId: number; className?: string }) {
  const { data } = useJson<Sales>(`/api/profiles/${slug}/materials/${itemId}/sales`)
  if (!data) return null

  const muted = 'text-sm text-zinc-500 dark:text-slate-400'
  const synced = data.syncedAt ? ` Dernier relevé le ${dateTime(data.syncedAt)}.` : ''

  return (
    <section
      aria-labelledby="mes-ventes"
      className={`flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-zinc-200 dark:bg-slate-900 dark:ring-slate-800 ${className}`}
    >
      <h3 id="mes-ventes" className="font-semibold text-zinc-900 dark:text-slate-100">
        Mes ventes
      </h3>

      {!data.tracked && data.totals.count === 0 ? (
        <p className={muted}>Pour suivre tes ventes au comptoir, mets dans Réglages une clé avec le droit tradingpost.</p>
      ) : data.totals.count === 0 ? (
        <p className={muted}>Aucune vente de ce matériau relevée sur les 90 derniers jours.{synced}</p>
      ) : (
        <>
          <p className="text-sm">
            <strong className="tabular-nums">{formatInt(data.totals.quantity)} vendus</strong> en {formatInt(data.totals.count)} vente
            {data.totals.count > 1 ? 's' : ''} : <strong className="tabular-nums"><Coins value={data.totals.net} /> net</strong>{' '}
            <span className="text-zinc-500 dark:text-slate-400">(<Coins value={data.totals.gross} /> avant taxes)</span>
          </p>
          <div className="overflow-x-auto">
            <table className="w-full text-sm tabular-nums">
              <thead className="text-left text-zinc-500 dark:text-slate-400">
                <tr>
                  <th className="py-1 pr-4 font-normal">Vendu le</th>
                  <th className="py-1 pr-4 text-right font-normal">Quantité</th>
                  <th className="py-1 pr-4 text-right font-normal">Prix unitaire</th>
                  <th className="py-1 text-right font-normal">Net encaissé</th>
                </tr>
              </thead>
              <tbody>
                {data.sales.map((s) => (
                  <tr key={s.id} className="border-t border-zinc-100 dark:border-slate-800">
                    <td className="py-1 pr-4 whitespace-nowrap">{dateTime(s.purchased)}</td>
                    <td className="py-1 pr-4 text-right">{formatInt(s.quantity)}</td>
                    <td className="py-1 pr-4 text-right whitespace-nowrap"><Coins value={s.price} /></td>
                    <td className="py-1 text-right whitespace-nowrap"><Coins value={s.net} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className={muted}>
            {data.totals.count > data.sales.length ? `Les ${data.sales.length} plus récentes. ` : ''}Relevé toutes les heures.{synced}
          </p>
        </>
      )}
    </section>
  )
}

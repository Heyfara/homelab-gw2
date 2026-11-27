import type { Item, Prices } from '../http/types'
import { formatCoins } from './format'
import { ItemIcon } from './ItemIcon'

const cell = (value: number | null | undefined) => (value === null || value === undefined ? '—' : formatCoins(value))

/** Prix unitaires du comptoir pour les objets d'une recette (sans les objets liés au compte). */
export function PriceTable({ items, prices }: { items: Item[]; prices: Prices }) {
  const rows = items.filter((item, i) => prices[item.id] && items.findIndex((other) => other.id === item.id) === i)
  const fetchedAt = rows.map((item) => prices[item.id]!.fetchedAt).find(Boolean)

  return (
    <div className="flex flex-col gap-2">
      <div className="overflow-x-auto">
        <table aria-label="Prix du comptoir" className="w-full min-w-[40rem] text-sm">
          <thead className="text-left text-zinc-500 dark:text-slate-400">
            <tr>
              <th rowSpan={2} className="py-1 pr-3 font-normal">
                Par exemplaire
              </th>
              <th colSpan={2} className="px-3 py-1 text-center font-normal">
                Je vends, taxes déduites
              </th>
              <th colSpan={2} className="px-3 py-1 text-center font-normal">
                J’achète
              </th>
            </tr>
            <tr>
              <th className="px-3 py-1 text-right font-normal">immédiat</th>
              <th className="px-3 py-1 text-right font-normal">patient</th>
              <th className="px-3 py-1 text-right font-normal">immédiat</th>
              <th className="px-3 py-1 text-right font-normal">patient</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((item) => {
              const p = prices[item.id]!
              return (
                <tr key={item.id} className="border-t border-zinc-100 dark:border-slate-800">
                  <td className="py-1.5 pr-3">
                    <span className="flex items-center gap-2">
                      <ItemIcon item={item} />
                      {item.name}
                    </span>
                  </td>
                  <td className="px-3 py-1.5 text-right tabular-nums">{cell(p.sell.instant)}</td>
                  <td className="px-3 py-1.5 text-right tabular-nums">{cell(p.sell.patient)}</td>
                  <td className="px-3 py-1.5 text-right tabular-nums">{cell(p.buy.instant)}</td>
                  <td className="px-3 py-1.5 text-right tabular-nums">{cell(p.buy.patient)}</td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      <p className="text-xs text-zinc-500 dark:text-slate-400">
        Immédiat : vendre au meilleur ordre d’achat, acheter à la meilleure offre. Patient : mettre en vente 1 c sous la meilleure offre,
        poser un ordre 1 c au-dessus du meilleur ordre. Taxes : 5 % + 10 %, au moins 1 c chacune.
        {fetchedAt && ` Relevé à ${new Date(fetchedAt).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}, rafraîchi toutes les 5 minutes.`}
      </p>
    </div>
  )
}

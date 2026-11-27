import type { Item } from '../http/types'

export function ItemIcon({ item, size = 'sm' }: { item: Item; size?: 'sm' | 'md' }) {
  const dim = size === 'sm' ? 'size-6' : 'size-10'
  if (!item.icon) return <span className={`inline-block ${dim} rounded bg-zinc-200 dark:bg-slate-800`} aria-hidden="true" />
  return <img src={item.icon} alt="" className={`inline-block ${dim} rounded`} loading="lazy" />
}

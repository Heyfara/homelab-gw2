import type { ReactNode } from 'react'
import type { Profile } from '../http/types'

export type Tab = 'stock' | 'rendements' | 'promotions' | 'reglages'

const TABS: { id: Tab; label: string }[] = [
  { id: 'stock', label: 'Mon stock' },
  { id: 'rendements', label: 'Rendements' },
  { id: 'promotions', label: 'Mes promotions' },
  { id: 'reglages', label: 'Réglages' },
]

/** En-tête commun aux écrans d'un profil : titre, onglets, changement de profil. */
export function Shell({
  profile,
  tab,
  onNavigate,
  onChangeProfile,
  children,
}: {
  profile: Profile
  tab: Tab
  onNavigate: (path: string) => void
  onChangeProfile: () => void
  children: ReactNode
}) {
  return (
    <div className="mx-auto max-w-5xl p-4">
      <header className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-xl font-semibold text-zinc-900 dark:text-slate-100">Forge mystique · {profile.name}</h1>
        <button type="button" onClick={onChangeProfile} className="text-sm underline">
          Changer de profil
        </button>
        <nav className="flex w-full gap-1 border-b border-zinc-200 dark:border-slate-800">
          {TABS.map((t) => {
            const path = t.id === 'stock' ? `/${profile.slug}` : `/${profile.slug}/${t.id}`
            return (
              <a
                key={t.id}
                href={path}
                aria-current={tab === t.id ? 'page' : undefined}
                onClick={(e) => {
                  e.preventDefault()
                  onNavigate(path)
                }}
                className={`-mb-px border-b-2 px-3 py-2 text-sm ${tab === t.id ? 'border-(--color-yield) font-medium text-zinc-900 dark:text-slate-100' : 'border-transparent hover:text-zinc-900 dark:hover:text-slate-100'}`}
              >
                {t.label}
              </a>
            )
          })}
        </nav>
      </header>
      <main>{children}</main>
    </div>
  )
}

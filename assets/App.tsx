import { useEffect } from 'react'
import { usePath } from './hooks/usePath'
import { useProfiles } from './hooks/useProfiles'
import { ProfilePicker } from './layout/ProfilePicker'
import { Shell } from './layout/Shell'
import { MaterialPage } from './pages/MaterialPage'
import { ObservationsPage } from './pages/ObservationsPage'
import { RecipeDetailPage } from './pages/RecipeDetailPage'
import { RecipesPage } from './pages/RecipesPage'
import { SettingsPage } from './pages/SettingsPage'
import { StockPage } from './pages/StockPage'

const STORAGE_KEY = 'gw2.profile'

// Le stockage peut être indisponible (navigation privée) : on s'en passe.
const remembered = {
  get: () => {
    try {
      return localStorage.getItem(STORAGE_KEY)
    } catch {
      return null
    }
  },
  set: (slug: string | null) => {
    try {
      if (slug) localStorage.setItem(STORAGE_KEY, slug)
      else localStorage.removeItem(STORAGE_KEY)
    } catch {
      /* rien */
    }
  },
}

/** Quantité passée dans l'adresse (?quantite=610, depuis « Mon stock »). */
const initialQuantity = () => {
  const n = Number(new URLSearchParams(window.location.search).get('quantite'))
  return Number.isInteger(n) && n >= 1 ? n : undefined
}

/** Écrans : / (choix du profil), /:profil (son stock), /:profil/rendements(/:recette), /:profil/materiau/:id (options), /:profil/promotions(?recette=…), /:profil/reglages. */
export function App() {
  const [path, navigate] = usePath()
  const { profiles, error } = useProfiles()
  const [slug = null, page = null, recipeId = null] = path.split('?')[0]!.split('/').filter(Boolean)

  useEffect(() => {
    const last = remembered.get()
    if (!slug && last) navigate(`/${last}`, { replace: true })
  }, [slug, navigate])

  if (error) return <p className="p-4">Impossible de charger les profils.</p>
  if (!profiles) return null

  const toPicker = () => {
    remembered.set(null)
    navigate('/')
  }

  if (!slug) {
    return (
      <ProfilePicker
        profiles={profiles}
        onPick={(picked) => {
          remembered.set(picked)
          navigate(`/${picked}`)
        }}
      />
    )
  }

  const profile = profiles.find((p) => p.slug === slug)
  if (!profile) {
    return (
      <main className="mx-auto max-w-md p-4">
        <p>Profil inconnu : {slug}.</p>
        <button type="button" onClick={toPicker} className="mt-2 underline">
          Choisir un profil
        </button>
      </main>
    )
  }

  const tab = page === 'rendements' || page === 'promotions' || page === 'reglages' ? page : 'stock'
  const materialId = page === 'materiau' && recipeId && /^\d+$/.test(recipeId) ? Number(recipeId) : null
  const base = `/${profile.slug}/rendements`

  return (
    <Shell profile={profile} tab={tab} onNavigate={navigate} onChangeProfile={toPicker}>
      {tab === 'stock' && materialId && <MaterialPage key={materialId} slug={profile.slug} itemId={materialId} initialQuantity={initialQuantity()} />}
      {tab === 'stock' && !materialId && (
        <StockPage
          slug={profile.slug}
          onOpen={(itemId, quantity) => navigate(`/${profile.slug}/materiau/${itemId}?quantite=${quantity}`)}
          onSettings={() => navigate(`/${profile.slug}/reglages`)}
        />
      )}
      {tab === 'reglages' && <SettingsPage slug={profile.slug} />}
      {tab === 'promotions' && (
        <ObservationsPage slug={profile.slug} initialRecipe={new URLSearchParams(window.location.search).get('recette') ?? undefined} />
      )}
      {tab === 'rendements' && !recipeId && <RecipesPage onOpen={(id) => navigate(`${base}/${id}`)} />}
      {tab === 'rendements' && recipeId && <RecipeDetailPage
          key={recipeId}
          id={recipeId}
          onBack={() => navigate(base)}
          onCompare={(itemId) => navigate(`/${profile.slug}/materiau/${itemId}`)}
          onRecord={(id) => navigate(`/${profile.slug}/promotions?recette=${id}`)}
        />}
    </Shell>
  )
}

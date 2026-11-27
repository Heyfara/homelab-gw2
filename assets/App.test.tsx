import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { App } from './App'

import { longBoneOptions, woolRecipe } from './test-fixtures'

const profiles = [
  { slug: 'alice', name: 'Alice' },
  { slug: 'bob', name: 'Bob' },
]

beforeEach(() => {
  window.history.replaceState(null, '', '/')
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
    if (String(input) === '/api/profiles') return Response.json(profiles)
    if (String(input) === '/api/recipes') return Response.json([woolRecipe])
    return new Response(null, { status: 404 })
  })
})

describe('App', () => {
  it("propose les profils sur l'accueil", async () => {
    render(<App />)

    expect(await screen.findByRole('button', { name: 'Alice' })).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Bob' })).toBeTruthy()
  })

  it('ouvre le profil choisi et le retient pour la prochaine visite', async () => {
    render(<App />)

    fireEvent.click(await screen.findByRole('button', { name: 'Bob' }))

    expect(window.location.pathname).toBe('/bob')
    expect(await screen.findByRole('heading', { name: /Bob/ })).toBeTruthy()
    expect(localStorage.getItem('gw2.profile')).toBe('bob')
  })

  it('rouvre le dernier profil choisi', async () => {
    localStorage.setItem('gw2.profile', 'alice')

    render(<App />)

    expect(await screen.findByRole('heading', { name: /Alice/ })).toBeTruthy()
    expect(window.location.pathname).toBe('/alice')
  })

  it("signale un profil inconnu et renvoie vers l'accueil", async () => {
    window.history.replaceState(null, '', '/carole')

    render(<App />)

    expect(await screen.findByText(/Profil inconnu/)).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Choisir un profil/ }))
    expect(window.location.pathname).toBe('/')
  })

  it('passe de « Mon stock » aux rendements puis au détail d’une recette', async () => {
    window.history.replaceState(null, '', '/alice')
    render(<App />)

    fireEvent.click(await screen.findByRole('link', { name: 'Rendements' }))
    expect(window.location.pathname).toBe('/alice/rendements')

    fireEvent.click(await screen.findByRole('link', { name: /Chute de laine/ }))
    expect(window.location.pathname).toBe('/alice/rendements/jute-scrap-to-wool-scrap')
  })

  it('ouvre directement une adresse de recette', async () => {
    window.history.replaceState(null, '', '/alice/rendements/jute-scrap-to-wool-scrap')
    vi.mocked(fetch).mockImplementation(async (input) => {
      if (String(input) === '/api/profiles') return Response.json(profiles)
      if (String(input).startsWith('/api/recipes/jute-scrap-to-wool-scrap')) return Response.json({ recipe: woolRecipe, distribution: { ...woolRecipe.yield, promotions: 1, histogram: [] } })
      return new Response(null, { status: 404 })
    })

    render(<App />)

    expect(await screen.findByRole('heading', { name: 'Chute de jute → Chute de laine' })).toBeTruthy()
  })

  it('ouvre la comparaison des options d’un matériau', async () => {
    window.history.replaceState(null, '', '/alice/materiau/24341?quantite=610')
    vi.mocked(fetch).mockImplementation(async (input) => {
      if (String(input) === '/api/profiles') return Response.json(profiles)
      if (String(input).startsWith('/api/profiles/alice/materials/24341/options')) return Response.json(longBoneOptions())
      return new Response(null, { status: 404 })
    })

    render(<App />)

    expect(await screen.findByRole('heading', { name: 'Os long' })).toBeTruthy()
    expect(screen.getByRole('article', { name: /Promouvoir/ })).toBeTruthy()
    expect(vi.mocked(fetch).mock.calls.some(([u]) => String(u).includes('quantity=610'))).toBe(true)
  })

  it('ouvre les réglages du profil', async () => {
    window.history.replaceState(null, '', '/alice')
    vi.mocked(fetch).mockImplementation(async (input) => {
      if (String(input) === '/api/profiles') return Response.json(profiles)
      if (String(input) === '/api/profiles/alice/settings')
        return Response.json({ stoneValue: 0, crystalValue: 0, priceMode: 'instant', apiKey: null, requiredPermissions: ['account'] })
      return new Response(null, { status: 404 })
    })
    render(<App />)

    fireEvent.click(await screen.findByRole('link', { name: 'Réglages' }))

    expect(window.location.pathname).toBe('/alice/reglages')
    expect(await screen.findByRole('heading', { name: 'Clé GW2' })).toBeTruthy()
  })

  it('ouvre la saisie préremplie depuis le détail d’une recette', async () => {
    window.history.replaceState(null, '', '/alice/rendements/jute-scrap-to-wool-scrap')
    vi.mocked(fetch).mockImplementation(async (input) => {
      const url = String(input)
      if (url === '/api/profiles') return Response.json(profiles)
      if (url === '/api/recipes') return Response.json([woolRecipe])
      if (url === '/api/profiles/alice/observations') return Response.json([])
      if (url.startsWith('/api/recipes/jute-scrap-to-wool-scrap'))
        return Response.json({ recipe: woolRecipe, distribution: { ...woolRecipe.yield, promotions: 1, histogram: [] }, prices: null, pricesError: null })
      return new Response(null, { status: 404 })
    })
    render(<App />)

    fireEvent.click(await screen.findByRole('button', { name: /Saisir un résultat/ }))

    expect(window.location.pathname).toBe('/alice/promotions')
    expect(((await screen.findByLabelText('Recette')) as HTMLSelectElement).value).toBe('jute-scrap-to-wool-scrap')
  })
})

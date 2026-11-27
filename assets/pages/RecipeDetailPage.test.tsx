import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { distribution, woolPrices, woolRecipe } from '../test-fixtures'
import { RecipeDetailPage } from './RecipeDetailPage'

const fetchMock = () =>
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
    const url = new URL(String(input), 'http://localhost')
    if (url.pathname !== '/api/recipes/jute-scrap-to-wool-scrap') return new Response(null, { status: 404 })
    return Response.json({ recipe: woolRecipe, distribution: distribution(Number(url.searchParams.get('promotions'))), prices: woolPrices, pricesError: null })
  })

beforeEach(() => {
  fetchMock()
})

describe('RecipeDetailPage', () => {
  it('affiche la recette et la distribution pour 1 promotion', async () => {
    render(<RecipeDetailPage id="jute-scrap-to-wool-scrap" onBack={() => {}} />)

    expect(await screen.findByRole('heading', { name: 'Chute de jute → Chute de laine' })).toBeTruthy()
    expect(screen.getByText('Pierre philosophale')).toBeTruthy()
    expect(await screen.findByText(/112 mesures de cette recette/)).toBeTruthy()
    expect(screen.getByTestId('stat-median').textContent).toContain('86')
    expect(screen.getByTestId('stat-guaranteed').textContent).toContain('40')
  })

  it('recalcule pour le nombre de promotions choisi', async () => {
    render(<RecipeDetailPage id="jute-scrap-to-wool-scrap" onBack={() => {}} />)
    await screen.findByText(/112 mesures/)

    fireEvent.change(screen.getByLabelText('Nombre de promotions'), { target: { value: '10' } })

    await waitFor(() => expect(screen.getByTestId('stat-median').textContent).toContain('860'))
    expect(screen.getByTestId('stat-guaranteed').textContent).toContain('400')
    expect(screen.getByTestId('stat-median').textContent).toContain('86 par promotion')
  })

  it('montre l’histogramme et ses données en tableau', async () => {
    render(<RecipeDetailPage id="jute-scrap-to-wool-scrap" onBack={() => {}} />)

    const bars = await screen.findAllByTestId('histogram-bar')
    expect(bars).toHaveLength(3)
    fireEvent.mouseEnter(bars[1]!)
    expect(screen.getByRole('tooltip').textContent).toContain('83 à 87')
    expect(screen.getByRole('tooltip').textContent).toContain('60 %')
    expect(screen.getByRole('table', { name: 'Distribution simulée' })).toBeTruthy()
  })

  it('affiche les prix du comptoir, sans prix pour la pierre philosophale', async () => {
    render(<RecipeDetailPage id="jute-scrap-to-wool-scrap" onBack={() => {}} />)

    const table = await screen.findByRole('table', { name: 'Prix du comptoir' })
    const jute = within(table).getByRole('row', { name: /Chute de jute/ })
    expect(jute.textContent).toContain('3 c')
    expect(jute.textContent).toContain('9 c')
    expect(within(table).queryByRole('row', { name: /Pierre philosophale/ })).toBeNull()
  })

  it('signale des prix indisponibles', async () => {
    vi.mocked(fetch).mockImplementation(async () =>
      Response.json({ recipe: woolRecipe, distribution: distribution(1), prices: null, pricesError: 'Prix du comptoir indisponibles : API not active' }),
    )
    render(<RecipeDetailPage id="jute-scrap-to-wool-scrap" onBack={() => {}} />)

    expect(await screen.findByText(/Prix du comptoir indisponibles/)).toBeTruthy()
  })

  it('une classe d’une seule valeur se lit « 7 », pas « 7 à 7 »', async () => {
    vi.mocked(fetch).mockImplementation(async () =>
      Response.json({
        recipe: woolRecipe,
        distribution: { ...distribution(1), histogram: [{ from: 7, to: 7, count: 2 }, { from: 8, to: 8, count: 2 }] },
        prices: null,
        pricesError: null,
      }),
    )
    render(<RecipeDetailPage id="jute-scrap-to-wool-scrap" onBack={() => {}} />)

    fireEvent.mouseEnter((await screen.findAllByTestId('histogram-bar'))[0]!)
    expect(screen.getByRole('tooltip').textContent).toBe('7 : 50 % des mesures')
  })
})

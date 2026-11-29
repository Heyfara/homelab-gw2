import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ancientBoneRecipe, boneChipOptions, longBoneOptions, observation, woolRecipe } from '../test-fixtures'
import { MaterialPage } from './MaterialPage'

const urls: URL[] = []
const posts: unknown[] = []

beforeEach(() => {
  urls.length = 0
  posts.length = 0
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
    const url = new URL(String(input), 'http://localhost')
    if (url.pathname === '/api/recipes') return Response.json([woolRecipe, ancientBoneRecipe])
    if (url.pathname === '/api/profiles/alice/observations' && init?.method === 'POST') {
      posts.push(JSON.parse(String(init.body)))
      return Response.json(observation(2, 400, 1500), { status: 201 })
    }
    if (url.pathname.endsWith('/options')) urls.push(url)
    if (url.pathname === '/api/profiles/alice/materials/24341/options') {
      const mode = (url.searchParams.get('mode') ?? 'instant') as 'instant' | 'patient'
      return Response.json(longBoneOptions(mode, Number(url.searchParams.get('quantity'))))
    }
    if (url.pathname === '/api/profiles/alice/materials/24342/options') return Response.json(boneChipOptions)
    if (url.pathname.endsWith('/sales')) return Response.json({ tracked: true, syncedAt: null, totals: { count: 0, quantity: 0, gross: 0, net: 0 }, sales: [] })
    return new Response(null, { status: 404 })
  })
})

describe('MaterialPage', () => {
  it('compare les options et met en avant la recommandation', async () => {
    render(<MaterialPage slug="alice" itemId={24341} />)

    const recommended = await screen.findByRole('article', { name: /Promouvoir/ })
    expect(within(recommended).getByText('Recommandé')).toBeTruthy()
    expect(within(recommended).getByTestId('gain-median').textContent).toBe('+8 or 40 a 28 c')
    expect(within(recommended).getByRole('heading').textContent).toBe('Promouvoir en Os ancien')
    expect(within(recommended).getByText(/^20 promotions · utilise 1\s000 · donne ~408$/)).toBeTruthy()
    expect(recommended.textContent).toContain('100 × Os ancien')
    const stock = within(recommended).getByRole('list', { name: /^Pris dans ton stock/ })
    expect(within(stock).getAllByRole('listitem').map((li) => li.textContent)).toEqual([
      '20 × Os ancien3 or 72 a 20 c',
      '100 × Tas de poussière cristalline8 or 67 a',
      'Total12 or 39 a 20 c',
    ])
    expect(recommended.textContent).toContain('500 × Pierre philosophale')
    expect(screen.getByRole('article', { name: /Vendre/ }).textContent).toContain('13 or 67 a 9 c')
    expect(screen.getByRole('figure', { name: /Comparaison des options/ })).toBeTruthy()
  })

  it('place mes ventes à côté des cartes d’option', async () => {
    render(<MaterialPage slug="alice" itemId={24341} />)

    const sales = await screen.findByRole('region', { name: 'Mes ventes' })
    expect(sales.parentElement).toBe(screen.getByRole('article', { name: /Vendre/ }).parentElement)
  })

  it('saisit le résultat de la promotion recommandée sans quitter le détail', async () => {
    render(<MaterialPage slug="alice" itemId={24341} />)

    const form = await screen.findByRole('region', { name: 'Saisir un résultat' })
    const recipe = (await within(form).findByLabelText('Recette')) as HTMLSelectElement
    expect(recipe.value).toBe('large-bone-to-ancient-bone')
    expect(Array.from(recipe.options).map((o) => o.value)).toEqual(['large-bone-to-ancient-bone'])
    expect((within(form).getByLabelText('Promotions') as HTMLInputElement).value).toBe('20')

    fireEvent.change(within(form).getByLabelText('Quantité obtenue'), { target: { value: '400' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Enregistrer' }))

    await waitFor(() => expect(posts).toEqual([{ recipeId: 'large-bone-to-ancient-bone', promotions: 20, quantity: 400 }]))
    expect(await within(form).findByText(/^Enregistré, chanceux/)).toBeTruthy()
  })

  it('remplit la saisie depuis une carte d’option', async () => {
    render(<MaterialPage slug="alice" itemId={24341} />)

    const card = await screen.findByRole('article', { name: /Promouvoir/ })
    await screen.findByLabelText('Recette')
    fireEvent.click(within(card).getByRole('button', { name: 'Saisir le résultat' }))

    const form = screen.getByRole('region', { name: 'Saisir un résultat' })
    await waitFor(() => expect(document.activeElement).toBe(within(form).getByLabelText('Quantité obtenue')))
    expect((within(form).getByLabelText('Promotions') as HTMLInputElement).value).toBe('20')
    expect(within(screen.getByRole('article', { name: /Vendre/ })).queryByRole('button', { name: /Saisir/ })).toBeNull()
  })

  it('recalcule pour une autre quantité et un autre mode', async () => {
    render(<MaterialPage slug="alice" itemId={24341} />)
    await screen.findByRole('article', { name: /Promouvoir/ })

    fireEvent.change(screen.getByLabelText('Quantité'), { target: { value: '2500' } })
    await waitFor(() => expect(urls.at(-1)?.searchParams.get('quantity')).toBe('2500'))

    fireEvent.click(screen.getByRole('radio', { name: 'Patient' }))
    await waitFor(() => expect(urls.at(-1)?.searchParams.get('mode')).toBe('patient'))
    const card = screen.getByRole('article', { name: /Promouvoir/ })
    expect(await within(card).findByText((_, el) => el?.textContent === '25 or' && el.tagName === 'SPAN')).toBeTruthy()
  })

  it('explique une option impossible et signale les risques', async () => {
    render(<MaterialPage slug="alice" itemId={24342} />)

    expect(await screen.findByText('Il faut au moins 50 exemplaires pour une promotion.')).toBeTruthy()
    const chain = screen.getByRole('article', { name: /Enchaîner/ })
    expect(chain.textContent).toContain('1 fois sur 10')
    expect(chain.textContent).toContain('12 exemplaires')
    expect(within(chain).getByText('3 puis 3 à 4 promotions · utilise 150 · donne ~62')).toBeTruthy()
  })

  it('pas d’avertissement de risque pour une option qui perd déjà en médiane', async () => {
    const losing = { ...boneChipOptions, options: boneChipOptions.options.map((o) => (o.kind === 'chain' ? { ...o, gain: { p10: -9, median: -5, p90: -1 } } : o)) }
    vi.mocked(fetch).mockImplementation(async (input) => (String(input).includes('/options') ? Response.json(losing) : new Response(null, { status: 404 })))
    render(<MaterialPage slug="alice" itemId={24342} />)

    const chain = await screen.findByRole('article', { name: /Enchaîner/ })
    expect(chain.textContent).not.toContain('1 fois sur 10')
  })

  it('propose d’utiliser la quantité du stock', async () => {
    vi.mocked(fetch).mockImplementation(async (input) => {
      const url = new URL(String(input), 'http://localhost')
      if (url.pathname.endsWith('/options')) urls.push(url)
      if (!url.pathname.endsWith('/options')) return new Response(null, { status: 404 })
      return Response.json({ ...longBoneOptions('instant', Number(url.searchParams.get('quantity'))), owned: 610, stockFetchedAt: '2026-11-27T19:00:00+00:00' })
    })
    render(<MaterialPage slug="alice" itemId={24341} />)

    expect((await screen.findByText(/Tu en as/)).textContent).toContain('610')
    fireEvent.click(screen.getByRole('button', { name: 'Utiliser mon stock' }))

    await waitFor(() => expect(urls.at(-1)?.searchParams.get('quantity')).toBe('610'))
    expect((screen.getByLabelText('Quantité') as HTMLInputElement).value).toBe('610')
  })
})

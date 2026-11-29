import { fireEvent, render, screen, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { boneRecipe, platinumRecipe, woolRecipe } from '../test-fixtures'
import { RecipesPage } from './RecipesPage'

beforeEach(() => {
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) =>
    String(input) === '/api/recipes' ? Response.json([woolRecipe, platinumRecipe, boneRecipe]) : new Response(null, { status: 404 }),
  )
})

describe('RecipesPage', () => {
  it('regroupe les recettes par catégorie avec leur rendement', async () => {
    render(<RecipesPage onOpen={() => {}} />)

    const common = await screen.findByRole('region', { name: 'Matériaux de base' })
    const wool = within(common).getByRole('row', { name: /Chute de laine/ })
    expect(wool.textContent).toContain('250')
    expect(wool.textContent).toContain('76')
    expect(wool.textContent).toContain('112 mesures')
    expect(within(screen.getByRole('region', { name: 'Matériaux fins' })).getByRole('row', { name: /Éclat d’os/ }).textContent).toContain(
      '138 mesures du groupe',
    )
  })

  it('signale les recettes sans mesure', async () => {
    render(<RecipesPage onOpen={() => {}} />)

    const platinum = await screen.findByRole('row', { name: /Minerai de platine/ })
    expect(platinum.textContent).toContain('aucune mesure')
  })

  it('ouvre le détail d’une recette', async () => {
    const onOpen = vi.fn()
    render(<RecipesPage onOpen={onOpen} />)

    fireEvent.click(await screen.findByRole('link', { name: /Chute de laine/ }))

    expect(onOpen).toHaveBeenCalledWith('jute-scrap-to-wool-scrap')
  })
})

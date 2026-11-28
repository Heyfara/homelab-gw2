import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Observation } from '../http/types'
import { boneRecipe, observation, woolRecipe } from '../test-fixtures'
import { ObservationsPage } from './ObservationsPage'

let entries: Observation[]
const writes: { method: string; url: string; body: unknown }[] = []

beforeEach(() => {
  entries = [observation(1, 90, 1300)]
  writes.length = 0
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
    const url = String(input)
    const method = init?.method ?? 'GET'
    if (url === '/api/recipes') return Response.json([woolRecipe, boneRecipe])
    if (url === '/api/profiles/alice/observations' && method === 'GET') return Response.json(entries)
    const body = init?.body ? JSON.parse(String(init.body)) : null
    writes.push({ method, url, body })
    if (method === 'POST') {
      if (body.quantity < 40) return Response.json({ detail: 'Pour 1 promotion : au moins 40 (minimum garanti), au plus 250.' }, { status: 422 })
      const created = observation(2, body.quantity, -800)
      entries = [created, ...entries]
      return Response.json(created, { status: 201 })
    }
    if (method === 'PUT') {
      entries = entries.map((e) => (e.id === 1 ? { ...e, quantity: body.quantity } : e))
      return Response.json(entries.find((e) => e.id === 1))
    }
    if (method === 'DELETE') {
      entries = entries.filter((e) => e.id !== 1)
      return new Response(null, { status: 204 })
    }
    return new Response(null, { status: 404 })
  })
})

describe('ObservationsPage', () => {
  it('liste mes saisies avec profit réel, écart et totaux', async () => {
    render(<ObservationsPage slug="alice" />)

    const row = await screen.findByRole('row', { name: /Chute de laine/ })
    expect(row.textContent).toContain('90')
    expect(row.textContent).toContain('76')
    expect(row.textContent).toContain('8 a') // profit réel 800 c
    expect(row.textContent).toContain('+13 a') // chanceux
    expect(screen.getByText(/Profit réel total/).textContent).toContain('8 a')
  })

  it('enregistre une saisie, préremplie depuis une recette', async () => {
    render(<ObservationsPage slug="alice" initialRecipe="jute-scrap-to-wool-scrap" />)

    expect(((await screen.findByLabelText('Recette')) as HTMLSelectElement).value).toBe('jute-scrap-to-wool-scrap')
    fireEvent.change(screen.getByLabelText('Promotions'), { target: { value: '1' } })
    fireEvent.change(screen.getByLabelText('Quantité obtenue'), { target: { value: '60' } })
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    await waitFor(() => expect(writes[0]).toEqual({ method: 'POST', url: '/api/profiles/alice/observations', body: { recipeId: 'jute-scrap-to-wool-scrap', promotions: 1, quantity: 60 } }))
    expect(await screen.findByText((_, el) => el?.tagName === 'P' && /^Enregistré, malchanceux : −.+ par rapport à la médiane\.$/.test(el.textContent ?? ''))).toBeTruthy()
    expect(screen.getAllByRole('row', { name: /Chute de laine/ })).toHaveLength(2)
  })

  it('préremplit le nombre de promotions venu de « Mon stock »', async () => {
    render(<ObservationsPage slug="alice" initialRecipe="jute-scrap-to-wool-scrap" initialPromotions={25} />)

    expect(((await screen.findByLabelText('Recette')) as HTMLSelectElement).value).toBe('jute-scrap-to-wool-scrap')
    expect((screen.getByLabelText('Promotions') as HTMLInputElement).value).toBe('25')
  })

  it('affiche le refus du serveur', async () => {
    render(<ObservationsPage slug="alice" initialRecipe="jute-scrap-to-wool-scrap" />)

    fireEvent.change(await screen.findByLabelText('Quantité obtenue'), { target: { value: '10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(await screen.findByText(/au moins 40/)).toBeTruthy()
  })

  it('corrige et supprime une saisie', async () => {
    render(<ObservationsPage slug="alice" />)

    const row = await screen.findByRole('row', { name: /Chute de laine/ })
    fireEvent.click(within(row).getByRole('button', { name: 'Modifier' }))
    fireEvent.change(within(row).getByLabelText('Quantité obtenue'), { target: { value: '95' } })
    fireEvent.click(within(row).getByRole('button', { name: 'Valider' }))
    await waitFor(() => expect(writes.at(-1)).toEqual({ method: 'PUT', url: '/api/profiles/alice/observations/1', body: { promotions: 1, quantity: 95 } }))

    fireEvent.click(within(await screen.findByRole('row', { name: /Chute de laine/ })).getByRole('button', { name: 'Supprimer' }))
    await waitFor(() => expect(screen.queryByRole('row', { name: /Chute de laine/ })).toBeNull())
  })
})

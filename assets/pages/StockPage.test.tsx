import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { stockOverview } from '../test-fixtures'
import { StockPage } from './StockPage'

const urls: string[] = []

beforeEach(() => {
  urls.length = 0
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
    urls.push(String(input))
    return Response.json(stockOverview)
  })
})

describe('StockPage', () => {
  it('liste les matériaux avec leur meilleure option', async () => {
    const onOpen = vi.fn()
    render(<StockPage slug="alice" onOpen={onOpen} onSettings={() => {}} />)

    const row = await screen.findByRole('row', { name: /Os long/ })
    expect(within(row).getByText('Promouvoir en Os ancien')).toBeTruthy()
    expect(within(row).getByText(/^20 promotions · utilise 1\s000 · donne ~412$/)).toBeTruthy()
    expect(row.textContent).toContain('+1 or 63 a 89 c')
    expect(within(screen.getByRole('row', { name: /Chute de jute/ })).getByText('Vendre')).toBeTruthy()
    expect(screen.getByText(/Gain possible/).textContent).toContain('+1 or 63 a 89 c')
    expect(screen.getByText(/120 éclats d’esprit/)).toBeTruthy()
    expect(screen.getByText(/3 × Pierre philosophale/)).toBeTruthy()

    fireEvent.click(within(row).getByRole('link', { name: /Os long/ }))
    expect(onOpen).toHaveBeenCalledWith(24341, 1000)
  })

  it('signale les sources non lues et rafraîchit sur demande', async () => {
    render(<StockPage slug="alice" onOpen={() => {}} onSettings={() => {}} />)

    expect((await screen.findByText(/non lues/)).textContent).toContain('sacs des personnages')
    fireEvent.click(screen.getByRole('button', { name: 'Rafraîchir' }))

    await waitFor(() => expect(urls.at(-1)).toBe('/api/profiles/alice/stock?refresh=1'))
  })

  it('sans clé, renvoie vers les réglages', async () => {
    vi.mocked(fetch).mockImplementation(async () => Response.json({ ...stockOverview, hasKey: false, materials: [], bound: [] }))
    const onSettings = vi.fn()
    render(<StockPage slug="alice" onOpen={() => {}} onSettings={onSettings} />)

    fireEvent.click(await screen.findByRole('button', { name: /Ajouter ma clé GW2/ }))
    expect(onSettings).toHaveBeenCalled()
  })
})

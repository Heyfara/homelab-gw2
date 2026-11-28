import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { REFRESH_RETRY_MS, REFRESHING_HEADER } from '../http/refreshing'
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
    render(<StockPage slug="alice" onOpen={onOpen} onRecord={() => {}} onSettings={() => {}} />)

    const row = await screen.findByRole('row', { name: /Os long/ })
    expect(within(row).getByText('Promouvoir en Os ancien')).toBeTruthy()
    expect(within(row).getByText(/^20 promotions · utilise 1\s000 · donne ~412$/)).toBeTruthy()
    expect(row.textContent).toContain('+1 or 63 a 89 c')
    expect(within(screen.getByRole('row', { name: /Chute de jute/ })).getByText('Vendre')).toBeTruthy()
    const gain = screen.getByRole('region', { name: 'Gain possible' })
    expect(gain.textContent).toContain('+1 or 63 a 89 c')
    expect(gain.textContent).toContain('1 matériau sur 2 à promouvoir')
    const resources = screen.getByRole('region', { name: 'Pour la forge' })
    expect(resources.textContent).toMatch(/120\s*éclats d’esprit/)
    expect(resources.textContent).toMatch(/soit 1\s200 pierres philosophales/)
    expect(resources.textContent).toMatch(/3\s*Pierre philosophale/)
    expect(screen.getByRole('status').textContent).toMatch(/À jour · stock 19:00 · prix 18:58/)

    fireEvent.click(within(row).getByRole('link', { name: /Os long/ }))
    expect(onOpen).toHaveBeenCalledWith(24341, 1000)
    expect(within(screen.getByRole('row', { name: /Chute de jute/ })).queryByRole('link', { name: /Saisir/ })).toBeNull()
  })

  it('mène à la saisie du résultat de la promotion recommandée', async () => {
    const onRecord = vi.fn()
    render(<StockPage slug="alice" onOpen={() => {}} onRecord={onRecord} onSettings={() => {}} />)

    const link = within(await screen.findByRole('row', { name: /Os long/ })).getByRole('link', { name: 'Saisir le résultat' })
    expect(link.getAttribute('href')).toBe('/alice/promotions?recette=large-bone-to-ancient-bone&promotions=20')
    fireEvent.click(link)
    expect(onRecord).toHaveBeenCalledWith('large-bone-to-ancient-bone', 20)
  })

  it('signale les sources non lues et rafraîchit sur demande', async () => {
    render(<StockPage slug="alice" onOpen={() => {}} onRecord={() => {}} onSettings={() => {}} />)

    expect((await screen.findByText(/non lues/)).textContent).toContain('sacs des personnages')
    fireEvent.click(screen.getByRole('button', { name: 'Rafraîchir' }))

    await waitFor(() => expect(urls.at(-1)).toBe('/api/profiles/alice/stock?refresh=1'))
  })

  it('affiche le stock et les prix périmés puis les remplace une fois relus', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    const responses = [
      Response.json(stockOverview, { headers: { [REFRESHING_HEADER]: '1' } }),
      Response.json({ ...stockOverview, fetchedAt: '2026-11-27T19:10:00+00:00', pricesFetchedAt: '2026-11-27T19:10:00+00:00' }),
    ]
    vi.mocked(fetch).mockImplementation(async () => responses.shift()!)
    try {
      render(<StockPage slug="alice" onOpen={() => {}} onRecord={() => {}} onSettings={() => {}} />)

      expect((await screen.findByRole('status')).textContent).toMatch(/^Mise à jour…/)

      await act(() => vi.advanceTimersByTimeAsync(REFRESH_RETRY_MS))
      await waitFor(() => expect(screen.getByRole('status').textContent).toMatch(/^À jour · stock 19:10 · prix 19:10/))
      expect(fetch).toHaveBeenCalledTimes(2)
      expect(vi.mocked(fetch).mock.calls[1]![0]).toBe('/api/profiles/alice/stock')
    } finally {
      vi.useRealTimers()
    }
  })

  it('sans clé, renvoie vers les réglages', async () => {
    vi.mocked(fetch).mockImplementation(async () => Response.json({ ...stockOverview, hasKey: false, materials: [], bound: [] }))
    const onSettings = vi.fn()
    render(<StockPage slug="alice" onOpen={() => {}} onRecord={() => {}} onSettings={onSettings} />)

    fireEvent.click(await screen.findByRole('button', { name: /Ajouter ma clé GW2/ }))
    expect(onSettings).toHaveBeenCalled()
  })
})

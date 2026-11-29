import { render, screen, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import type { Sales } from '../http/types'
import { SalesPanel } from './SalesPanel'

const reply = (sales: Sales | null) =>
  vi.spyOn(globalThis, 'fetch').mockImplementation(async () => (sales ? Response.json(sales) : new Response(null, { status: 503 })))

const sales: Sales = {
  tracked: true,
  syncedAt: '2026-11-27T20:00:00+00:00',
  totals: { count: 2, quantity: 13, gross: 1206, net: 1020 },
  sales: [
    { id: 3004, quantity: 3, price: 2, net: 0, purchased: '2026-11-27T10:00:00+00:00' },
    { id: 3003, quantity: 10, price: 120, net: 1020, purchased: '2026-11-27T08:00:00+00:00' },
  ],
}

describe('SalesPanel', () => {
  it('résume et liste mes ventes', async () => {
    reply(sales)
    render(<SalesPanel slug="alice" itemId={24342} />)

    const panel = await screen.findByRole('region', { name: 'Mes ventes' })
    expect(panel.textContent).toContain('13 vendus')
    expect(panel.textContent).toContain('10 a 20 c net')
    const rows = within(panel).getAllByRole('row')
    expect(rows).toHaveLength(3)
    expect(rows[2]?.textContent).toContain('1 a 20 c')
    expect(rows[2]?.textContent).toContain('10 a 20 c')
    expect(vi.mocked(fetch).mock.calls[0]?.[0]).toBe('/api/profiles/alice/materials/24342/sales')
  })

  it('aucune vente encore relevée', async () => {
    reply({ ...sales, totals: { count: 0, quantity: 0, gross: 0, net: 0 }, sales: [] })
    render(<SalesPanel slug="alice" itemId={24342} />)

    expect(await screen.findByText(/Aucune vente de ce matériau/)).toBeTruthy()
  })

  it('invite à donner le droit tradingpost', async () => {
    reply({ ...sales, tracked: false, syncedAt: null, totals: { count: 0, quantity: 0, gross: 0, net: 0 }, sales: [] })
    render(<SalesPanel slug="alice" itemId={24342} />)

    expect(await screen.findByText(/droit tradingpost/)).toBeTruthy()
  })

  it('ne montre rien si les ventes sont indisponibles', async () => {
    reply(null)
    const { container } = render(<SalesPanel slug="alice" itemId={24342} />)

    await new Promise((r) => setTimeout(r, 10))
    expect(container.textContent).toBe('')
  })
})

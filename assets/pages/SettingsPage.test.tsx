import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Settings } from '../http/types'
import { SettingsPage } from './SettingsPage'

const base: Settings = {
  stoneValue: 0,
  crystalValue: 0,
  priceMode: 'instant',
  apiKey: null,
  requiredPermissions: ['account', 'inventories', 'characters', 'wallet', 'tradingpost'],
}
let current: Settings
const calls: { method: string; url: string; body: unknown }[] = []

beforeEach(() => {
  current = { ...base }
  calls.length = 0
  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
    const method = init?.method ?? 'GET'
    const body = init?.body ? JSON.parse(String(init.body)) : null
    calls.push({ method, url: String(input), body })
    if (String(input) === '/api/profiles/alice/settings') {
      if (method === 'PUT') current = { ...current, ...body }
      return Response.json(current)
    }
    if (String(input) === '/api/profiles/alice/api-key') {
      if (method === 'DELETE') {
        current = { ...current, apiKey: null }
        return new Response(null, { status: 204 })
      }
      if (body.apiKey === 'mauvaise') return Response.json({ detail: 'Clé GW2 refusée : Invalid access token' }, { status: 422 })
      current = { ...current, apiKey: { account: 'Alice.1234', permissions: ['account', 'wallet', 'tradingpost'], missing: ['inventories', 'characters'], updatedAt: '2026-11-27T19:00:00+00:00' } }
      return Response.json(current)
    }
    return new Response(null, { status: 404 })
  })
})

describe('SettingsPage', () => {
  it('explique comment créer la clé quand il n’y en a pas', async () => {
    render(<SettingsPage slug="alice" />)

    expect(await screen.findByText(/Aucune clé/)).toBeTruthy()
    expect(screen.getByRole('link', { name: /account.arena.net/ }).getAttribute('target')).toBe('_blank')
    expect(screen.getByText('inventories')).toBeTruthy()
  })

  it('enregistre une clé et signale les droits manquants', async () => {
    render(<SettingsPage slug="alice" />)

    fireEvent.change(await screen.findByLabelText('Clé d’API GW2'), { target: { value: 'bonne' } })
    fireEvent.click(screen.getByRole('button', { name: 'Vérifier et enregistrer' }))

    expect(await screen.findByText(/Alice\.1234/)).toBeTruthy()
    expect(screen.getByText(/Droits manquants/).textContent).toContain('inventories, characters')
    expect(calls.find((c) => c.method === 'PUT')?.body).toEqual({ apiKey: 'bonne' })
  })

  it('affiche le refus de l’API', async () => {
    render(<SettingsPage slug="alice" />)

    fireEvent.change(await screen.findByLabelText('Clé d’API GW2'), { target: { value: 'mauvaise' } })
    fireEvent.click(screen.getByRole('button', { name: 'Vérifier et enregistrer' }))

    expect(await screen.findByText(/Invalid access token/)).toBeTruthy()
  })

  it('enregistre la valeur des pierres et le mode de prix', async () => {
    render(<SettingsPage slug="alice" />)

    fireEvent.change(await screen.findByLabelText('Pierre philosophale (cuivres)'), { target: { value: '30' } })
    fireEvent.click(screen.getByRole('radio', { name: 'Patient' }))
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer les valeurs' }))

    await waitFor(() => expect(calls.at(-1)?.body).toEqual({ stoneValue: 30, crystalValue: 0, priceMode: 'patient' }))
    expect(await screen.findByText('Enregistré.')).toBeTruthy()
  })

  it('supprime la clé', async () => {
    current.apiKey = { account: 'Alice.1234', permissions: base.requiredPermissions, missing: [], updatedAt: '2026-11-27T19:00:00+00:00' }
    render(<SettingsPage slug="alice" />)

    fireEvent.click(await screen.findByRole('button', { name: 'Supprimer la clé' }))

    expect(await screen.findByText(/Aucune clé/)).toBeTruthy()
  })
})

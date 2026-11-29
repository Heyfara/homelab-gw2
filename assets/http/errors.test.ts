import { describe, expect, it } from 'vitest'
import { errorMessage } from './errors'

describe('errorMessage', () => {
  it('reprend le detail JSON de l’API', async () => {
    expect(await errorMessage(Response.json({ detail: 'API GW2 indisponible : délai dépassé' }, { status: 503 }))).toBe('API GW2 indisponible : délai dépassé')
  })

  it('se rabat sur le code HTTP quand la réponse n’est pas du JSON', async () => {
    const html = new Response('<!DOCTYPE html><html>…</html>', { status: 502, headers: { 'Content-Type': 'text/html' } })
    expect(await errorMessage(html)).toBe('Erreur 502')
  })
})

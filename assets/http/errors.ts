/**
 * Message d'une réponse en erreur : le `detail` JSON de l'API, sinon le code
 * HTTP (page HTML d'un proxy, 502/504 de nginx…).
 */
export async function errorMessage(response: Response): Promise<string> {
  const detail = await response
    .json()
    .then((d: { detail?: unknown }) => (typeof d?.detail === 'string' ? d.detail : undefined))
    .catch(() => undefined)

  return detail ?? `Erreur ${response.status}`
}

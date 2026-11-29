/** Écriture JSON (POST, PUT, DELETE) ; lève une Error avec le message de l'API en cas de refus. */
export async function send<T>(method: 'POST' | 'PUT' | 'DELETE', url: string, body?: unknown): Promise<T | null> {
  const response = await fetch(url, {
    method,
    headers: body === undefined ? undefined : { 'Content-Type': 'application/json' },
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  if (!response.ok) {
    const detail = await response
      .json()
      .then((d: { detail?: string }) => d.detail)
      .catch(() => undefined)
    throw new Error(detail ?? `Erreur ${response.status}`)
  }
  return response.status === 204 ? null : ((await response.json()) as T)
}

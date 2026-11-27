import { useEffect, useState } from 'react'

/**
 * Données JSON d'une URL. Les dernières données restent affichées pendant le
 * chargement d'une nouvelle URL (changement du nombre de promotions…).
 * url null : rien à charger.
 */
export function useJson<T>(url: string | null): { data: T | null; error: boolean; loading: boolean } {
  const [state, setState] = useState<{ data: T | null; error: boolean; loading: boolean }>({ data: null, error: false, loading: url !== null })

  useEffect(() => {
    if (url === null) return
    let cancelled = false
    setState((s) => ({ ...s, loading: true }))
    fetch(url)
      .then((r) => (r.ok ? (r.json() as Promise<T>) : Promise.reject(new Error(String(r.status)))))
      .then((data) => !cancelled && setState({ data, error: false, loading: false }))
      .catch(() => !cancelled && setState((s) => ({ ...s, error: true, loading: false })))
    return () => {
      cancelled = true
    }
  }, [url])

  return state
}

import { useEffect, useState } from 'react'
import { isRefreshing, REFRESH_RETRIES, REFRESH_RETRY_MS } from '../http/refreshing'

type State<T> = { data: T | null; error: boolean; loading: boolean; refreshing: boolean }

/**
 * Données JSON d'une URL. Les dernières données restent affichées pendant le
 * chargement d'une nouvelle URL (changement du nombre de promotions…).
 * Données en cours de relecture côté serveur : redemandées en silence
 * (refreshing vrai pendant l'attente). url null : rien à charger.
 */
export function useJson<T>(url: string | null): State<T> {
  const [state, setState] = useState<State<T>>({ data: null, error: false, loading: url !== null, refreshing: false })
  const [retry, setRetry] = useState({ url, attempt: 0 })
  const attempt = retry.url === url ? retry.attempt : 0

  useEffect(() => {
    if (url === null) return
    let cancelled = false
    let timer: ReturnType<typeof setTimeout> | undefined
    if (attempt === 0) setState((s) => ({ ...s, loading: true }))
    fetch(url)
      .then(async (r) => {
        if (!r.ok) throw new Error(String(r.status))
        const data = (await r.json()) as T
        if (cancelled) return
        const again = isRefreshing(r) && attempt < REFRESH_RETRIES
        setState({ data, error: false, loading: false, refreshing: again })
        if (again) timer = setTimeout(() => setRetry({ url, attempt: attempt + 1 }), REFRESH_RETRY_MS)
      })
      .catch(() => !cancelled && setState((s) => ({ ...s, error: attempt === 0, loading: false, refreshing: false })))
    return () => {
      cancelled = true
      clearTimeout(timer)
    }
  }, [url, attempt])

  return state
}

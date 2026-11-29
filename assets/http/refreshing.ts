/**
 * Données servies depuis un cache périmé pendant que le serveur les relit
 * après la réponse (BackgroundRefresh, docs/spec.md § 3) : le front redemande
 * l'URL quelques secondes plus tard, sans masquer ce qui est affiché.
 */
export const REFRESHING_HEADER = 'X-Gw2-Refreshing'
export const REFRESH_RETRY_MS = 3000
/** L'API GW2 met jusqu'à une dizaine de secondes ; au-delà, on attend la prochaine visite. */
export const REFRESH_RETRIES = 5

export function isRefreshing(response: Response): boolean {
  return response.headers.get(REFRESHING_HEADER) === '1'
}

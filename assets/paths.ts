/** Saisie du résultat d'une promotion, recette et nombre de promotions préremplis (« Mes promotions »). */
export function recordPath(slug: string, recipeId: string, promotions: number): string {
  return `/${slug}/promotions?recette=${encodeURIComponent(recipeId)}&promotions=${promotions}`
}

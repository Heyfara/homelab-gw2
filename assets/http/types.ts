/** Reflète ProfileController (GET /api/profiles). */
export type Profile = {
  slug: string
  name: string
}

/** Reflète ItemNames::describe(). */
export type Item = {
  id: number
  name: string
  icon: string | null
  tier: number | null
}

/** recipe : mesures de la recette ; group : de son groupe ; none : minimum garanti seul. */
export type YieldSource = 'recipe' | 'group' | 'none'

/** Totaux pour k promotions (RecipePresenter::summary). */
export type YieldSummary = {
  source: YieldSource
  measures: number
  guaranteed: number
  p10: number
  median: number
  p90: number
  /** Rendement moyen par promotion. */
  mean: number
}

/** Reflète RecipePresenter::recipe() (GET /api/recipes). */
export type Recipe = {
  id: string
  output: Item
  input: Item
  inputQuantity: number
  family: string
  category: 'common' | 'refined' | 'fine'
  tierFrom: number
  minimum: number
  yieldGroup: string
  ingredients: { item: Item; quantity: number }[]
  /** Pour une promotion. */
  yield: YieldSummary
}

export type HistogramBin = { from: number; to: number; count: number }

/** Reflète RecipePresenter::distribution(). */
export type Distribution = YieldSummary & {
  promotions: number
  histogram: HistogramBin[]
}

/** GET /api/recipes/{id}?promotions=k */
export type RecipeDetail = { recipe: Recipe; distribution: Distribution }

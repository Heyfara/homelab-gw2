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

/** Prix unitaires en cuivres (RecipePresenter::prices) ; null : carnet trop mince. */
export type Price = {
  bestBuy: number | null
  bestSell: number | null
  /** Ce que rapporte la vente d'un exemplaire, taxes déduites. */
  sell: { instant: number | null; patient: number | null }
  /** Ce que coûte l'achat d'un exemplaire. */
  buy: { instant: number | null; patient: number | null }
  fetchedAt: string | null
}

/** Par id d'objet ; les objets liés au compte n'y figurent pas. */
export type Prices = Record<number, Price>

/** GET /api/recipes/{id}?promotions=k */
export type RecipeDetail = {
  recipe: Recipe
  distribution: Distribution
  prices: Prices | null
  pricesError: string | null
}

export type PriceMode = 'instant' | 'patient'
export type ValueRange = { p10: number; median: number; p90: number }
export type Purchase = { item: Item; quantity: number; cost: number }

/** Reflète OptionPresenter::option(). Montants en cuivres. */
export type Option = {
  kind: 'sell' | 'promote' | 'chain'
  recipes: { id: string; input: Item; output: Item; inputQuantity: number }[]
  promotions: number
  available: boolean
  unavailableReason: string | null
  /** Ce que rapporte l'option. */
  value: ValueRange
  /** Valeur − « vendre ». */
  gain: ValueRange
  /** Enchaîner : nombre de 2es promotions. */
  secondPromotions: ValueRange | null
  purchases: Purchase[]
  /** Pierres et cristaux (cost = valeur réglée dans le profil). */
  bound: Purchase[]
  /** Autres ingrédients pris dans le stock (cost = ce qu'ils rapporteraient vendus). */
  fromStock: Purchase[]
  unfilled: number
  riskierThanSelling: boolean
  /** Exemplaires du matériau de départ utilisés (promotions × quantité de départ ; vendre : tous). */
  inputUsed: number
  /** Exemplaires du produit final obtenus (enchaîner : ceux de la 2de étape). */
  outputQuantity: ValueRange | null
}

/** GET /api/profiles/{slug}/materials/{id}/options (OptionPresenter::comparison). */
export type OptionsComparison = {
  material: Item
  quantity: number
  mode: PriceMode
  pricesFetchedAt: string | null
  /** Index de l'option recommandée. */
  recommended: number
  options: Option[]
  /** Quantité possédée (stock du compte), null sans clé GW2. */
  owned: number | null
  /** Détail de owned par source (comme StockMaterial.sources). */
  ownedSources: Record<string, number> | null
  stockFetchedAt: string | null
}

/** Reflète SettingsPresenter::present() (GET/PUT /api/profiles/{slug}/settings). */
export type Settings = {
  stoneValue: number
  crystalValue: number
  priceMode: PriceMode
  /** La clé elle-même n'est jamais renvoyée. */
  apiKey: { account: string; permissions: string[]; missing: string[]; updatedAt: string } | null
  requiredPermissions: string[]
}

/** Une ligne de « Mon stock » (StockOverview::build). */
export type StockMaterial = {
  item: Item
  quantity: number
  /** Quantité par source : materials, bank, shared, characters, delivery, guild (coffres des guildes dirigées). */
  sources: Record<string, number>
  sellValue: number
  best: {
    kind: Option['kind']
    recipes: string[]
    outputs: Item[]
    promotions: number
    secondPromotions: ValueRange | null
    inputUsed: number
    /** Médiane du produit final obtenu. */
    outputQuantity: number | null
    value: number
    gain: number
    riskierThanSelling: boolean
  }
}

/** GET /api/profiles/{slug}/stock */
export type StockOverview = {
  hasKey: boolean
  fetchedAt: string | null
  /** Relevé du plus ancien carnet de prix utilisé. */
  pricesFetchedAt: string | null
  /** Sources non lues faute de droit sur la clé. */
  skipped: string[]
  spiritShards: number | null
  materials: StockMaterial[]
  bound: { item: Item; quantity: number }[]
}

/** Reflète ObservationController::present(). Montants en cuivres. */
export type Observation = {
  id: number
  recipeId: string
  recipe: { id: string; input: Item; output: Item; inputQuantity: number; minimum: number }
  promotions: number
  quantity: number
  /** Médiane attendue au moment de la saisie. */
  expectedQuantity: number | null
  observedAt: string
  priceMode: PriceMode
  /** Produits vendus − ingrédients consommés, aux prix figés à la saisie. */
  profit: number
  expectedProfit: number
  /** profit − expectedProfit : chanceux (> 0) ou malchanceux. */
  luck: number
}

/** Reflète SalesController : ventes réelles d'un matériau. Montants en cuivres. */
export type Sales = {
  /** La clé du profil a le droit tradingpost : les ventes sont relevées. */
  tracked: boolean
  /** Dernier relevé réussi (app:sales:sync), ISO 8601. */
  syncedAt: string | null
  totals: { count: number; quantity: number; gross: number; net: number }
  /** Les plus récentes d'abord (20 au plus). */
  sales: { id: number; quantity: number; price: number; net: number; purchased: string }[]
}

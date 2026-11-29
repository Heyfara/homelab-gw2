import type { Distribution, Observation, OptionsComparison, Prices, Recipe, StockOverview } from './http/types'

const item = (id: number, name: string, tier: number | null) => ({ id, name, icon: `https://render/${id}.png`, tier })

export const woolRecipe: Recipe = {
  id: 'jute-scrap-to-wool-scrap',
  output: item(19739, 'Chute de laine', 2),
  input: item(19718, 'Chute de jute', 1),
  inputQuantity: 250,
  family: 'cloth-scrap',
  category: 'common',
  tierFrom: 1,
  minimum: 40,
  yieldGroup: '250x40',
  ingredients: [
    { item: item(19718, 'Chute de jute', 1), quantity: 250 },
    { item: item(19739, 'Chute de laine', 2), quantity: 1 },
    { item: item(24273, 'Tas de poussière scintillante', 2), quantity: 5 },
    { item: item(20796, 'Pierre philosophale', null), quantity: 1 },
  ],
  yield: { source: 'recipe', measures: 112, guaranteed: 40, p10: 50, median: 76, p90: 140, mean: 87.3 },
}

export const platinumRecipe: Recipe = {
  ...woolRecipe,
  id: 'iron-ore-to-platinum-ore',
  output: item(19702, 'Minerai de platine', 4),
  input: item(19699, 'Minerai de fer', 2),
  family: 'ore',
  tierFrom: 3,
  minimum: 20,
  yieldGroup: '250x20',
  yield: { source: 'none', measures: 0, guaranteed: 20, p10: 20, median: 20, p90: 20, mean: 20 },
}

export const boneRecipe: Recipe = {
  ...woolRecipe,
  id: 'bone-chip-to-bone-shard',
  output: item(24343, 'Éclat d’os', 2),
  input: item(24342, 'Fragment d’os', 1),
  inputQuantity: 50,
  family: 'bone',
  category: 'fine',
  minimum: 7,
  yieldGroup: '50x7',
  yield: { source: 'group', measures: 138, guaranteed: 7, p10: 10, median: 15, p90: 32, mean: 18.7 },
}

export const distribution = (promotions: number): Distribution => ({
  promotions,
  source: 'recipe',
  measures: 112,
  guaranteed: 40 * promotions,
  p10: 80 * promotions,
  median: 86 * promotions,
  p90: 93 * promotions,
  mean: 87.3,
  histogram: [
    { from: 78 * promotions, to: 82 * promotions, count: 1000 },
    { from: 83 * promotions, to: 87 * promotions, count: 3000 },
    { from: 88 * promotions, to: 92 * promotions, count: 1000 },
  ],
})

const price = (b: number, a: number, sellInstant: number, sellPatient: number) => ({
  bestBuy: b,
  bestSell: a,
  sell: { instant: sellInstant, patient: sellPatient },
  buy: { instant: a, patient: b + 1 },
  fetchedAt: '2026-11-27T17:49:44+00:00',
})

/** Prix réels relevés le 2026-11-27 (jute 5/12 c : arrondis des taxes). */
export const woolPrices: Prices = {
  19718: price(5, 12, 3, 9),
  19739: price(16, 20, 13, 16),
  24273: price(193, 194, 164, 164),
}

const bone = (id: number, name: string, tier: number | null) => ({ id, name, icon: null, tier })
const longBone = bone(24341, 'Os long', 5)
const ancientBone = bone(24358, 'Os ancien', 6)

export const ancientBoneRecipe: Recipe = {
  ...boneRecipe,
  id: 'large-bone-to-ancient-bone',
  input: longBone,
  output: ancientBone,
  tierFrom: 5,
  minimum: 5,
  yieldGroup: '50x5',
}

/** Os longs : promouvoir rapporte, réponse de /api/profiles/{slug}/materials/{id}/options. */
export const longBoneOptions = (mode: 'instant' | 'patient' = 'instant', quantity = 5000): OptionsComparison => ({
  material: longBone,
  quantity,
  mode,
  pricesFetchedAt: '2026-11-27T18:10:00+00:00',
  owned: null,
  ownedSources: null,
  stockFetchedAt: null,
  recommended: 1,
  options: [
    {
      kind: 'sell', recipes: [], promotions: 0, available: true, unavailableReason: null,
      value: { p10: 136709, median: 136709, p90: 136709 }, gain: { p10: 0, median: 0, p90: 0 },
      secondPromotions: null, purchases: [], bound: [], fromStock: [], unfilled: 0, riskierThanSelling: false, inputUsed: quantity, outputQuantity: null,
    },
    {
      kind: 'promote', recipes: [{ id: 'large-bone-to-ancient-bone', input: longBone, output: ancientBone, inputQuantity: 50 }],
      promotions: quantity / 50, available: true, unavailableReason: null,
      value: { p10: 188445, median: mode === 'instant' ? 220737 : 250000, p90: 251625 }, gain: { p10: 51736, median: 84028, p90: 114916 },
      secondPromotions: null,
      purchases: [{ item: ancientBone, quantity: 100, cost: 186100 }, { item: bone(24277, 'Tas de poussière cristalline', 6), quantity: 500, cost: 548461 }],
      bound: [{ item: bone(20796, 'Pierre philosophale', null), quantity: 500, cost: 0 }],
      fromStock: [{ item: ancientBone, quantity: 20, cost: 37220 }, { item: bone(24277, 'Tas de poussière cristalline', 6), quantity: 100, cost: 86700 }],
      unfilled: 0, riskierThanSelling: false, inputUsed: quantity, outputQuantity: { p10: quantity * 2 / 5, median: quantity * 2 / 5 + 8, p90: quantity / 2 },
    },
  ],
})

export const boneChipOptions: OptionsComparison = {
  ...longBoneOptions(),
  material: bone(24342, 'Bout d’os', 1),
  quantity: 30,
  recommended: 0,
  options: [
    { ...longBoneOptions().options[0]!, value: { p10: 90, median: 90, p90: 90 } },
    {
      ...longBoneOptions().options[1]!, available: false, unavailableReason: 'Il faut au moins 50 exemplaires pour une promotion.',
      value: { p10: 0, median: 0, p90: 0 }, gain: { p10: 0, median: 0, p90: 0 }, purchases: [], bound: [], fromStock: [], promotions: 0,
    },
    {
      kind: 'chain', recipes: [], promotions: 3, available: true, unavailableReason: null,
      value: { p10: -12738, median: 500, p90: 3919 }, gain: { p10: -12828, median: 410, p90: 3829 },
      secondPromotions: { p10: 3, median: 3, p90: 4 }, purchases: [], bound: [], fromStock: [], unfilled: 12, riskierThanSelling: true,
      inputUsed: 150, outputQuantity: { p10: 50, median: 62, p90: 70 },
    },
  ],
}

const icon = (id: number, name: string, tier: number | null) => ({ id, name, icon: null, tier })

/** Réponse de /api/profiles/{slug}/stock. */
export const stockOverview: StockOverview = {
  hasKey: true,
  fetchedAt: '2026-11-27T19:00:00+00:00',
  pricesFetchedAt: '2026-11-27T18:58:00+00:00',
  skipped: ['characters'],
  spiritShards: 120,
  materials: [
    {
      item: icon(24341, 'Os long', 5), quantity: 1000, sources: { materials: 1000 }, sellValue: 28000,
      best: { kind: 'promote', recipes: ['large-bone-to-ancient-bone'], outputs: [icon(24358, 'Os ancien', 6)], promotions: 20, secondPromotions: null, inputUsed: 1000, outputQuantity: 412, value: 44389, gain: 16389, riskierThanSelling: false },
    },
    {
      item: icon(19718, 'Chute de jute', 1), quantity: 2500, sources: { materials: 2500 }, sellValue: 7500,
      best: { kind: 'sell', recipes: [], outputs: [], promotions: 0, secondPromotions: null, inputUsed: 2500, outputQuantity: null, value: 7500, gain: 0, riskierThanSelling: false },
    },
  ],
  bound: [{ item: icon(20796, 'Pierre philosophale', null), quantity: 3 }],
}

export const observation = (id: number, quantity: number, luck: number): Observation => ({
  id,
  recipeId: woolRecipe.id,
  recipe: { id: woolRecipe.id, input: woolRecipe.input, output: woolRecipe.output, inputQuantity: 250, minimum: 40 },
  promotions: 1,
  quantity,
  expectedQuantity: 76,
  observedAt: '2026-11-27T20:00:00+00:00',
  priceMode: 'instant',
  profit: -500 + luck,
  expectedProfit: -500,
  luck,
})

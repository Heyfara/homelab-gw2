import type { Distribution, Prices, Recipe } from './http/types'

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

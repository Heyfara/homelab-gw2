<?php

namespace App\Controller;

use App\Catalog\Catalog;
use App\Promotion\RecipePresenter;
use App\Promotion\Simulator;
use App\Promotion\YieldRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class RecipeListController
{
    /** Toutes les recettes, avec le rendement d'une promotion. */
    #[Route('/api/recipes', methods: ['GET'])]
    public function __invoke(Catalog $catalog, YieldRepository $yields, Simulator $simulator, RecipePresenter $presenter): JsonResponse
    {
        $samples = $yields->all();

        return new JsonResponse(array_map(
            static fn ($recipe): array => $presenter->recipe($recipe, $simulator->simulate($samples[$recipe->id], 1)),
            $catalog->recipes(),
        ));
    }
}

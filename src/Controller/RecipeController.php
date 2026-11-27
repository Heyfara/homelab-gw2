<?php

namespace App\Controller;

use App\Catalog\Catalog;
use App\Promotion\RecipePresenter;
use App\Promotion\Simulator;
use App\Promotion\YieldRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class RecipeController
{
    public const int MAX_PROMOTIONS = 1000;

    /** Une recette et la distribution du total pour k promotions. */
    #[Route('/api/recipes/{id}', methods: ['GET'], requirements: ['id' => '[a-z0-9-]+'])]
    public function __invoke(
        string $id,
        Catalog $catalog,
        YieldRepository $yields,
        Simulator $simulator,
        RecipePresenter $presenter,
        #[MapQueryParameter] int $promotions = 1,
    ): JsonResponse {
        try {
            $recipe = $catalog->recipe($id);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        if ($promotions < 1 || $promotions > self::MAX_PROMOTIONS) {
            throw new BadRequestHttpException(\sprintf('Nombre de promotions entre 1 et %d.', self::MAX_PROMOTIONS));
        }

        $samples = $yields->samples($id);

        return new JsonResponse([
            'recipe' => $presenter->recipe($recipe, $simulator->simulate($samples, 1)),
            'distribution' => $presenter->distribution($simulator->simulate($samples, $promotions)),
        ]);
    }
}

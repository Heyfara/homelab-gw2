<?php

namespace App\Controller;

use App\Catalog\Catalog;
use App\Profile\ApiKeyVault;
use App\Profile\Profiles;
use App\Sales\SalesRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class SalesController
{
    /** Mes ventes réelles d'un matériau (docs/spec.md § 9), relevées par app:sales:sync. */
    #[Route('/api/profiles/{slug}/materials/{itemId}/sales', methods: ['GET'], requirements: ['itemId' => '\d+'])]
    public function __invoke(string $slug, int $itemId, Profiles $profiles, Catalog $catalog, ApiKeyVault $vault, SalesRepository $sales): JsonResponse
    {
        if (null === $profiles->get($slug)) {
            throw new NotFoundHttpException(\sprintf('Profil « %s » inconnu.', $slug));
        }
        if (!$catalog->hasItem($itemId)) {
            throw new NotFoundHttpException(\sprintf('Objet %d absent du catalogue.', $itemId));
        }

        return new JsonResponse([
            'tracked' => \in_array('tradingpost', $vault->describe($slug)['permissions'] ?? [], true),
            'syncedAt' => $sales->syncedAt($slug),
            ...$sales->summary($slug, $itemId),
        ]);
    }
}

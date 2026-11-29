<?php

namespace App\Controller;

use App\Gw2\InvalidApiKeyException;
use App\Profile\Profiles;
use App\Stock\StockOverview;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class StockController
{
    /** « Mon stock » : matériaux promouvables possédés et leur meilleure option. */
    #[Route('/api/profiles/{slug}/stock', methods: ['GET'])]
    public function stock(string $slug, Profiles $profiles, StockOverview $overview, #[MapQueryParameter] bool $refresh = false): JsonResponse
    {
        return self::guard($profiles, $slug, static fn (): JsonResponse => new JsonResponse($overview->build($slug, $refresh)));
    }

    /**
     * Meilleures options du stock pour la carte gw2-forge de homelab-dashboard
     * (docs/spec.md § 8) : seulement celles qui rapportent plus que vendre.
     */
    #[Route('/api/profiles/{slug}/top', methods: ['GET'])]
    public function top(string $slug, Profiles $profiles, StockOverview $overview, #[MapQueryParameter] int $limit = 5): JsonResponse
    {
        return self::guard($profiles, $slug, static function () use ($slug, $overview, $limit): JsonResponse {
            $data = $overview->build($slug);
            $items = array_values(array_filter($data['materials'], static fn (array $m): bool => $m['best']['gain'] > 0));

            return new JsonResponse([
                'fetchedAt' => $data['fetchedAt'],
                'items' => array_map(static fn (array $m): array => [
                    'item' => $m['item'],
                    'quantity' => $m['quantity'],
                    'kind' => $m['best']['kind'],
                    'outputs' => $m['best']['outputs'],
                    'gain' => $m['best']['gain'],
                    'path' => \sprintf('/%s/materiau/%d?quantite=%d', $slug, $m['item']['id'], $m['quantity']),
                ], \array_slice($items, 0, max(1, min(20, $limit)))),
            ]);
        });
    }

    /** @param callable(): JsonResponse $build */
    private static function guard(Profiles $profiles, string $slug, callable $build): JsonResponse
    {
        if (null === $profiles->get($slug)) {
            throw new NotFoundHttpException(\sprintf('Profil « %s » inconnu.', $slug));
        }
        try {
            return $build();
        } catch (InvalidApiKeyException $e) {
            return new JsonResponse(['detail' => $e->getMessage().'. Remplace la clé dans Réglages.'], 409);
        } catch (\RuntimeException|ExceptionInterface $e) {
            throw new ServiceUnavailableHttpException(null, 'API GW2 indisponible : '.$e->getMessage(), $e);
        }
    }
}

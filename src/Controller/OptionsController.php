<?php

namespace App\Controller;

use App\Catalog\Catalog;
use App\Market\PriceMode;
use App\Profile\ProfileSettingsRepository;
use App\Profile\Profiles;
use App\Promotion\OptionCalculator;
use App\Promotion\OptionPresenter;
use App\Stock\ProfileStock;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class OptionsController
{
    public const int MAX_QUANTITY = 1_000_000;
    public const int MAX_PROMOTIONS = 1000;

    /** Vendre, promouvoir ou enchaîner, pour N exemplaires d'un matériau (docs/spec.md § 4). */
    #[Route('/api/profiles/{slug}/materials/{itemId}/options', methods: ['GET'], requirements: ['itemId' => '\d+'])]
    public function __invoke(
        string $slug,
        int $itemId,
        Profiles $profiles,
        Catalog $catalog,
        ProfileSettingsRepository $settings,
        OptionCalculator $calculator,
        OptionPresenter $presenter,
        ProfileStock $stocks,
        #[MapQueryParameter] int $quantity,
        #[MapQueryParameter] ?int $promotions = null,
        #[MapQueryParameter] ?string $mode = null,
    ): JsonResponse {
        if (null === $profiles->get($slug)) {
            throw new NotFoundHttpException(\sprintf('Profil « %s » inconnu.', $slug));
        }
        if (!$catalog->hasItem($itemId) || $catalog->item($itemId)->bound) {
            throw new NotFoundHttpException(\sprintf('Matériau %d absent du catalogue.', $itemId));
        }
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw new BadRequestHttpException(\sprintf('Quantité entre 1 et %d.', self::MAX_QUANTITY));
        }
        if (null !== $promotions && ($promotions < 1 || $promotions > self::MAX_PROMOTIONS)) {
            throw new BadRequestHttpException(\sprintf('Nombre de promotions entre 1 et %d.', self::MAX_PROMOTIONS));
        }
        $priceMode = null === $mode ? null : (PriceMode::tryFrom($mode) ?? throw new BadRequestHttpException('Mode de prix : instant ou patient.'));

        try {
            // Avec une clé, les autres ingrédients possédés comptent à leur prix de vente.
            $stock = $stocks->get($slug);
            $comparison = $calculator->compare($itemId, $quantity, $settings->get($slug), $stock?->holdings(), $promotions, $priceMode);
        } catch (\RuntimeException|ExceptionInterface $e) {
            throw new ServiceUnavailableHttpException(null, 'API GW2 indisponible : '.$e->getMessage(), $e);
        }

        return new JsonResponse([
            ...$presenter->comparison($comparison),
            'owned' => $stock?->quantity($itemId),
            'ownedSources' => null === $stock ? null : (object) ($stock->items[$itemId] ?? []),
            'stockFetchedAt' => $stock?->fetchedAt,
        ]);
    }
}

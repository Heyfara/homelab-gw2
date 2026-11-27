<?php

namespace App\Controller;

use App\Market\PriceMode;
use App\Profile\ProfileSettings;
use App\Profile\ProfileSettingsRepository;
use App\Profile\Profiles;
use App\Profile\SettingsPresenter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class SettingsController
{
    use SameSiteWrites;

    private const int MAX_VALUE = 100_000_000;

    #[Route('/api/profiles/{slug}/settings', methods: ['GET'])]
    public function show(string $slug, Profiles $profiles, SettingsPresenter $presenter): JsonResponse
    {
        self::profile($profiles, $slug);

        return new JsonResponse($presenter->present($slug));
    }

    /** Corps : {stoneValue, crystalValue, priceMode}, valeurs en cuivres. */
    #[Route('/api/profiles/{slug}/settings', methods: ['PUT'])]
    public function update(string $slug, Request $request, Profiles $profiles, ProfileSettingsRepository $settings, SettingsPresenter $presenter): JsonResponse
    {
        self::profile($profiles, $slug);
        self::sameSiteOnly($request);
        self::jsonOnly($request, '{stoneValue, crystalValue, priceMode}');

        $body = $request->toArray();
        $value = static fn (string $key): ?int => \is_int($body[$key] ?? null) && $body[$key] >= 0 && $body[$key] <= self::MAX_VALUE ? $body[$key] : null;
        $stone = $value('stoneValue');
        $crystal = $value('crystalValue');
        $mode = PriceMode::tryFrom((string) ($body['priceMode'] ?? ''));
        if (null === $stone || null === $crystal || null === $mode) {
            return new JsonResponse(['detail' => 'Valeurs en cuivres entières et positives, mode « instant » ou « patient ».'], 422);
        }

        $settings->save($slug, new ProfileSettings($stone, $crystal, $mode));

        return new JsonResponse($presenter->present($slug));
    }

    private static function profile(Profiles $profiles, string $slug): void
    {
        if (null === $profiles->get($slug)) {
            throw new NotFoundHttpException(\sprintf('Profil « %s » inconnu.', $slug));
        }
    }
}

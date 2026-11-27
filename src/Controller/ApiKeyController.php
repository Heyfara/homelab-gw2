<?php

namespace App\Controller;

use App\Gw2\Gw2Api;
use App\Gw2\InvalidApiKeyException;
use App\Profile\ApiKeyVault;
use App\Profile\Profiles;
use App\Profile\SettingsPresenter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Clé GW2 d'un profil : vérifiée auprès de l'API avant d'être enregistrée (chiffrée). */
final class ApiKeyController
{
    use SameSiteWrites;

    #[Route('/api/profiles/{slug}/api-key', methods: ['PUT'])]
    public function set(string $slug, Request $request, Profiles $profiles, Gw2Api $api, ApiKeyVault $vault, SettingsPresenter $presenter, ClockInterface $clock): JsonResponse
    {
        self::profile($profiles, $slug);
        self::sameSiteOnly($request);
        self::jsonOnly($request, '{apiKey}');

        $key = trim((string) ($request->toArray()['apiKey'] ?? ''));
        if ('' === $key || \strlen($key) > 200) {
            return new JsonResponse(['detail' => 'Clé GW2 manquante.'], 422);
        }
        try {
            $info = $api->tokenInfo($key);
        } catch (InvalidApiKeyException $e) {
            return new JsonResponse(['detail' => $e->getMessage()], 422);
        }
        $vault->set($slug, $key, $info['account'], $info['permissions'], $clock->now()->format(\DATE_ATOM));

        return new JsonResponse($presenter->present($slug));
    }

    #[Route('/api/profiles/{slug}/api-key', methods: ['DELETE'])]
    public function remove(string $slug, Request $request, Profiles $profiles, ApiKeyVault $vault): Response
    {
        self::profile($profiles, $slug);
        self::sameSiteOnly($request);
        $vault->remove($slug);

        return new Response(status: 204);
    }

    private static function profile(Profiles $profiles, string $slug): void
    {
        if (null === $profiles->get($slug)) {
            throw new NotFoundHttpException(\sprintf('Profil « %s » inconnu.', $slug));
        }
    }
}

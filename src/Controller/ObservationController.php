<?php

namespace App\Controller;

use App\Catalog\Catalog;
use App\Catalog\ItemNames;
use App\Observation\ObservationService;
use App\Profile\Profiles;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/** Saisies de résultats de promotion d'un profil (docs/spec.md § 5, écran 4). */
final class ObservationController
{
    use SameSiteWrites;

    public function __construct(
        private readonly Profiles $profiles,
        private readonly ObservationService $observations,
        private readonly Catalog $catalog,
        private readonly ItemNames $names,
    ) {
    }

    #[Route('/api/profiles/{slug}/observations', methods: ['GET'])]
    public function list(string $slug): JsonResponse
    {
        $this->profile($slug);

        return new JsonResponse(array_map($this->present(...), $this->observations->list($slug)));
    }

    /** Corps : {recipeId, promotions, quantity}. */
    #[Route('/api/profiles/{slug}/observations', methods: ['POST'])]
    public function create(string $slug, Request $request): JsonResponse
    {
        $this->profile($slug);
        self::sameSiteOnly($request);
        self::jsonOnly($request, '{recipeId, promotions, quantity}');
        $body = $request->toArray();

        return $this->guard(function () use ($slug, $body): JsonResponse {
            try {
                $this->catalog->recipe((string) ($body['recipeId'] ?? ''));
            } catch (\OutOfBoundsException $e) {
                throw new \InvalidArgumentException($e->getMessage(), previous: $e);
            }
            $id = $this->observations->record($slug, (string) $body['recipeId'], self::int($body, 'promotions'), self::int($body, 'quantity'));

            return new JsonResponse($this->find($slug, $id), 201);
        });
    }

    /** Corps : {promotions, quantity}. */
    #[Route('/api/profiles/{slug}/observations/{id}', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(string $slug, int $id, Request $request): JsonResponse
    {
        $this->profile($slug);
        self::sameSiteOnly($request);
        self::jsonOnly($request, '{promotions, quantity}');
        $body = $request->toArray();

        return $this->guard(function () use ($slug, $id, $body): JsonResponse {
            $this->observations->update($slug, $id, self::int($body, 'promotions'), self::int($body, 'quantity'));

            return new JsonResponse($this->find($slug, $id));
        });
    }

    #[Route('/api/profiles/{slug}/observations/{id}', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(string $slug, int $id, Request $request): Response
    {
        $this->profile($slug);
        self::sameSiteOnly($request);

        return $this->guard(function () use ($slug, $id): Response {
            $this->observations->delete($slug, $id);

            return new Response(status: 204);
        });
    }

    /** @param callable(): Response $action */
    private function guard(callable $action): Response
    {
        try {
            return $action();
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['detail' => $e->getMessage()], 422);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        } catch (\RuntimeException|ExceptionInterface $e) {
            throw new ServiceUnavailableHttpException(null, 'Prix du comptoir indisponibles : '.$e->getMessage(), $e);
        }
    }

    /** @return array<string, mixed> */
    private function find(string $slug, int $id): array
    {
        foreach ($this->observations->list($slug) as $entry) {
            if ($entry['id'] === $id) {
                return $this->present($entry);
            }
        }
        throw new NotFoundHttpException(\sprintf('Saisie %d introuvable.', $id));
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>
     */
    private function present(array $entry): array
    {
        $recipe = $this->catalog->recipe($entry['recipeId']);

        return [
            ...$entry,
            'recipe' => [
                'id' => $recipe->id,
                'input' => $this->names->describe($recipe->input),
                'output' => $this->names->describe($recipe->output),
                'inputQuantity' => $recipe->inputQuantity,
                'minimum' => $recipe->minimum,
            ],
        ];
    }

    /** @param array<string, mixed> $body */
    private static function int(array $body, string $key): int
    {
        return \is_int($body[$key] ?? null) ? $body[$key] : throw new \InvalidArgumentException(\sprintf('« %s » : nombre entier attendu.', $key));
    }

    private function profile(string $slug): void
    {
        if (null === $this->profiles->get($slug)) {
            throw new NotFoundHttpException(\sprintf('Profil « %s » inconnu.', $slug));
        }
    }
}

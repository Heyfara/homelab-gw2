<?php

namespace App\Controller;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Erreurs de /api en JSON { detail }, comme les refus déjà rendus par les
 * contrôleurs : sans cela Symfony rend une page HTML que le front ne sait pas
 * lire. Priorité entre la journalisation de l'erreur (0) et le rendu HTML
 * (-128) : l'exception reste dans les journaux. Une erreur interne garde son
 * message pour les journaux, pas pour la réponse.
 */
final class ApiErrors
{
    #[AsEventListener(KernelEvents::EXCEPTION, priority: -64)]
    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }
        $e = $event->getThrowable();
        $http = $e instanceof HttpExceptionInterface;

        $event->setResponse(new JsonResponse(
            ['detail' => $http ? $e->getMessage() : 'Erreur interne de gw2.home.'],
            $http ? $e->getStatusCode() : 500,
            $http ? $e->getHeaders() : [],
        ));
    }
}

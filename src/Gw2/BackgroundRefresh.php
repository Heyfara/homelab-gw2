<?php

namespace App\Gw2;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Rafraîchissements des données GW2 remis après l'envoi de la réponse
 * (docs/spec.md § 3) : la page s'affiche avec le cache périmé, PHP-FPM a déjà
 * rendu la réponse quand kernel.terminate lance les appels à l'API. La réponse
 * porte l'en-tête HEADER pour que le front la redemande un peu plus tard.
 */
final class BackgroundRefresh
{
    public const string HEADER = 'X-Gw2-Refreshing';
    /** Durée maximale d'un rafraîchissement : au-delà, le verrou d'un worker tombé expire. */
    private const int LOCK_TTL = 120;

    /** @var array<string, \Closure(): void> */
    private array $tasks = [];

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Une tâche par clé : la dernière remplace les précédentes. */
    public function defer(string $key, \Closure $task): void
    {
        $this->tasks[$key] = $task;
    }

    public function pending(): bool
    {
        return [] !== $this->tasks;
    }

    #[AsEventListener(KernelEvents::RESPONSE)]
    public function flag(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && $this->pending()) {
            $event->getResponse()->headers->set(self::HEADER, '1');
        }
    }

    /** Lance les tâches ; une tâche déjà en cours dans un autre worker est sautée. */
    #[AsEventListener(KernelEvents::TERMINATE)]
    public function run(): void
    {
        $tasks = $this->tasks;
        $this->tasks = [];
        // Le runtime Symfony ne libère pas la réponse en mode debug : on le fait
        // ici pour que le dev se comporte comme la prod (sans effet hors PHP-FPM).
        if ([] !== $tasks && \function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($tasks as $key => $task) {
            $lock = $this->cache->getItem('gw2.refreshing.'.hash('xxh128', $key));
            if ($lock->isHit()) {
                continue;
            }
            $this->cache->save($lock->set(true)->expiresAfter(self::LOCK_TTL));
            try {
                $task();
            } catch (\Throwable $e) {
                $this->logger->warning('Rafraîchissement « {key} » en échec : {message}', ['key' => $key, 'message' => $e->getMessage(), 'exception' => $e]);
            } finally {
                $this->cache->deleteItem($lock->getKey());
            }
        }
    }
}

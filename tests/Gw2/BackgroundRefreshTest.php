<?php

namespace App\Tests\Gw2;

use App\Gw2\BackgroundRefresh;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class BackgroundRefreshTest extends TestCase
{
    /** @var list<string> */
    private array $logs = [];

    private function refresh(?ArrayAdapter $cache = null): BackgroundRefresh
    {
        $logs = &$this->logs;

        return new BackgroundRefresh($cache ?? new ArrayAdapter(), new class($logs) extends AbstractLogger {
            /** @param list<string> $logs */
            public function __construct(private array &$logs)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logs[] = $level.' '.strtr((string) $message, ['{key}' => $context['key'] ?? '', '{message}' => $context['message'] ?? '']);
            }
        });
    }

    public function testRienAFaire(): void
    {
        $refresh = $this->refresh();

        self::assertFalse($refresh->pending());
        $refresh->run();
        self::assertSame([], $this->logs);
    }

    public function testUneTacheParCleLaDerniereGagne(): void
    {
        $refresh = $this->refresh();
        $runs = [];
        $refresh->defer('prix', static function () use (&$runs): void { $runs[] = 'prix 1'; });
        $refresh->defer('prix', static function () use (&$runs): void { $runs[] = 'prix 2'; });
        $refresh->defer('stock.alice', static function () use (&$runs): void { $runs[] = 'stock'; });

        self::assertTrue($refresh->pending());
        $refresh->run();
        self::assertSame(['prix 2', 'stock'], $runs);
        self::assertFalse($refresh->pending());

        $refresh->run();
        self::assertSame(['prix 2', 'stock'], $runs, 'déjà faites');
    }

    public function testUneErreurNArretePasLesAutres(): void
    {
        $refresh = $this->refresh();
        $runs = [];
        $refresh->defer('prix', static fn () => throw new \RuntimeException('API GW2 indisponible'));
        $refresh->defer('stock.alice', static function () use (&$runs): void { $runs[] = 'stock'; });

        $refresh->run();
        self::assertSame(['stock'], $runs);
        self::assertCount(1, $this->logs);
        self::assertSame('warning Rafraîchissement « prix » en échec : API GW2 indisponible', $this->logs[0]);
    }

    public function testUnSeulRafraichissementALaFoisEntreRequetes(): void
    {
        $cache = new ArrayAdapter();
        $first = $this->refresh($cache);
        $second = $this->refresh($cache);
        $runs = [];
        // Pendant que la 1re requête rafraîchit, une 2e arrive avec la même tâche.
        $first->defer('prix', function () use ($second, &$runs): void {
            $second->defer('prix', static function () use (&$runs): void { $runs[] = 'doublon'; });
            $second->run();
            $runs[] = 'prix';
        });

        $first->run();
        self::assertSame(['prix'], $runs);

        $second->defer('prix', static function () use (&$runs): void { $runs[] = 'plus tard'; });
        $second->run();
        self::assertSame(['prix', 'plus tard'], $runs, 'verrou libéré à la fin');
    }

    public function testSignaleLeRafraichissementDansLaReponse(): void
    {
        $refresh = $this->refresh();
        $kernel = $this->createStub(HttpKernelInterface::class);

        $calm = new ResponseEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST, new Response());
        $refresh->flag($calm);
        self::assertFalse($calm->getResponse()->headers->has(BackgroundRefresh::HEADER));

        $refresh->defer('prix', static function (): void {});
        $busy = new ResponseEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST, new Response());
        $refresh->flag($busy);
        self::assertSame('1', $busy->getResponse()->headers->get(BackgroundRefresh::HEADER));
    }
}

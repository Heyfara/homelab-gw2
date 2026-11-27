<?php

namespace App\Tests\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MigrateCommandTest extends KernelTestCase
{
    public function testCreeLaBaseEtSignaleCeQuiAEteFait(): void
    {
        $kernel = self::bootKernel();
        $path = $kernel->getCacheDir().'/gw2.sqlite';
        @unlink($path);

        $tester = new CommandTester((new Application($kernel))->find('app:db:migrate'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('0001_init', $tester->getDisplay());
        self::assertFileExists($path);

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('à jour', $tester->getDisplay());
    }
}

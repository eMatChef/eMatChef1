<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PurgeSecurityActivityContextCommand;
use App\Service\Auth\SecurityActivityService;
use App\Service\Auth\UserSessionManager;
use App\Service\Devices\WarehouseDeviceService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeSecurityActivityContextCommandTest extends TestCase
{
    public function testDryRunOnlyCountsAndNeverPurges(): void
    {
        $service = $this->createMock(SecurityActivityService::class);
        $service->method('countExpiredContext')->willReturn(4);
        $service->expects(self::never())->method('purgeExpiredContext');

        $sessions = $this->createMock(UserSessionManager::class);
        $sessions->expects(self::never())->method('purgeExpired');
        $devices = $this->createMock(WarehouseDeviceService::class);
        $devices->expects(self::never())->method('purgeExpired');

        $tester = new CommandTester(new PurgeSecurityActivityContextCommand($service, $sessions, $devices));
        $tester->execute(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('4 Sicherheitsereignis', $tester->getDisplay());
    }

    public function testRunClearsContextOfExpiredEventsOnly(): void
    {
        $service = $this->createMock(SecurityActivityService::class);
        $service->expects(self::once())->method('purgeExpiredContext')->willReturn(2);

        $sessions = $this->createMock(UserSessionManager::class);
        $sessions->expects(self::once())->method('purgeExpired')->willReturn(7);
        $devices = $this->createMock(WarehouseDeviceService::class);
        $devices->expects(self::once())->method('purgeExpired')->willReturn(1);

        $tester = new CommandTester(new PurgeSecurityActivityContextCommand($service, $sessions, $devices));
        $tester->execute([]);

        self::assertStringContainsString('2 Sicherheitsereignis', $tester->getDisplay());
        self::assertStringContainsString('7 Sitzung(en) und 1 Lager-Gerät(e)', $tester->getDisplay());
    }
}

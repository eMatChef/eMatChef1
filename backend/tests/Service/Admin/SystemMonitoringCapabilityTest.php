<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Service\Admin\AdminCapabilityRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Systemmonitoring ist nur für Superadmins und lässt sich weder vergeben noch über gespeicherte Werte erschleichen. */
final class SystemMonitoringCapabilityTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function cases(): iterable
    {
        foreach ([AdminCapabilityRegistry::GLOBAL_ROLE_ORG, AdminCapabilityRegistry::GLOBAL_ROLE_SUB] as $role) {
            yield [$role, 'system_monitoring.view'];
            yield [$role, 'system_monitoring.manage'];
        }
    }

    #[DataProvider('cases')]
    public function testNotGrantable(string $role, string $right): void
    {
        $payload = ['system_monitoring' => ['view' => true, 'manage' => true]];

        self::assertContains($right, AdminCapabilityRegistry::allDotKeys());
        self::assertFalse(AdminCapabilityRegistry::can(AdminCapabilityRegistry::defaultCapabilities($role), $right));
        self::assertFalse(AdminCapabilityRegistry::can(AdminCapabilityRegistry::sanitizePayload($payload, $role), $right));
        self::assertFalse(AdminCapabilityRegistry::can(AdminCapabilityRegistry::normalizeStored($payload, $role), $right));
    }
}

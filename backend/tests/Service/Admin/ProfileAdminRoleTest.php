<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Entity\Profile;
use App\EventListener\ProfileAdminRoleGuardSubscriber;
use App\Exception\InvalidProfileRolesException;
use App\Service\Admin\AdminCapabilityRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfileAdminRoleTest extends TestCase
{
    /** @return iterable<string, array{list<string>, string, list<string>}> */
    public static function withGlobalRoleCases(): iterable
    {
        yield 'org setzen' => [['ROLE_USER'], 'org', ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF']];
        yield 'org durch sub ersetzen' => [['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], 'sub', ['ROLE_USER', 'ROLE_SUBORGCHEF']];
        yield 'Webadmin bleibt' => [['ROLE_USER', 'ROLE_WEBADMIN'], 'org', ['ROLE_USER', 'ROLE_WEBADMIN', 'ROLE_ORGANISATIONSCHEF']];
        yield 'Superadmin ersetzt org' => [['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], 'superadmin', ['ROLE_USER', 'ROLE_SUPERADMIN']];
        yield 'none entfernt Admin, behält Webadmin' => [['ROLE_USER', 'ROLE_SUPERADMIN', 'ROLE_WEBADMIN'], 'none', ['ROLE_USER', 'ROLE_WEBADMIN']];
        yield 'none ohne ROLE_USER' => [['ROLE_SUBORGCHEF'], 'none', ['ROLE_USER']];
    }

    /**
     * @param list<string> $roles
     * @param list<string> $expected
     */
    #[DataProvider('withGlobalRoleCases')]
    public function testWithGlobalRole(array $roles, string $globalRole, array $expected): void
    {
        self::assertSame($expected, AdminCapabilityRegistry::withGlobalRole($roles, $globalRole));
    }

    /** @return iterable<string, array{list<string>, bool}> */
    public static function guardCases(): iterable
    {
        yield 'user' => [['ROLE_USER'], true];
        yield 'org' => [['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], true];
        yield 'Superadmin und Webadmin' => [['ROLE_USER', 'ROLE_SUPERADMIN', 'ROLE_WEBADMIN'], true];
        yield 'org und sub' => [['ROLE_ORGANISATIONSCHEF', 'ROLE_SUBORGCHEF'], false];
        yield 'Superadmin und org' => [['ROLE_SUPERADMIN', 'ROLE_ORGANISATIONSCHEF'], false];
        yield 'Superadmin und sub' => [['ROLE_SUPERADMIN', 'ROLE_SUBORGCHEF'], false];
    }

    /** @param list<string> $roles */
    #[DataProvider('guardCases')]
    public function testGuardRejectsMoreThanOneAdminRole(array $roles, bool $valid): void
    {
        $profile = (new Profile())->setId('profile00001')->setRoles($roles);
        $args = new PrePersistEventArgs($profile, $this->createStub(EntityManagerInterface::class));
        if (!$valid) {
            $this->expectException(InvalidProfileRolesException::class);
        }
        (new ProfileAdminRoleGuardSubscriber())->prePersist($args);
        $this->addToAssertionCount(1);
    }
}

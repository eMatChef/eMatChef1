<?php

declare(strict_types=1);

namespace App\Tests\Service\Devices;

use App\Entity\DisplayPairingRequest;
use App\Entity\User;
use App\Entity\WarehouseDevice;
use App\Entity\WarehouseDevicePin;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Devices\WarehouseDeviceService;
use App\Service\Display\DisplayRateLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;

final class WarehouseDeviceServiceTest extends TestCase
{
    private User $user;
    private ?WarehouseDevice $pinDevice = null;
    private bool $canUse = true;

    protected function setUp(): void
    {
        $this->user = (new User())->setId('oususer000000000001');
    }

    public function testUnlockNeedsCorrectPinAndLagerRole(): void
    {
        $service = $this->service();
        $device = $this->device();

        $this->pinDevice = $device;
        self::assertSame(WarehouseDeviceService::UNLOCK_INVALID, $service->unlock($this->device(), $this->user->getId(), '123456')['result'], 'PIN gilt nur für ein Gerät');
        self::assertSame(WarehouseDeviceService::UNLOCK_OK, $service->unlock($device, $this->user->getId(), '123456')['result']);
        self::assertSame($this->user->getId(), $device->getLastUnlockUserId());
        self::assertSame(WarehouseDeviceService::UNLOCK_INVALID, $service->unlock($device, $this->user->getId(), '654321')['result']);
        self::assertSame(WarehouseDeviceService::UNLOCK_INVALID, $service->unlock($device, $this->user->getId(), '12345a')['result']);

        $this->canUse = false;
        self::assertSame(WarehouseDeviceService::UNLOCK_INVALID, $this->service()->unlock($device, $this->user->getId(), '123456')['result']);
    }

    public function testFiveWrongPinsLockEvenTheCorrectPin(): void
    {
        $service = $this->service();
        $device = $this->device();
        $this->pinDevice = $device;
        for ($i = 0; $i < WarehouseDeviceService::PIN_MAX_FAILURES; $i++) {
            self::assertSame(WarehouseDeviceService::UNLOCK_INVALID, $service->unlock($device, $this->user->getId(), '000000')['result']);
        }

        self::assertSame(WarehouseDeviceService::UNLOCK_LOCKED, $service->unlock($device, $this->user->getId(), '123456')['result']);
    }

    public function testRevokedOrForeignCredentialIsNotIdentified(): void
    {
        $device = $this->device();
        $service = $this->service($device);

        self::assertSame($device, $service->identify($this->requestWithCookie($device->getId() . '.secret')));
        self::assertNull($service->identify($this->requestWithCookie($device->getId() . '.wrong')));
        self::assertNull($service->identify($this->requestWithCookie('')));

        $device->revoke();
        self::assertNull($service->identify($this->requestWithCookie($device->getId() . '.secret')));
    }

    public function testShortCodeFindsOnlyOneOpenRequest(): void
    {
        $open = (new DisplayPairingRequest())->setExpiresAt(new \DateTime('+5 minutes'));
        $expired = (new DisplayPairingRequest())->setExpiresAt(new \DateTime('-1 minute'));
        $find = function (array $rows): ?DisplayPairingRequest {
            $repo = $this->createMock(EntityRepository::class);
            $repo->expects(self::once())->method('findBy')
                ->with(['userCode' => 'AB23', 'kind' => 'warehouse', 'status' => 'pending'])->willReturn($rows);
            $em = $this->createMock(EntityManagerInterface::class);
            $em->method('getRepository')->willReturn($repo);

            return (new WarehouseDeviceService($em, new DisplayRateLimiter(new ArrayAdapter()), 'https://app.test', true))->findOpenByToken('ab23');
        };

        self::assertSame($open, $find([$expired, $open]));
        self::assertNull($find([$expired]));
        self::assertNull($find([$open, clone $open]), 'mehrdeutiger Code');
        self::assertFalse(WarehouseDeviceService::isUserCode('AB20'), '0 kommt in Codes nicht vor');
    }

    public function testPinMustBeSixDigits(): void
    {
        self::assertTrue(WarehouseDeviceService::isValidPinFormat('012345'));
        self::assertFalse(WarehouseDeviceService::isValidPinFormat('12345'));
        self::assertFalse(WarehouseDeviceService::isValidPinFormat('1234567'));
        self::assertFalse(WarehouseDeviceService::isValidPinFormat('12 456'));
    }

    public function testOnlyMwAndDcManageButLagerRolesUse(): void
    {
        self::assertTrue(DepartmentPermissionMatrix::allows('dep-mw', DepartmentPermission::WAREHOUSE_DEVICES_MANAGE));
        self::assertFalse(DepartmentPermissionMatrix::allows('ga-lw', DepartmentPermission::WAREHOUSE_DEVICES_MANAGE));
        self::assertTrue(DepartmentPermissionMatrix::allows('ga-lw', DepartmentPermission::WAREHOUSE_DEVICES_USE));
        self::assertFalse(DepartmentPermissionMatrix::allows('dep-u', DepartmentPermission::WAREHOUSE_DEVICES_USE));
        self::assertFalse(DepartmentPermissionMatrix::adminScopeGrants(DepartmentPermission::WAREHOUSE_DEVICES_MANAGE));
    }

    private function service(?WarehouseDevice $device = null): WarehouseDeviceService
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('find')->willReturnCallback(fn (string $id) => match (true) {
            $id === $this->user->getId() => $this->user,
            $device !== null && $id === $device->getId() => $device,
            default => null,
        });
        $repo->method('findOneBy')->willReturnCallback(fn (array $c) => $c === ['device' => $this->pinDevice, 'user' => $this->user->getId()]
            ? new WarehouseDevicePin($c['device'], $this->user, password_hash('123456', PASSWORD_DEFAULT)) : null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);

        $test = $this;
        $service = $this->getMockBuilder(WarehouseDeviceService::class)
            ->setConstructorArgs([$em, new DisplayRateLimiter(new ArrayAdapter()), 'https://app.ematchef.test', true])
            ->onlyMethods(['canUse'])
            ->getMock();
        $service->method('canUse')->willReturnCallback(fn () => $test->canUse);

        return $service;
    }

    private function device(): WarehouseDevice
    {
        return (new WarehouseDevice('deptest00001', 'Handy', hash('sha256', 'secret'), null))->setId('pwdtest' . bin2hex(random_bytes(3)));
    }

    private function requestWithCookie(string $value): Request
    {
        return new Request([], [], [], [WarehouseDeviceService::COOKIE_NAME => $value]);
    }
}

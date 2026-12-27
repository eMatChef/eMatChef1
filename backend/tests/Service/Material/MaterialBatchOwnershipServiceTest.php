<?php

declare(strict_types=1);

namespace App\Tests\Service\Material;

use App\Entity\Address;
use App\Entity\Department;
use App\Entity\MaterialBatch;
use App\Service\Material\MaterialBatchOwnershipService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class MaterialBatchOwnershipServiceTest extends TestCase
{
    private const DEP = 'odpown';

    public function testLoanNeedsForeignOwnerAndCannotBeSold(): void
    {
        $batch = (new MaterialBatch())->setResalePrice('12.00');
        $service = $this->service();

        self::assertNotNull($service->apply($batch, ['origin' => 'loan'], self::DEP));
        self::assertNotNull($service->apply($batch, ['origin' => 'loan', 'owner_kind' => 'department', 'owner_department_id' => self::DEP], self::DEP));
        self::assertNotNull($service->apply($batch, ['origin' => 'loan', 'owner_kind' => 'external', 'owner_address_id' => 'adrfremd'], self::DEP));
        self::assertFalse($batch->isReturnRequired());

        self::assertNull($service->apply($batch, ['origin' => 'loan', 'owner_kind' => 'external', 'owner_address_id' => 'adrfirma'], self::DEP));
        self::assertTrue($batch->isReturnRequired());
        self::assertSame('loan', $batch->getValueKind());
        self::assertNull($batch->getResalePrice(), 'Leihmaterial ist nicht zum Verkauf');
        self::assertSame('Firma AG', $service->serialize($batch)['owner_name']);
        self::assertNotNull($service->apply($batch, ['resale_price' => '5'], self::DEP));

        self::assertNull($service->apply($batch, ['origin' => 'donation', 'owner_kind' => 'self', 'resale_price' => '5'], self::DEP));
        self::assertSame(['self', 'gift', '5.00'], [$batch->getOwnerKind(), $batch->getValueKind(), $batch->getResalePrice()]);
    }

    public function testOtherFieldsLeaveOwnerAlone(): void
    {
        $service = $this->service();
        $batch = new MaterialBatch();
        self::assertNull($service->apply($batch, ['origin' => 'loan', 'owner_kind' => 'department', 'owner_department_id' => 'odpother'], self::DEP));
        self::assertNull($service->apply($batch, ['qty' => 3, 'receipt_ref' => ' R-1 '], self::DEP));
        self::assertSame(['department', 'odpother', 'R-1'], [$batch->getOwnerKind(), $batch->getOwnerDepartment()?->getId(), $batch->getReceiptRef()]);
        self::assertFalse($service->changesOwnership($batch, ['qty' => 3, 'origin' => 'loan', 'owner_address_id' => '']));
        self::assertTrue($service->changesOwnership($batch, ['origin' => 'purchase']));
    }

    public function testOriginDefaultsFromTheFirstBooking(): void
    {
        $initial = static fn (): MaterialBatch => (new MaterialBatch())->setBatchType('initial');
        self::assertSame('own', $initial()->getOrigin());
        self::assertSame('purchase', $initial()->setUnitValue('4.50')->getOrigin());
        self::assertSame('purchase', (new MaterialBatch())->getOrigin());
    }

    private function service(): MaterialBatchOwnershipService
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(static fn (string $class, string $id): ?object => match ([$class, $id]) {
            [Department::class, 'odpother'], [Department::class, self::DEP] => (new Department())->setId($id)->setName('Andere Abteilung'),
            [Address::class, 'adrfirma'] => (new Address())->setId($id)->setDepartmentId(self::DEP)->setName('Firma AG'),
            [Address::class, 'adrfremd'] => (new Address())->setId($id)->setDepartmentId('odpother')->setName('Fremd'),
            default => null,
        });

        return new MaterialBatchOwnershipService($em);
    }
}

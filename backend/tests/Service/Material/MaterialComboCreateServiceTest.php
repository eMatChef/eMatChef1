<?php

declare(strict_types=1);

namespace App\Tests\Service\Material;

use App\Service\Material\MaterialComboCreateException;
use App\Service\Material\MaterialComboCreateService;
use App\Service\Material\MaterialComboLinkedContainerAllocator;
use App\Service\Material\MaterialComboPublicCodes;
use App\Service\Material\MaterialStockService;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class MaterialComboCreateServiceTest extends TestCase
{
    public function testCreateFromRackRequiresFields(): void
    {
        $service = $this->service();

        try {
            $service->createFromRack(['name' => 'Tent', 'department_id' => 'dep1']);
            self::fail('expected exception');
        } catch (MaterialComboCreateException $e) {
            self::assertSame(400, $e->statusCode);
            self::assertStringContainsString('rack_id', $e->getMessage());
        }
    }

    public function testCreateManualRequiresTwoComponents(): void
    {
        $service = $this->service();

        try {
            $service->createManual(
                ['name' => 'Kombo', 'department_id' => 'dep1', 'components' => [['material_id' => 'm1']]],
                null,
            );
            self::fail('expected exception');
        } catch (MaterialComboCreateException $e) {
            self::assertSame(400, $e->statusCode);
            self::assertStringContainsString('zwei Komponenten', $e->getMessage());
        }
    }

    private function service(): MaterialComboCreateService
    {
        $em = $this->createStub(EntityManagerInterface::class);

        return new MaterialComboCreateService(
            $em,
            $this->createStub(MaterialStockService::class),
            $this->createStub(MaterialComboLinkedContainerAllocator::class),
            $this->createStub(PublicCodeService::class),
            $this->createStub(MaterialComboPublicCodes::class),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Service\Supplier;

use App\Entity\RepairTemplate;
use App\Entity\SupplierCompany;
use App\Entity\SupplierRepairTemplate;
use App\Repository\RepairTemplateRepository;
use App\Repository\SupplierRepairTemplateRepository;
use App\Service\Supplier\SupplierRepairTemplateService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class SupplierRepairTemplateServiceTest extends TestCase
{
    private const COMPANY_ID = 'sc12345678901';
    private const OTHER_COMPANY_ID = 'sc99999999999';

    /** @var list<object> */
    private array $persisted = [];

    private SupplierRepairTemplateRepository $supplierRepo;

    private SupplierRepairTemplateService $service;

    protected function setUp(): void
    {
        $this->persisted = [];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $templateRepo = $this->createMock(RepairTemplateRepository::class);
        $templateRepo->method('findOneByTemplateKey')->willReturn(null);

        $this->supplierRepo = $this->createMock(SupplierRepairTemplateRepository::class);

        $this->service = new SupplierRepairTemplateService($em, $this->supplierRepo, $templateRepo);
    }

    public function testCreateOwnTemplateSetsOwnerKeyAndDefaultPrices(): void
    {
        $company = $this->company(self::COMPANY_ID);

        $supplierTemplate = $this->service->createOwnTemplate($company, [
            'name' => 'Phoenix 8er Zelt',
            'manufacturer' => ' Spatz ',
            'structure_json' => $this->structure(),
        ]);

        $template = $this->persistedTemplate();
        self::assertSame($company, $template->getOwnerSupplierCompany());
        self::assertTrue($template->isOwnedBy(self::COMPANY_ID));
        self::assertFalse($template->isPlatformTemplate());
        self::assertSame('Spatz', $template->getManufacturer());
        self::assertMatchesRegularExpression('/^phoenix_8er_zelt_[a-f0-9]{6}$/', $template->getTemplateKey());
        self::assertSame($template->getTemplateKey(), $supplierTemplate->getTemplateKey());
        self::assertSame(
            ['dach_riss' => ['unit_price_chf' => null, 'is_active' => true], 'wand_loch' => ['unit_price_chf' => null, 'is_active' => true]],
            $supplierTemplate->getPricesJson(),
        );
    }

    public function testCreateOwnTemplateRejectsDuplicateItemKeys(): void
    {
        $structure = $this->structure();
        $structure['sections'][1]['items'][0]['key'] = 'dach_riss';

        $this->expectException(\InvalidArgumentException::class);
        $this->service->createOwnTemplate($this->company(self::COMPANY_ID), ['name' => 'X', 'structure_json' => $structure]);
    }

    public function testCreateOwnTemplateRequiresName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->createOwnTemplate($this->company(self::COMPANY_ID), ['name' => '  ', 'structure_json' => ['sections' => []]]);
    }

    public function testCopyPlatformTemplateTakesOverStructureAndExistingPrices(): void
    {
        $platform = new RepairTemplate();
        $platform->setTemplateKey('sg_zelt');
        $platform->setName('SG-Zelt');
        $platform->setStructureJson($this->structure());
        $platform->setDiagramJson(['markers' => []]);

        $prices = new SupplierRepairTemplate();
        $prices->setTemplateKey('sg_zelt');
        $prices->setPricesJson(['dach_riss' => ['unit_price_chf' => '25.00', 'is_active' => true]]);
        $prices->setFlatRateChf('80.00');
        $this->supplierRepo->method('findOneByCompanyAndKey')->willReturn($prices);

        $copy = $this->service->copyTemplate($this->company(self::COMPANY_ID), $platform);

        $template = $this->persistedTemplate();
        self::assertSame('SG-Zelt (Kopie)', $template->getName());
        self::assertNotSame('sg_zelt', $template->getTemplateKey());
        self::assertSame($platform->getStructureJson(), $template->getStructureJson());
        self::assertTrue($template->isOwnedBy(self::COMPANY_ID));
        self::assertTrue($platform->isPlatformTemplate(), 'Plattform-Vorlage bleibt unverändert');
        self::assertSame('25.00', $copy->getPricesJson()['dach_riss']['unit_price_chf']);
        self::assertSame(['unit_price_chf' => null, 'is_active' => true], $copy->getPricesJson()['wand_loch']);
        self::assertSame('80.00', $copy->getFlatRateChf());
    }

    public function testCopyRejectsTemplateOfOtherCompany(): void
    {
        $foreign = new RepairTemplate();
        $foreign->setTemplateKey('fremd');
        $foreign->setName('Fremd');
        $foreign->setOwnerSupplierCompany($this->company(self::OTHER_COMPANY_ID));

        $this->expectException(\InvalidArgumentException::class);
        $this->service->copyTemplate($this->company(self::COMPANY_ID), $foreign);
    }

    public function testUpdateOwnTemplateSyncsPrices(): void
    {
        $company = $this->company(self::COMPANY_ID);
        $template = new RepairTemplate();
        $template->setTemplateKey('eigen_abc123');
        $template->setName('Eigen');
        $template->setOwnerSupplierCompany($company);
        $template->setStructureJson($this->structure());

        $supplierTemplate = new SupplierRepairTemplate();
        $supplierTemplate->setTemplateKey('eigen_abc123');
        $supplierTemplate->setPricesJson([
            'dach_riss' => ['unit_price_chf' => '25.00', 'is_active' => true],
            'wand_loch' => ['unit_price_chf' => '10.00', 'is_active' => true],
        ]);

        $this->service->updateOwnTemplate($company, $template, $supplierTemplate, [
            'name' => 'Eigen neu',
            'structure_json' => ['sections' => [
                ['key' => 'dach', 'label' => 'Dach', 'items' => [
                    ['key' => 'dach_riss', 'label' => 'Riss'],
                    ['key' => 'dach_naht', 'label' => 'Naht'],
                ]],
            ]],
        ]);

        self::assertSame('Eigen neu', $template->getName());
        self::assertSame([
            'dach_riss' => ['unit_price_chf' => '25.00', 'is_active' => true],
            'dach_naht' => ['unit_price_chf' => null, 'is_active' => true],
        ], $supplierTemplate->getPricesJson());
    }

    public function testUpdateRejectsPlatformTemplate(): void
    {
        $template = new RepairTemplate();
        $template->setTemplateKey('sg_zelt');
        $template->setName('SG-Zelt');

        $this->expectException(\InvalidArgumentException::class);
        $this->service->updateOwnTemplate($this->company(self::COMPANY_ID), $template, new SupplierRepairTemplate(), ['name' => 'Neu']);
    }

    private function company(string $id): SupplierCompany
    {
        $company = $this->createMock(SupplierCompany::class);
        $company->method('getId')->willReturn($id);

        return $company;
    }

    private function persistedTemplate(): RepairTemplate
    {
        foreach ($this->persisted as $entity) {
            if ($entity instanceof RepairTemplate) {
                return $entity;
            }
        }
        self::fail('Keine RepairTemplate persistiert');
    }

    /**
     * @return array{sections: list<array{key: string, label: string, items: list<array{key: string, label: string}>}>}
     */
    private function structure(): array
    {
        return ['sections' => [
            ['key' => 'dach', 'label' => 'Dach', 'items' => [['key' => 'dach_riss', 'label' => 'Riss im Dach']]],
            ['key' => 'wand', 'label' => 'Wand', 'items' => [['key' => 'wand_loch', 'label' => 'Loch in Wand']]],
        ]];
    }
}

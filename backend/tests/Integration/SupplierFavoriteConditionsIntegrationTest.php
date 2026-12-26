<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\RepairTemplate;
use App\Entity\SupplierCatalogItem;
use App\Entity\SupplierCompany;
use App\Entity\SupplierMaterialTemplate;
use App\Entity\SupplierRepairTemplate;
use App\Service\Supplier\SupplierFavoriteService;
use App\Service\Supplier\SupplierImportService;
use App\Service\Supplier\SupplierRepairTemplateService;
use App\Service\Supplier\SupplierShopService;
use App\Service\Supplier\SupplierTemplateImportService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Wirkung der Firmen-Favoriten (docs/supplier/reparaturen-firmen.md, 4.1): Sichtbarkeit `departments` nur für Favoriten, auch beim
 * Import; Rabatt auf Reparaturpreise. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class SupplierFavoriteConditionsIntegrationTest extends TestCase
{
    private const FAV = 'odpfavtest000000000a';
    private const OTHER = 'odpfavtest000000000b';

    public function testDepartmentsVisibilityAndDiscountOnlyForFavorites(): void
    {
        FreshKernel::run(function ($kernel): void {
            $services = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $services->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgfavtest000000000a','Org',now(),now())");
                foreach ([self::FAV, self::OTHER] as $id) {
                    $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgfavtest000000000a','Dept',now(),now(),false,false)", [$id]);
                }
                $company = (new SupplierCompany())->setName('Favoritentest')->setStatus(SupplierCompany::STATUS_ACTIVE)
                    ->setCapabilities([SupplierCompany::CAPABILITY_CATALOG, SupplierCompany::CAPABILITY_TEMPLATES, SupplierCompany::CAPABILITY_REPAIRS]);
                $em->persist($company);
                $items = [];
                foreach (['departments', 'global', 'private'] as $visibility) {
                    $item = new SupplierCatalogItem();
                    $item->setSupplierCompany($company)->setName($visibility)->setVisibility($visibility)->setStatus(SupplierCatalogItem::STATUS_PUBLISHED);
                    $template = new SupplierMaterialTemplate();
                    $template->setSupplierCompany($company)->setName($visibility)->setVisibility($visibility)->setStatus(SupplierMaterialTemplate::STATUS_PUBLISHED);
                    $em->persist($item);
                    $em->persist($template);
                    $items[$visibility] = [$item, $template];
                }
                $platform = new RepairTemplate();
                $platform->setTemplateKey('favtest')->setName('Zelt')->setStructureJson(['sections' => []]);
                $prices = new SupplierRepairTemplate();
                $prices->setSupplierCompany($company)->setTemplateKey('favtest')->setFlatRateChf('100.00')
                    ->setPricesJson(['a' => ['unit_price_chf' => '12,50', 'is_active' => true], 'b' => ['unit_price_chf' => null, 'is_active' => true]])
                    ->setServicesJson(['services' => [['key' => 's', 'label' => 'Waschen', 'type' => 'cleaning', 'unit_price_chf' => '80', 'is_active' => true]]]);
                $em->persist($platform);
                $em->persist($prices);
                $em->flush();
                $companyId = (string) $company->getId();

                /** @var SupplierFavoriteService $favorites */
                $favorites = $services->get(SupplierFavoriteService::class);
                $favorites->setSupplierFavorite($companyId, self::FAV, true, null, ['discount_percent' => 10]);

                /** @var SupplierShopService $shop */
                $shop = $services->get(SupplierShopService::class);
                self::assertSame(['departments', 'global'], array_column($shop->listShopCatalog(self::FAV, $companyId), 'name'));
                self::assertSame(['global'], array_column($shop->listShopCatalog(self::OTHER, $companyId), 'name'));
                self::assertSame(['departments', 'global'], array_column($shop->listShopTemplates(self::FAV, $companyId), 'name'));
                self::assertSame(['global'], array_column($shop->listShopTemplates(self::OTHER, $companyId), 'name'));

                /** @var SupplierRepairTemplateService $repair */
                $repair = $services->get(SupplierRepairTemplateService::class);
                $forFavorite = $repair->listMergedForCompany($companyId, true, true, $favorites->discountPercent($companyId, self::FAV))[0];
                self::assertSame('90.00', $forFavorite['flat_rate_chf']);
                self::assertSame('11.25', $forFavorite['prices_json']['a']['unit_price_chf']);
                self::assertNull($forFavorite['prices_json']['b']['unit_price_chf']);
                self::assertSame('72.00', $forFavorite['services_json']['services'][0]['unit_price_chf']);
                $forOther = $repair->listMergedForCompany($companyId, true, true, $favorites->discountPercent($companyId, self::OTHER))[0];
                self::assertSame('100.00', $forOther['flat_rate_chf']);
                self::assertSame('12,50', $forOther['prices_json']['a']['unit_price_chf']);

                [$item, $template] = $items['departments'];
                foreach ([
                    static fn () => $services->get(SupplierImportService::class)->importCatalogItem(self::OTHER, (string) $item->getId(), 1),
                    static fn () => $services->get(SupplierTemplateImportService::class)->importTemplate(self::OTHER, (string) $template->getId()),
                ] as $import) {
                    try {
                        $import();
                        self::fail('Import ohne Favorit muss scheitern');
                    } catch (\InvalidArgumentException $e) {
                        self::assertStringContainsString('verfügbar', $e->getMessage());
                    }
                }
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [
            SupplierFavoriteService::class, SupplierShopService::class, SupplierRepairTemplateService::class,
            SupplierImportService::class, SupplierTemplateImportService::class,
        ]);
    }
}

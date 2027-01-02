<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialController;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Kernel;
use App\Service\Print\ComboContentListPdf;
use App\Service\Public\PublicCodeFormat;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** A4-Inhaltsliste der Kombo. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class ComboContentListIntegrationTest extends TestCase
{
    private const DEP = 'odpcombo00000000000a';
    private const OTHER = 'odpcombo00000000000b';
    private const PHYSICAL = 'mitcombophys00000001';
    private const VIRTUAL = 'mitcombovirt00000001';
    private const PLAIN = 'mitcomboplain0000001';

    public function testPhysicalAndVirtualListsShowPartsAndQrOnlyWithOwnCode(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em): void {
            $pdf = $kernel->getContainer()->get(ComboContentListPdf::class);
            $physical = $em->find(MaterialItem::class, self::PHYSICAL);
            $virtual = $em->find(MaterialItem::class, self::VIRTUAL);
            self::assertTrue($pdf instanceof ComboContentListPdf && $physical instanceof MaterialItem && $virtual instanceof MaterialItem);

            self::assertSame([
                ['qty' => 1, 'name' => 'Aussenzelt <gross>', 'detail' => 'S/N Z-12'],
                ['qty' => 12, 'name' => 'Hering', 'detail' => ''],
            ], $pdf->parts($physical));

            $html = $pdf->html($physical);
            foreach (['Kochkiste &amp; Co', 'Physische Kombo', 'Abteilung Nord', 'Lager · Regal 1 · Fach 2', 'Aussenzelt &lt;gross&gt;', 'S/N Z-12', 'Hering', 'kontrolliert', 'data:image/png'] as $text) {
                self::assertStringContainsString($text, $html);
            }
            self::assertStringNotContainsString('19.90', $html, 'keine Preise');
            self::assertStringStartsWith('%PDF', $pdf->render($physical)->binary);

            $html = $pdf->html($virtual);
            foreach (['Zelt 8 Pers', 'Virtuelle Kombo', 'Stange', 'selbst mitbringen', 'Vorzelt (optional)', '2 Innenzelt', 'Hering'] as $text) {
                self::assertStringContainsString($text, $html);
            }
            self::assertStringContainsString('-4', $html);
            self::assertStringNotContainsString('data:image/png', $html, 'virtuelle Kombo ohne eigenen Code');
            self::assertNull($pdf->ownPublicCode($virtual));
        });
    }

    public function testPhysicalComboWithoutCodePrintsWithoutQr(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em, Connection $conn): void {
            $conn->executeStatement("UPDATE material_item SET linked_container_batch_id = NULL WHERE id = ?", [self::PHYSICAL]);
            $em->clear();
            $pdf = $kernel->getContainer()->get(ComboContentListPdf::class);
            $physical = $em->find(MaterialItem::class, self::PHYSICAL);
            self::assertTrue($pdf instanceof ComboContentListPdf && $physical instanceof MaterialItem);
            self::assertNull($pdf->ownPublicCode($physical));
            self::assertStringNotContainsString('data:image/png', $pdf->html($physical));
        });
    }

    public function testOnlyDepartmentMembersMayPrintCombos(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em): void {
            $call = function (string $user, string $id) use ($kernel, $em): Response {
                $em->clear();
                $entity = $em->find(User::class, $user);
                self::assertInstanceOf(User::class, $entity);
                $tokens = new TokenStorage();
                $tokens->setToken(new UsernamePasswordToken($entity, 'main', $entity->getRoles()));
                $container = new Container();
                $container->set('security.token_storage', $tokens);
                $controller = $kernel->getContainer()->get(MaterialController::class);
                $controller->setContainer($container);

                return $controller->contentListPdf($id);
            };

            foreach ([$call('ouscombomw', self::PHYSICAL), $call('ouscombou', self::VIRTUAL)] as $response) {
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('application/pdf', $response->headers->get('Content-Type'));
                self::assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
            }
            self::assertSame(403, $call('ouscombox', self::PHYSICAL)->getStatusCode());
            self::assertSame(400, $call('ouscombomw', self::PLAIN)->getStatusCode());
            self::assertSame(404, $call('ouscombomw', 'missingcombo00000001')->getStatusCode());
        });
    }

    private function withData(callable $test): void
    {
        $url = GrossanlassStaffingIntegrationTest::url();
        FreshKernel::run(function (Kernel $kernel) use ($test): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $this->seed($conn);
                $test($kernel, $em, $conn);
            } finally {
                $conn->rollBack();
            }
        }, $url, [ComboContentListPdf::class, MaterialController::class]);
    }

    private function seed(Connection $conn): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgcombo000000000000a','Org',now(),now())");
        foreach ([self::DEP => 'Abteilung Nord', self::OTHER => 'Abteilung Süd'] as $id => $name) {
            $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgcombo000000000000a',?,now(),now(),false,false)", [$id, $name]);
        }
        foreach (['mw' => ['dep-mw', self::DEP], 'u' => ['dep-u', self::DEP], 'x' => ['dep-mw', self::OTHER]] as $key => [$role, $dep]) {
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','Anna','[\"ROLE_USER\"]',now(),now())", ["oprcombo$key", "combo$key@example.org"]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ouscombo$key", "oprcombo$key"]);
            $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ouscombo$key", $dep, $role]);
        }

        $conn->executeStatement("INSERT INTO address (id,department_id,name) VALUES ('adrcombolager',?,'Lager')", [self::DEP]);
        $conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,created_at,updated_at) VALUES ('srkcombo1',?,'adrcombolager','Regal 1',now(),now())", [self::DEP]);
        $conn->executeStatement("INSERT INTO storage_slot (id,rack_id,name,created_at,updated_at) VALUES ('sslcombo2','srkcombo1','Fach 2',now(),now())");

        foreach ([
            'kiste' => 'Kochkiste',
            'aussen' => 'Aussenzelt <gross>',
            'hering' => 'Hering',
            'stange' => 'Stange',
            'mast' => 'Mast',
            'vorzelt' => 'Vorzeltstoff',
            'innen' => 'Innenzelt',
        ] as $key => $name) {
            $this->material($conn, "mitcombo$key", $name);
        }
        $this->material($conn, self::PLAIN, 'Einzelteil');
        $conn->executeStatement("UPDATE material_item SET sale_price = 19.90 WHERE id = 'mitcombohering'");

        $conn->executeStatement(
            "INSERT INTO material_item (id,department_id,name,material_type,storage_address_id,sale_price,created_at,updated_at) VALUES (?,?,?,'physical_combo','adrcombolager',19.90,now(),now())",
            [self::PHYSICAL, self::DEP, 'Kochkiste & Co'],
        );
        $conn->executeStatement(
            "INSERT INTO material_item (id,department_id,name,material_type,created_at,updated_at) VALUES (?,?,?,'virtual_combo',now(),now())",
            [self::VIRTUAL, self::DEP, 'Zelt 8 Pers'],
        );

        $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at,rack_id,slot_id,serial_number) VALUES ('mbacombokiste','mitcombokiste',1,'purchase','active',now(),now(),'srkcombo1','sslcombo2','K-1')");
        $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at,serial_number) VALUES ('mbacomboaussen','mitcomboaussen',1,'purchase','active',now(),now(),'Z-12')");
        $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at,rack_id,slot_id) VALUES ('mbacombophys',? ,1,'purchase','active',now(),now(),'srkcombo1','sslcombo2')", [self::PHYSICAL]);
        $conn->executeStatement('UPDATE material_item SET linked_container_batch_id = ? WHERE id = ?', ['mbacombokiste', self::PHYSICAL]);

        $conn->executeStatement("INSERT INTO material_combo_component (id,parent_material_id,component_material_id,component_batch_id,qty,created_at) VALUES ('mcccombo1',?,'mitcomboaussen','mbacomboaussen',1,now())", [self::PHYSICAL]);
        $conn->executeStatement("INSERT INTO material_combo_component (id,parent_material_id,component_material_id,qty,created_at) VALUES ('mcccombo2',?,'mitcombohering',12,now())", [self::PHYSICAL]);
        $conn->executeStatement("INSERT INTO material_combo_component (id,parent_material_id,component_material_id,qty,created_at) VALUES ('mcccombo3',?,'mitcombostange',6,now())", [self::VIRTUAL]);
        $conn->executeStatement("INSERT INTO material_combo_component (id,parent_material_id,component_material_id,qty,component_source,created_at) VALUES ('mcccombo4',?,'mitcombomast',1,'self_provided',now())", [self::VIRTUAL]);

        $conn->executeStatement("INSERT INTO material_combo_option (id,material_item_id,name,display_mode,default_selected,sort_order) VALUES ('opccombo1',?,'Vorzelt','toggle',false,1)", [self::VIRTUAL]);
        $conn->executeStatement("INSERT INTO material_combo_option_delta (id,option_id,component_material_id,qty_delta,assignment_mode,component_source,sort_order) VALUES ('dtccombo1','opccombo1','mitcombovorzelt',1,'bulk','stock',1)");
        $conn->executeStatement("INSERT INTO material_combo_option_group (id,material_item_id,name,selection_type,min_select,max_select,sort_order) VALUES ('ogccombo1',?,'Innenzelt','quantity',1,2,1)", [self::VIRTUAL]);
        $conn->executeStatement("INSERT INTO material_combo_option (id,material_item_id,option_group_id,name,display_mode,default_selected,sort_order) VALUES ('opccombo2',?,'ogccombo1','2 Innenzelt','group',false,1)", [self::VIRTUAL]);
        $conn->executeStatement("INSERT INTO material_combo_option_delta (id,option_id,component_material_id,qty_delta,assignment_mode,component_source,sort_order) VALUES ('dtccombo2','opccombo2','mitcomboinnen',1,'on_issue','stock',1),('dtccombo3','opccombo2','mitcombohering',-4,'bulk','stock',2)");

        $code = PublicCodeFormat::fromSeed('combo-kiste');
        $conn->executeStatement("INSERT INTO public_code (id,entity_type,entity_id,department_id,public_code,is_public,status,created_at) VALUES ('pcocombokiste','batch','mbacombokiste',?,?,true,'active',now())", [self::DEP, $code]);
        $conn->executeStatement("INSERT INTO public_code (id,entity_type,entity_id,department_id,public_code,is_public,status,created_at) VALUES ('pcocombovirt','material',?,?,?,true,'active',now())", [self::VIRTUAL, self::DEP, PublicCodeFormat::fromSeed('combo-virt')]);
    }

    private function material(Connection $conn, string $id, string $name): void
    {
        $conn->executeStatement('INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', [$id, self::DEP, $name]);
    }
}

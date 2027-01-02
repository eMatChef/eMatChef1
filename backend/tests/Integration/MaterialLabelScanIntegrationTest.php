<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialController;
use App\Entity\User;
use App\Service\Public\PublicCodeBlockService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Vorgedrucktes Etikett beim Anlegen (knowledge/02_core/02): Die Charge erhält den gescannten Code statt eines neuen,
 * bei einem Fehler bleibt weder Material noch ein verbrauchtes Etikett zurück. Endet mit Rollback.
 */
final class MaterialLabelScanIntegrationTest extends TestCase
{
    private const DEPARTMENT = 'odplabel00000000000a';

    /** @param \Closure(Connection, list<string>, \Closure(array<string, mixed>, ?string=): JsonResponse, MaterialController, EntityManagerInterface): void $test */
    private function withLabels(int $quantity, \Closure $test): void
    {
        FreshKernel::run(function ($kernel) use ($quantity, $test): void {
            $container = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $container->get('doctrine')->getManager();
            $conn = $em->getConnection();
            // Savepoints: nur so nimmt das Rollback im Controller innerhalb der Testtransaktion wirklich zurück.
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglabel000000000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orglabel000000000000','Eigene',now(),now(),false,false)", [self::DEPARTMENT]);
                $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprlabelmw','label-mw@example.org','T','T','[\"ROLE_USER\"]',now(),now())");
                $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ouslabelmw','oprlabelmw','active','pw',true,now(),now())");
                $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('ouslabelmw',?,'dep-mw',false)", [self::DEPARTMENT]);
                $conn->executeStatement("INSERT INTO address (id,department_id,type,name,created_at,updated_at) VALUES ('oadlabel',?,'storage','Lager',now(),now())", [self::DEPARTMENT]);
                $conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,created_at,updated_at) VALUES ('oralabel',?,'oadlabel','Gestell',now(),now())", [self::DEPARTMENT]);
                $conn->executeStatement("INSERT INTO storage_slot (id,rack_id,name,created_at,updated_at) VALUES ('oslabel','oralabel','Fach',now(),now())");

                $user = $em->find(User::class, 'ouslabelmw');
                self::assertInstanceOf(User::class, $user);
                $blocks = $container->get(PublicCodeBlockService::class);
                $blocks->release((string) $blocks->reserve(self::DEPARTMENT, 'Rolle', $quantity, $user)->getId(), $user);
                $codes = $conn->fetchFirstColumn('SELECT public_code FROM public_code WHERE department_id = ? ORDER BY public_code', [self::DEPARTMENT]);

                $tokens = new TokenStorage();
                $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                $services = new Container();
                $services->set('security.token_storage', $tokens);
                $controller = $container->get(MaterialController::class);
                $controller->setContainer($services);

                $post = static function (array $data, ?string $materialId = null) use ($controller): JsonResponse {
                    $request = new Request(content: json_encode($data, JSON_THROW_ON_ERROR));

                    return $materialId === null ? $controller->create($request) : $controller->addBatch($materialId, $request);
                };
                $test($conn, $codes, $post, $controller, $em);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialController::class, PublicCodeBlockService::class]);
    }

    private static function statusCount(Connection $conn, string $status): int
    {
        return (int) $conn->fetchOne("SELECT count(*) FROM public_code WHERE department_id = ? AND block_id IS NOT NULL AND status = ?", [self::DEPARTMENT, $status]);
    }

    /** @return array<string, mixed> */
    private static function material(array $extra): array
    {
        return ['department_id' => self::DEPARTMENT, 'name' => 'Akkuschrauber', 'initial_acquired_on' => '2026-12-01'] + $extra;
    }

    public function testTwelveSerialsUseTwelveOfHundredLabels(): void
    {
        $this->withLabels(100, static function (Connection $conn, array $codes, \Closure $post): void {
            $serials = array_map(static fn (int $i): array => ['serial_number' => "SN-$i", 'public_code' => $codes[$i]], range(0, 11));

            $response = $post(self::material(['tracking_type' => 'serialized', 'serial_numbers' => $serials]));

            self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
            self::assertSame([12, 88], [self::statusCount($conn, 'active'), self::statusCount($conn, 'reserved')]);
            // Kein zweiter Code neben dem gescannten.
            self::assertSame(12, (int) $conn->fetchOne("SELECT count(*) FROM public_code WHERE department_id = ? AND entity_type = 'batch'", [self::DEPARTMENT]));
            self::assertSame('SN-3', $conn->fetchOne('SELECT b.serial_number FROM material_batch b JOIN public_code c ON c.entity_id = b.id WHERE c.public_code = ?', [$codes[3]]));
        });
    }

    public function testBulkAndLaterBatchesTakeTheScannedLabel(): void
    {
        $this->withLabels(4, static function (Connection $conn, array $codes, \Closure $post): void {
            $created = $post(self::material(['tracking_type' => 'bulk', 'initial_qty' => 5, 'public_code' => $codes[0]]));
            self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
            $bulk = json_decode((string) $created->getContent(), true)['id'];
            $added = $post(['qty' => 2, 'acquired_on' => '2026-12-02', 'public_code' => $codes[1]], $bulk);
            self::assertSame([201, $codes[1]], [$added->getStatusCode(), json_decode((string) $added->getContent(), true)['public_code'] ?? null]);

            $serial = json_decode((string) $post(self::material(['name' => 'Funkgerät', 'tracking_type' => 'serialized']))->getContent(), true)['id'];
            $many = $post(['qty' => 2, 'acquired_on' => '2026-12-02', 'serial_entries' => [
                ['serial_number' => 'F-1', 'public_code' => $codes[2]],
                ['serial_number' => 'F-2', 'public_code' => $codes[3]],
            ]], $serial);
            self::assertSame(201, $many->getStatusCode(), (string) $many->getContent());
            self::assertSame([$codes[2], $codes[3]], array_column(json_decode((string) $many->getContent(), true)['created_batches'], 'public_code'));
            self::assertSame(0, self::statusCount($conn, 'reserved'));
        });
    }

    public function testFailureLeavesNeitherMaterialNorUsedLabel(): void
    {
        // Gleiches Etikett zweimal: Die erste Einheit ist schon gespeichert, wenn die zweite scheitert.
        $cases = [
            409 => static fn (array $codes): array => ['tracking_type' => 'serialized', 'serial_numbers' => [['serial_number' => 'A', 'public_code' => $codes[0]], ['serial_number' => 'B', 'public_code' => $codes[0]]]],
            404 => static fn (): array => ['tracking_type' => 'bulk', 'initial_qty' => 1, 'public_code' => 'gibt es nicht'],
            400 => static fn (array $codes): array => ['tracking_type' => 'bulk', 'is_food' => true, 'sale_price' => '1', 'initial_expiry_date' => '2027-01-01', 'initial_qty' => 1, 'public_code' => $codes[0]],
        ];
        foreach ($cases as $status => $payload) {
            $this->withLabels(2, static function (Connection $conn, array $codes, \Closure $post) use ($status, $payload): void {
                $response = $post(self::material($payload($codes)));

                self::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
                self::assertSame(2, self::statusCount($conn, 'reserved'));
                self::assertSame(0, (int) $conn->fetchOne('SELECT count(*) FROM material_item WHERE department_id = ?', [self::DEPARTMENT]));
            });
        }
    }

    public function testLabelWithoutStockIsRefused(): void
    {
        $this->withLabels(1, static function (Connection $conn, array $codes, \Closure $post): void {
            self::assertSame(400, $post(self::material(['tracking_type' => 'bulk', 'public_code' => $codes[0]]))->getStatusCode());
            self::assertSame(1, self::statusCount($conn, 'reserved'));
        });
    }

    public function testNewMaterialNeedsAddressRackAndSlot(): void
    {
        $this->withLabels(1, static function (Connection $conn, array $codes, \Closure $post): void {
            $missing = static function () use ($post): array {
                $response = $post(self::material(['tracking_type' => 'bulk', 'initial_qty' => 1]));
                $body = json_decode((string) $response->getContent(), true);

                return [$response->getStatusCode(), $body['code'] ?? null, $body['missing'] ?? null];
            };
            $existing = json_decode((string) $post(self::material(['tracking_type' => 'bulk', 'initial_qty' => 1]))->getContent(), true)['id'];

            $conn->executeStatement("UPDATE storage_slot SET is_active = false WHERE id = 'oslabel'");
            self::assertSame([409, 'storage_setup_required', 'slot'], $missing());
            $conn->executeStatement("UPDATE storage_rack SET is_active = false WHERE id = 'oralabel'");
            self::assertSame([409, 'storage_setup_required', 'rack'], $missing());
            $conn->executeStatement("UPDATE address SET deleted_at = now() WHERE id = 'oadlabel'");
            self::assertSame([409, 'storage_setup_required', 'address'], $missing());

            // Bestehendes Material bleibt bearbeitbar.
            self::assertSame(201, $post(['qty' => 2, 'acquired_on' => '2026-12-02'], $existing)->getStatusCode());
        });
    }

    public function testConsumableIsFoundByItsPrintedBarcodeAndByItsCode(): void
    {
        $this->withLabels(1, static function (Connection $conn, array $codes, \Closure $post, MaterialController $controller, EntityManagerInterface $em): void {
            $lookup = static function (string $code) use ($controller): array {
                $response = $controller->lookupByCode(new Request(['department_id' => self::DEPARTMENT, 'code' => $code]));

                return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
            };
            $create = static fn (string $name, string $ean): array => json_decode((string) $post(['name' => $name] + self::material(['tracking_type' => 'bulk', 'initial_qty' => 5, 'initial_ean' => $ean]))->getContent(), true);

            $upc = $create('Batterien', '036000291452')['id'];
            $batch = $conn->fetchOne('SELECT id FROM material_batch WHERE material_item_id = ?', [$upc]);
            // Kamera: UPC-A mit 12 Stellen; Hand-Scanner: EAN-13 mit führender 0, allenfalls mit AIM-Kennung.
            foreach (['036000291452', '0036000291452', ']E00036000291452'] as $scan) {
                [$status, $body] = $lookup($scan);
                self::assertSame([200, 'ean', $batch], [$status, $body['match_type'] ?? null, $body['batch']['id'] ?? null], $scan);
            }
            self::assertSame($batch, $conn->fetchOne("SELECT entity_id FROM public_code WHERE public_code = ? AND entity_type = 'batch'", [$lookup('036000291452')[1]['batch_code']]));

            // Zweite Charge desselben Artikels: Artikel eindeutig. Ein anderer Artikel mit demselben EAN: nicht mehr.
            self::assertSame(201, $post(['qty' => 2, 'acquired_on' => '2026-12-02', 'ean' => '036000291452'], $upc)->getStatusCode());
            [$status, $body] = $lookup('0036000291452');
            self::assertSame([409, 2, ['id' => $upc, 'name' => 'Batterien']], [$status, count($body['batch_ids']), $body['material']]);
            $create('Andere Batterien', '036000291452');
            [$status, $body] = $lookup('036000291452');
            self::assertSame([409, 3, null], [$status, count($body['batch_ids']), $body['material']]);

            // Von Hand eingetippt: Die Materialliste filtert nach den Barcodes ihrer Artikel. Neu laden wie in einer eigenen Anfrage.
            $em->clear();
            $list = json_decode((string) $controller->list(new Request(['department_id' => self::DEPARTMENT]))->getContent(), true);
            self::assertSame(['Andere Batterien' => ['036000291452'], 'Batterien' => ['036000291452']], array_column($list, 'barcodes', 'name'));
        });
    }

    public function testOwnCodeIsRefusedAsBarcode(): void
    {
        $this->withLabels(1, static function (Connection $conn, array $codes, \Closure $post, MaterialController $controller): void {
            $own = 'https://qr.ematchef.ch/' . $codes[0];
            foreach (['initial_ean' => $codes[0], 'initial_barcode_tag' => $own] as $field => $value) {
                self::assertSame(400, $post(self::material(['tracking_type' => 'bulk', 'initial_qty' => 1, $field => $value]))->getStatusCode(), $field);
            }
            self::assertSame(0, (int) $conn->fetchOne('SELECT count(*) FROM material_item WHERE department_id = ?', [self::DEPARTMENT]));

            $material = json_decode((string) $post(self::material(['tracking_type' => 'bulk', 'initial_qty' => 1, 'initial_ean' => '7612345678900']))->getContent(), true)['id'];
            $batch = (string) $conn->fetchOne('SELECT id FROM material_batch WHERE material_item_id = ?', [$material]);
            $patch = static fn (array $data): int => $controller->updateBatch($material, $batch, new Request(content: json_encode($data, JSON_THROW_ON_ERROR)))->getStatusCode();
            self::assertSame(400, $patch(['barcode_tag' => $codes[0]]));
            self::assertSame(200, $patch(['barcode_tag' => 'KISTE-7', 'notes' => 'neu']));
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\PrintTaskController;
use App\Entity\User;
use App\Kernel;
use App\Service\Print\ListPrintResolverService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Sammeldruck aus Listen (#581): Auflösung, Druckkorb-Menge. */
final class ListPrintIntegrationTest extends TestCase
{
    private const DEP = 'odplist00000000000a';
    private const ACT = 'aalist00000000000a';
    private const TICKET = 'wtklist00000000000a';

    public function testActivityResponsibleMayPrintLabelWhileMemberGetsSheetOnly(): void
    {
        $this->withData(function (Kernel $kernel, Connection $conn): void {
            $conn->executeStatement("UPDATE activity SET responsible_user_id = 'ouslistu', created_by_user_id = 'ouslistu' WHERE id = ?", [self::ACT]);

            $resolve = fn (string $user, string $source, array $ids): Response => $this->postJson(
                $kernel,
                $user,
                '/api/tasks/print-cart/list-resolve',
                ['department_id' => self::DEP, 'source' => $source, 'ids' => $ids],
            );

            $actItems = json_decode($resolve('ouslistu', 'activity', [self::ACT])->getContent(), true)['items'] ?? [];
            self::assertCount(1, $actItems);
            self::assertTrue($actItems[0]['can_label']);
            self::assertTrue($actItems[0]['can_sheet']);

            $actMw = json_decode($resolve('ouslistmw', 'activity', [self::ACT])->getContent(), true)['items'] ?? [];
            self::assertTrue($actMw[0]['can_label']);

            $workshop = json_decode($resolve('ouslistu', 'workshop', [self::TICKET])->getContent(), true)['items'] ?? [];
            self::assertCount(1, $workshop);
            self::assertFalse($workshop[0]['can_label']);
            self::assertTrue($workshop[0]['can_sheet']);
        });
    }

    public function testPrintCartQuantityIsStoredAndUpdated(): void
    {
        $this->withData(function (Kernel $kernel): void {
            $add = $this->postJson(
                $kernel,
                'ouslistmw',
                '/api/tasks/print-cart/items',
                [
                    'department_id' => self::DEP,
                    'entity_type' => 'activity',
                    'entity_id' => self::ACT,
                    'label' => 'Test',
                    'public_url' => self::qrUrl(),
                    'print_quantity' => 3,
                ],
            );
            self::assertSame(201, $add->getStatusCode());
            $item = json_decode($add->getContent(), true)['item'];
            self::assertSame(3, $item['print_quantity']);

            $patch = $this->patchJson(
                $kernel,
                'ouslistmw',
                '/api/tasks/print-cart/items/' . $item['id'] . '/quantity',
                ['print_quantity' => 5],
            );
            self::assertSame(200, $patch->getStatusCode());
            $updated = json_decode($patch->getContent(), true)['item'];
            self::assertSame(5, $updated['print_quantity']);

            // Nochmals hinzufügen ohne Anzahl (z. B. aus der Detailansicht) behält die eingestellte Anzahl.
            $row = ['entity_type' => 'activity', 'entity_id' => self::ACT, 'label' => 'Test', 'public_url' => self::qrUrl()];
            $again = $this->postJson($kernel, 'ouslistmw', '/api/tasks/print-cart/items', $row + ['department_id' => self::DEP]);
            self::assertSame(5, json_decode($again->getContent(), true)['item']['print_quantity']);

            $denied = $this->postJson($kernel, 'ouslistu', '/api/tasks/print-cart/bulk', ['department_id' => self::DEP, 'items' => [$row]]);
            self::assertSame(403, $denied->getStatusCode());
        });
    }

    private static function qrUrl(): string
    {
        return 'https://qr.example.test/' . \App\Service\Public\PublicCodeFormat::fromSeed('list-activity');
    }

    private function postJson(Kernel $kernel, string $userId, string $path, array $body): Response
    {
        return $this->requestJson($kernel, $userId, 'POST', $path, $body);
    }

    private function patchJson(Kernel $kernel, string $userId, string $path, array $body): Response
    {
        return $this->requestJson($kernel, $userId, 'PATCH', $path, $body);
    }

    private function requestJson(Kernel $kernel, string $userId, string $method, string $path, array $body): Response
    {
        $em = $kernel->getContainer()->get('doctrine')->getManager();
        $user = $em->find(User::class, $userId);
        self::assertInstanceOf(User::class, $user);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        /** @var PrintTaskController $controller */
        $controller = $kernel->getContainer()->get(PrintTaskController::class);
        $controller->setContainer($container);

        $request = Request::create($path, $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));

        if ($method === 'POST' && str_ends_with($path, '/list-resolve')) {
            return $controller->listResolve($request);
        }
        if ($method === 'POST' && str_ends_with($path, '/items')) {
            return $controller->addItem($request);
        }
        if ($method === 'POST' && str_ends_with($path, '/bulk')) {
            return $controller->addBulk($request);
        }
        if ($method === 'PATCH' && preg_match('#/items/([^/]+)/quantity$#', $path, $matches)) {
            return $controller->updateQuantity($matches[1], $request);
        }

        throw new \InvalidArgumentException("$method $path");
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
                $test($kernel, $conn);
            } finally {
                $conn->rollBack();
            }
        }, $url, [PrintTaskController::class, ListPrintResolverService::class]);
    }

    private function seed(Connection $conn): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglist0000000000000','Org',now(),now())");
        $conn->executeStatement(
            "INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orglist0000000000000','Nord',now(),now(),false,false)",
            [self::DEP],
        );
        foreach (['mw' => 'dep-mw', 'u' => 'dep-u'] as $key => $role) {
            $conn->executeStatement(
                "INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','Anna','[\"ROLE_USER\"]',now(),now())",
                ["oprlist$key", "list$key@example.org"],
            );
            $conn->executeStatement(
                'INSERT INTO "user" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,?,?,true,now(),now())',
                ["ouslist$key", "oprlist$key", 'active', 'pw'],
            );
            $conn->executeStatement(
                'INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)',
                ["ouslist$key", self::DEP, $role],
            );
        }

        $conn->executeStatement(
            "INSERT INTO address (id,department_id,name) VALUES ('adrlist',?,'Ort')",
            [self::DEP],
        );
        $conn->executeStatement(
            'INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())',
            ['mitlistzelt', self::DEP, 'Zelt'],
        );
        $conn->executeStatement(
            "INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at) VALUES ('mbalist', 'mitlistzelt',1,'purchase','active',now(),now())",
        );
        $conn->executeStatement(
            "INSERT INTO activity (id,department_id,name,type,status,usage_start,usage_end,responsible_user_id,created_by_user_id,created_at,updated_at)
            VALUES (?,?,'Lager','camp','approved',now(),now(),'ouslistmw','ouslistmw',now(),now())",
            [self::ACT, self::DEP],
        );
        $conn->executeStatement(
            "INSERT INTO workshop_ticket (id,department_id,material_item_id,title,type,priority,status,created_at,updated_at)
            VALUES (?,?,'mitlistzelt','Flicken','repair','normal','open',now(),now())",
            [self::TICKET, self::DEP],
        );
        foreach (['activity' => self::ACT, 'workshop' => self::TICKET] as $type => $id) {
            $conn->executeStatement(
                "INSERT INTO public_code (id,entity_type,entity_id,department_id,public_code,is_public,status,created_at) VALUES (?,?,?,?,?,true,'active',now())",
                ["pcolist$type", $type, $id, self::DEP, \App\Service\Public\PublicCodeFormat::fromSeed("list-$type")],
            );
        }
    }
}

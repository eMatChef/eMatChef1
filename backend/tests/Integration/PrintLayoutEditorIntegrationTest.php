<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\DepartmentPrintLayoutController;
use App\Entity\PrintLayout;
use App\Entity\PrintMedia;
use App\Entity\User;
use App\Kernel;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Layouteditor: eigene Masse, Standard je Zweck und Rechte. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class PrintLayoutEditorIntegrationTest extends TestCase
{
    private const DEP = 'odplayout00000000000';

    public function testMatwartSavesCustomSizeDefaultAndFields(): void
    {
        $this->withData(function (EntityManagerInterface $em, callable $call): void {
            $created = $call('mw', 'POST', '', [
                'name' => 'Material klein',
                'media_id' => $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => 'tsc_50x30'])?->getId(),
                'fields' => [
                    ['id' => 'qr', 'type' => 'qr', 'key' => 'public_url', 'x' => 8, 'y' => 10, 'w' => 38, 'h' => 70],
                    ['id' => 'serial', 'type' => 'text', 'key' => 'serial', 'x' => 50, 'y' => 12, 'w' => 42, 'h' => 20],
                    ['id' => 'text', 'type' => 'text', 'key' => 'text', 'x' => 50, 'y' => 40, 'w' => 42, 'h' => 20, 'text' => 'Lager'],
                ],
                'default_for' => 'material',
                'text_bold' => true,
                'text_align' => 'center',
                'label_width_mm' => 62,
                'label_height_mm' => 40,
            ]);
            self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
            $data = json_decode((string) $created->getContent(), true);
            self::assertSame('material', $data['default_for']);
            self::assertTrue($data['text_bold']);
            self::assertSame('center', $data['text_align']);
            self::assertEquals(62.0, $data['sheet']['label_width_mm']);
            self::assertEquals(40.0, $data['sheet']['label_height_mm']);
            self::assertSame('serial', $data['fields'][1]['key']);
            self::assertSame('Lager', $data['fields'][2]['text']);

            $second = $call('dc', 'POST', '', [
                'name' => 'Material gross',
                'media_id' => $data['media_id'],
                'default_for' => 'material',
            ]);
            self::assertSame(201, $second->getStatusCode(), (string) $second->getContent());
            $em->clear();
            $first = $em->find(PrintLayout::class, $data['id']);
            self::assertInstanceOf(PrintLayout::class, $first);
            self::assertNull($first->getDefaultFor());

            // Zurück auf das erste Layout: der Wechsel per Update darf den eindeutigen Index nicht verletzen.
            $back = $call('mw', 'PATCH', '/' . $data['id'], ['default_for' => 'material']);
            self::assertSame(200, $back->getStatusCode(), (string) $back->getContent());
            $em->clear();
            self::assertNull($em->find(PrintLayout::class, json_decode((string) $second->getContent(), true)['id'])?->getDefaultFor());
        });
    }

    public function testSheetLayoutSavesWithoutCustomSize(): void
    {
        $this->withData(function (EntityManagerInterface $em, callable $call): void {
            $created = $call('mw', 'POST', '', [
                'name' => 'Bogen',
                'media_id' => $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => 'avery_6122'])?->getId(),
            ]);
            self::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
            $path = '/' . json_decode((string) $created->getContent(), true)['id'];

            // Der Editor schickt die Masse immer mit, beim Bogen leer.
            self::assertSame(200, $call('mw', 'PATCH', $path, ['text_bold' => true, 'label_width_mm' => null, 'label_height_mm' => null])->getStatusCode());
            self::assertSame(400, $call('mw', 'PATCH', $path, ['label_width_mm' => 50, 'label_height_mm' => null])->getStatusCode());
        });
    }

    public function testOnlyMatwartAndDepartmentchefMayChangeLayouts(): void
    {
        $this->withData(function (EntityManagerInterface $em, callable $call): void {
            $created = $call('mw', 'POST', '', [
                'name' => 'Start',
                'media_id' => $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => 'tsc_50x30'])?->getId(),
            ]);
            self::assertSame(201, $created->getStatusCode());
            $id = json_decode((string) $created->getContent(), true)['id'];

            self::assertSame(200, $call('dc', 'PATCH', '/' . $id, ['text_bold' => true])->getStatusCode());
            self::assertSame(403, $call('u', 'PATCH', '/' . $id, ['text_bold' => false])->getStatusCode());
            self::assertSame(403, $call('l1', 'POST', '', [
                'name' => 'Fremd',
                'media_id' => $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => 'tsc_50x30'])?->getId(),
            ])->getStatusCode());
        });
    }

    /** @param callable(EntityManagerInterface, callable): void $test */
    private function withData(callable $test): void
    {
        FreshKernel::run(function (Kernel $kernel) use ($test): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglayout00000000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('" . self::DEP . "','orglayout00000000000','Layout',now(),now(),false,false)");
                foreach (['mw' => 'dep-mw', 'dc' => 'dep-dc', 'l1' => 'dep-l1', 'u' => 'dep-u'] as $key => $role) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','T','[\"ROLE_USER\"]',now(),now())", ["oprlayout$key", "layout$key@example.org"]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ouslayout$key", "oprlayout$key"]);
                    $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ouslayout$key", self::DEP, $role]);
                }
                $call = static function (string $user, string $method, string $suffix, array $body = []) use ($kernel, $em): Response {
                    $em->clear();
                    $entity = $em->find(User::class, "ouslayout$user");
                    self::assertInstanceOf(User::class, $entity);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($entity, 'main', $entity->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller = $kernel->getContainer()->get(DepartmentPrintLayoutController::class);
                    self::assertInstanceOf(DepartmentPrintLayoutController::class, $controller);
                    $controller->setContainer($container);
                    $request = new Request(content: $body === [] ? '' : (string) json_encode($body));
                    if ($method === 'POST' && $suffix === '') {
                        return $controller->create(self::DEP, $request);
                    }
                    if ($method === 'PATCH') {
                        return $controller->update(self::DEP, ltrim($suffix, '/'), $request);
                    }
                    self::fail('unbekannter Aufruf');
                };
                $test($em, $call);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [DepartmentPrintLayoutController::class]);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\LogController;
use App\Entity\Address;
use App\Entity\Department;
use App\Entity\DepartmentSetting;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Entity\User;
use App\Service\Auth\SecurityActivityService;
use App\Service\Log\LogService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Verlauf des Departments (log_dep_member): der Listener schreibt bei jeder Änderung in einer HTTP-Anfrage, ohne Kontaktdaten und
 * Beitrittscode; die API zeigt ihn nur, wer das Objekt sehen darf. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class LogDepMemberIntegrationTest extends TestCase
{
    private const DEP = 'odplogmem0000000000a';
    private const OTHER = 'odplogmem0000000000b';

    public function testChangesAreLoggedAndVisibleByRole(): void
    {
        FreshKernel::run(function ($kernel): void {
            $container = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $container->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglogmem0000000000a','Org',now(),now())");
                foreach ([self::DEP, self::OTHER] as $dep) {
                    $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orglogmem0000000000a','Dept',now(),now(),false,false)", [$dep]);
                }
                foreach (['mw' => self::DEP, 'u' => self::DEP, 'u2' => self::DEP, 'x' => self::OTHER] as $key => $dep) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T',?,'[\"ROLE_USER\"]',now(),now())", ["oprlogmem$key", "logmem$key@example.org", $key]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ouslogmem$key", "oprlogmem$key"]);
                    $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ouslogmem$key", $dep, in_array($key, ['mw', 'x'], true) ? 'dep-mw' : 'dep-u']);
                }
                $department = $em->find(Department::class, self::DEP);
                $member = $em->find(User::class, 'ouslogmemu');
                self::assertTrue($department instanceof Department && $member instanceof User);
                $count = static fn (): int => (int) $conn->fetchOne('SELECT COUNT(*) FROM log_dep_member');

                // Ohne HTTP-Anfrage (Seed, Befehl) entsteht kein Eintrag
                $seeded = (new Group())->setDepartment($department)->setName('Seed');
                $em->persist($seeded);
                $em->flush();
                self::assertSame(0, $count());

                $container->get('request_stack')->push(new Request());
                $group = (new Group())->setDepartment($department)->setName('Wölfe');
                $em->persist($group);
                $groupMember = (new GroupMembership())->setUser($member)->setGroup($group)->setRole('member');
                $em->persist($groupMember);
                $storage = (new Address())->setDepartmentId(self::DEP)->setType('storage')->setName('Lager')->setPhone('+41790000000');
                $private = (new Address())->setDepartmentId(self::DEP)->setType('user')->setStreet('Geheimweg');
                $em->persist($storage);
                $em->persist($private);
                $em->flush();
                $rack = (new StorageRack())->setDepartment($department)->setStorageAddress($storage)->setName('G1');
                $em->persist($rack); // vergibt die ID, die der Platz braucht
                $slot = (new StorageSlot())->setRack($rack)->setName('P1');
                $code = (new DepartmentSetting())->setDepartment($department)->setSettingKey('join.invite_code')->setSettingValue('GEHEIM99');
                $queue = (new DepartmentSetting())->setDepartment($department)->setSettingKey('join.pending_invites')->setSettingValue('[]');
                $plain = (new DepartmentSetting())->setDepartment($department)->setSettingKey('rental.lead_days')->setSettingValue('3');
                array_map($em->persist(...), [$slot, $code, $queue, $plain]);
                $em->flush();

                $group->setName('Füchse');
                $storage->setPhone('+41791111111');
                $em->flush();
                $before = $count();
                $group->setSortOrder(7);
                $em->flush();
                self::assertSame($before, $count(), 'Reihenfolge allein ist keine Meldung wert');
                $em->remove($groupMember);
                $storage->setDeletedAt(new \DateTime());
                $em->flush();

                $all = (string) $conn->fetchOne('SELECT string_agg(changes::text, $$ $$) FROM log_dep_member');
                foreach (['GEHEIM99', 'Geheimweg', '+4179'] as $secret) {
                    self::assertStringNotContainsString($secret, $all);
                }
                self::assertSame(['join.invite_code', 'rental.lead_days'], $conn->fetchFirstColumn("SELECT json_object_keys(changes) AS k FROM log_dep_member WHERE action = 'department.setting_changed' ORDER BY k"));

                /** @var LogService $logs */
                $logs = $container->get(LogService::class);
                $entries = static function (string $type, ?string $id) use ($logs): array {
                    $list = array_column($logs->forSubject($type, (string) $id, self::DEP, null)['items'], 'action');
                    sort($list);

                    return $list;
                };
                self::assertSame(['group.created', 'group.member_added', 'group.member_removed', 'group.updated'], $entries('group', $group->getId()));
                self::assertSame(['group.member_added', 'group.member_removed'], $entries('member', 'ouslogmemu'));
                self::assertSame(['rack.created', 'slot.created'], $entries('rack', $rack->getId()));
                self::assertSame(['address.created', 'address.deleted', 'address.updated', 'rack.created', 'slot.created'], $entries('address', $storage->getId()));
                self::assertSame([], $logs->forSubject('member', 'ouslogmemu', self::OTHER, null)['items'], 'nur Einträge des angefragten Departments');
                $names = (array) $logs->forSubject('member', 'ouslogmemu', self::DEP, null)['names'];
                self::assertSame('Füchse', $names[$group->getId()]);
                self::assertSame('T u', $names['ouslogmemu']);

                // Mitgliedschaften stehen im Verlauf des Departments und im persönlichen Sicherheitsprotokoll
                $logs->member('member.role_changed', 'member', 'ouslogmemu', $department, ['role' => ['old' => 'dep-u', 'new' => 'dep-l1']], targetUserId: 'ouslogmemu');
                $logs->security('login_success', 'user', 'ouslogmemu', targetUserId: 'ouslogmemu');
                $em->flush();
                $activity = new SecurityActivityService($em);
                $first = $activity->page($member, 1);
                $second = $activity->page($member, 1, $first['next_cursor']);
                $found = [$first['events'][0]['action'], $second['events'][0]['action']];
                sort($found);
                self::assertSame(['login_success', 'membership_role_changed'], $found);
                self::assertNull($second['next_cursor']);

                // Zugriff über die API
                $controller = $container->get(LogController::class);
                $status = static function (string $user, string $subject) use ($controller, $em): int {
                    $entity = $em->find(User::class, 'ouslogmem' . $user);
                    self::assertInstanceOf(User::class, $entity);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($entity, 'main', ['ROLE_USER']));
                    $locator = new Container();
                    $locator->set('security.token_storage', $tokens);
                    $controller->setContainer($locator);

                    return $controller->list(new Request(['subject' => $subject]))->getStatusCode();
                };
                $em->persist((new GroupMembership())->setUser($member)->setGroup($group)->setRole('member'));
                $em->flush();
                foreach ([
                    ['member:ouslogmemu:' . self::DEP, ['mw' => 200, 'u' => 200, 'u2' => 403, 'x' => 403]],
                    ['member:ouslogmemu', ['mw' => 404]],
                    ['group:' . $group->getId(), ['mw' => 200, 'u' => 200, 'u2' => 403, 'x' => 403]],
                    ['rack:' . $rack->getId(), ['mw' => 200, 'u2' => 200, 'x' => 403]],
                    ['address:' . $storage->getId(), ['mw' => 200, 'u' => 403, 'x' => 403]],
                ] as [$subject, $expected]) {
                    foreach ($expected as $user => $code) {
                        self::assertSame($code, $status($user, $subject), "$user → $subject");
                    }
                }
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LogService::class, LogController::class]);
    }
}

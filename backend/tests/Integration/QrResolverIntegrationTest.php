<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Public\PublicCodeFormat;
use App\Service\Public\PublicCodeService;
use App\Service\Public\QrResolver;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Security\DepartmentAccessGuard;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Zentrale Auflösung der QR-Codes (knowledge/02_core/02): Format, Lebenszyklus, externe/interne Ansicht je Typ.
 */
final class QrResolverIntegrationTest extends TestCase
{
    use IsolatedDatabase;

    private const D1 = 'odpqr0000000000000a1';
    private const GA = 'odpqr0000000000000g1';
    private const MEMBER = 'ousqr000000000000m1';
    private const OUTSIDER = 'ousqr000000000000o1';
    private const MANAGER = 'ousqr000000000000w1';

    private EntityManagerInterface $em;
    private Connection $conn;
    private QrResolver $resolver;
    private int $seq = 0;

    protected function setUp(): void
    {
        $this->em = $this->isolatedEntityManager();
        $this->conn = $this->em->getConnection();
        $this->conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('oorqr00000000000001','Org',now(),now())");
        foreach ([[self::D1, 'Abteilung Nord', 'false'], [self::GA, 'Pfingstlager 2027', 'true']] as [$id, $name, $ga]) {
            $this->conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?, 'oorqr00000000000001', ?, now(), now(), false, $ga)", [$id, $name]);
        }
        $this->conn->executeStatement("INSERT INTO department_grossanlass_config (department_id, planned_event_start) VALUES (?, '2027-06-01')", [self::GA]);
        foreach ([self::MEMBER, self::OUTSIDER, self::MANAGER] as $i => $uid) {
            $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?, 'T','T','T','[\"ROLE_USER\"]',now(),now())", ['opr' . substr($uid, 3), "qr$i@example.org"]);
            $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?, 'active','pw',true,now(),now())", [$uid, 'opr' . substr($uid, 3)]);
        }
        $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'dep-u',true)", [self::MEMBER, self::D1]);
        $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'dep-mw',true)", [self::MANAGER, self::D1]);
        $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'ga-u',true)", [self::MEMBER, self::GA]);

        $admin = $this->createStub(AdminCapabilityChecker::class);
        $admin->method('canAdministerDepartment')->willReturn(false);
        $publicCodes = new PublicCodeService($this->em, 'https://app.ematchef.test', 'https://qr.ematchef.test', new LogService($this->em));
        $this->resolver = new QrResolver($this->em, $publicCodes, new DepartmentAccessGuard($this->em, $admin), new DepartmentPermissionChecker($this->em, $admin));
    }

    protected function tearDown(): void
    {
        $this->releaseIsolatedDatabase($this->em ?? null);
    }

    private function code(string $type, string $entityId, string $department, array $over = []): string
    {
        $code = PublicCodeFormat::fromSeed('qr-test-' . ++$this->seq);
        $this->conn->executeStatement(
            "INSERT INTO public_code (id,entity_type,entity_id,department_id,public_code,is_public,status,version,created_at,scan_count,redirect_to_code,revoked_at) VALUES (?,?,?,?,?,?,?,1,now(),0,?,?)",
            [
                'ppc' . str_pad((string) $this->seq, 17, '0', STR_PAD_LEFT), $type, $entityId, $department, $code,
                ($over['public'] ?? true) ? 'true' : 'false', $over['status'] ?? 'active', $over['redirect'] ?? null, $over['revoked_at'] ?? null,
            ],
            [4 => \PDO::PARAM_STR],
        );

        return $code;
    }

    private function user(string $id): User
    {
        return $this->em->find(User::class, $id);
    }

    private function material(): void
    {
        $this->conn->executeStatement("INSERT INTO material_item (id,department_id,name,description,created_at,updated_at) VALUES ('mmaqr0000000000001', ?, 'Zelt 6x6', 'Kohte', now(), now())", [self::D1]);
        $this->conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES ('mbaqr0000000000001','mmaqr0000000000001',current_date,1,now())");
    }

    public function testMalformedInputIsRejectedWithoutLookup(): void
    {
        $result = $this->resolver->resolve('hallo', null);

        self::assertSame('invalid', $result->state);
        self::assertSame(422, $result->httpStatus());
        self::assertNull($result->toArray()['type'] ?? null);
    }

    public function testWrongCheckCharacterNamesFaultyBlockAndOffersNoSuggestionWithoutLogin(): void
    {
        $this->material();
        $good = $this->code('batch', 'mbaqr0000000000001', self::D1);
        $wrong = substr($good, 0, 3) . ($good[3] === '0' ? '1' : '0') . substr($good, 4);

        $anonymous = $this->resolver->resolve($wrong, null)->toArray();

        self::assertSame('invalid', $anonymous['state']);
        self::assertSame(1, $anonymous['faulty_block']);
        self::assertArrayNotHasKey('suggestions', $anonymous);
    }

    public function testSuggestionOnlyAmongCodesOfTheUsersOwnDepartments(): void
    {
        $this->material();
        $own = $this->code('batch', 'mbaqr0000000000001', self::D1);
        $wrong = substr($own, 0, 3) . ($own[3] === '0' ? '1' : '0') . substr($own, 4);

        $member = $this->resolver->resolve($wrong, $this->user(self::MEMBER))->toArray();
        $outsider = $this->resolver->resolve($wrong, $this->user(self::OUTSIDER))->toArray();

        self::assertSame([$own], array_column($member['suggestions'], 'code'));
        self::assertSame('batch', $member['suggestions'][0]['type']);
        self::assertSame([], $outsider['suggestions']);
    }

    public function testUnknownValidCodeIs404(): void
    {
        $result = $this->resolver->resolve(PublicCodeFormat::fromSeed('nirgends'), null);

        self::assertSame('unknown', $result->state);
        self::assertSame(404, $result->httpStatus());
    }

    public function testInputIsNormalizedFromUrlAndPrintFormat(): void
    {
        $this->material();
        $code = $this->code('batch', 'mbaqr0000000000001', self::D1);
        $url = 'https://qr.ematchef.ch/' . strtolower($code) . '/';
        $printed = PublicCodeFormat::formatForPrint($code);

        self::assertSame('ok', $this->resolver->resolve($url, null)->state);
        self::assertSame('ok', $this->resolver->resolve($printed, null)->state);
    }

    public function testRevokedCodeSaysNoLongerValidAndNeverShowsAnotherObject(): void
    {
        $this->material();
        $code = $this->code('batch', 'mbaqr0000000000001', self::D1, ['status' => 'revoked', 'revoked_at' => '2026-10-01']);

        $result = $this->resolver->resolve($code, $this->user(self::MEMBER));

        self::assertSame('revoked', $result->state);
        self::assertSame(410, $result->httpStatus());
        self::assertArrayNotHasKey('data', $result->toArray());
        self::assertSame('Dieser Code ist nicht mehr gültig.', $result->toArray()['message']);
    }

    public function testInactiveOrDeletedTargetSaysNoLongerActive(): void
    {
        $inactive = $this->code('batch', 'mbaqr0000000000001', self::D1, ['status' => 'inactive']);
        $deleted = $this->code('activity', 'oacdoesnotexist0001', self::D1);

        self::assertSame('inactive', $this->resolver->resolve($inactive, null)->state);
        $gone = $this->resolver->resolve($deleted, null);
        self::assertSame('inactive', $gone->state);
        self::assertSame('Dieser Code ist nicht mehr aktiv.', $gone->toArray()['message']);
    }

    public function testRedirectLeadsToTheNewBatchAndNamesTheOldCode(): void
    {
        $this->material();
        $this->conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES ('mbaqr0000000000002','mmaqr0000000000001',current_date,1,now())");
        $new = $this->code('batch', 'mbaqr0000000000002', self::D1);
        $old = $this->code('batch', 'mbaqr0000000000001', self::D1, ['status' => 'inactive', 'redirect' => $new]);

        $result = $this->resolver->resolve($old, null)->toArray();

        self::assertSame('ok', $result['state']);
        self::assertSame($new, $result['code']);
        self::assertSame($old, $result['redirected_from']);
    }

    public function testRedirectLoopTerminates(): void
    {
        $a = PublicCodeFormat::fromSeed('loop-a');
        $b = PublicCodeFormat::fromSeed('loop-b');
        foreach ([[$a, $b, 1], [$b, $a, 2]] as [$code, $to, $n]) {
            $this->conn->executeStatement("INSERT INTO public_code (id,entity_type,entity_id,department_id,public_code,is_public,status,version,created_at,scan_count,redirect_to_code) VALUES (?, 'batch', 'x', ?, ?, true, 'inactive', 1, now(), 0, ?)", ['ppcloop' . str_pad((string) $n, 13, '0', STR_PAD_LEFT), self::D1, $code, $to]);
        }

        self::assertSame('inactive', $this->resolver->resolve($a, null)->state);
    }

    public function testBatchIsExternalForVisitorsAndInternalForMembers(): void
    {
        $this->material();
        $code = $this->code('batch', 'mbaqr0000000000001', self::D1);

        $visitor = $this->resolver->resolve($code, null)->toArray();
        $outsider = $this->resolver->resolve($code, $this->user(self::OUTSIDER))->toArray();
        $member = $this->resolver->resolve($code, $this->user(self::MEMBER))->toArray();

        self::assertSame(['external', 'external', 'internal'], [$visitor['view'], $outsider['view'], $member['view']]);
        self::assertSame('Zelt 6x6', $visitor['data']['material']['name']);
        self::assertSame('Abteilung Nord', $visitor['department']['name']);
        self::assertSame('mbaqr0000000000001', $member['data']['batch_id']);
        self::assertSame('Kohte', $visitor['data']['material']['description'], 'Department-Chargen bleiben unverändert');
        self::assertArrayNotHasKey('commitment_id', $member['data']);
        self::assertSame(self::D1, $member['department']['id']);
    }

    private function gaCharge(): void
    {
        $this->conn->executeStatement("INSERT INTO material_item (id,department_id,name,description,manufacturer,model,created_at,updated_at) VALUES ('mmaqr0000000000009', ?, 'Bauzaun', 'geheime Notiz', 'Hersteller AG', 'Modell 9', now(), now())", [self::GA]);
        $this->conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,serial_number,label,unit_value,created_at) VALUES ('mbaqr0000000000009','mmaqr0000000000009',current_date,7,'SN-4711','Los 4','99.50',now())");
        $this->conn->executeStatement("INSERT INTO department_grossanlass_commitment (id,department_id,name,family,source,services,quantity,material_batch_id,created_at,updated_at) VALUES ('gchqr0000000000009', ?, 'Bauzaun', 'material', 'Lieferant AG', '[]', 7, 'mbaqr0000000000009', now(), now())", [self::GA]);
        $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'ga-mw',false)", [self::MANAGER, self::GA]);
    }

    public function testGaChargeShowsVisitorsOnlyNameEventAndContact(): void
    {
        $this->gaCharge();
        $code = $this->code('batch', 'mbaqr0000000000009', self::GA);

        // Mitglied ohne Recht auf das Material (`ga-u`) sieht dasselbe wie Unbekannte.
        foreach ([null, $this->user(self::OUTSIDER), $this->user(self::MEMBER)] as $user) {
            $view = $this->resolver->resolve($code, $user)->toArray();
            self::assertSame('external', $view['view']);
            self::assertSame(['event_name', 'material', 'contact', 'contact_note', 'public_ui'], array_keys($view['data']));
            self::assertSame('Pfingstlager 2027', $view['data']['event_name']);
            self::assertSame(['name' => 'Bauzaun'], $view['data']['material']);
            $json = json_encode($view, JSON_THROW_ON_ERROR);
            foreach (['Lieferant', '99.50', 'SN-4711', 'Los 4', 'geheime', 'Hersteller AG', 'Modell 9', 'mbaqr', 'gchqr'] as $secret) {
                self::assertStringNotContainsString($secret, $json);
            }
        }
    }

    public function testGaChargeLeadsAuthorisedMembersToTheChargeInTheEvent(): void
    {
        $this->gaCharge();
        $code = $this->code('batch', 'mbaqr0000000000009', self::GA);

        $view = $this->resolver->resolve($code, $this->user(self::MANAGER))->toArray();

        self::assertSame('internal', $view['view']);
        self::assertSame('gchqr0000000000009', $view['data']['commitment_id']);
    }

    public function testStorageCodeShowsOnlyLoginHintToVisitors(): void
    {
        $this->conn->executeStatement("INSERT INTO address (id,department_id,type,name,scope) VALUES ('oadqr0000000000001', ?, 'storage', 'Keller', 'department')", [self::D1]);
        $this->conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,created_at,updated_at) VALUES ('mrkqr0000000000001', ?, 'oadqr0000000000001', 'Regal A', now(), now())", [self::D1]);
        $code = $this->code('storage_rack', 'mrkqr0000000000001', self::D1, ['public' => false]);

        $visitor = $this->resolver->resolve($code, null)->toArray();
        $member = $this->resolver->resolve($code, $this->user(self::MEMBER))->toArray();

        self::assertSame('login_required', $visitor['view']);
        self::assertArrayNotHasKey('data', $visitor);
        self::assertArrayNotHasKey('department', $visitor);
        self::assertSame('internal', $member['view']);
        self::assertSame('Regal A', $member['data']['name']);
    }

    public function testGaPlaceExternalShowsPlaceAndEventNameOnly(): void
    {
        $this->conn->executeStatement("INSERT INTO department_grossanlass_place (id,department_id,name,created_at,kind) VALUES ('gplqr0000000000001', ?, 'Lagerplatz Ost', now(), 'poi')", [self::GA]);
        $code = $this->code('ga_place', 'gplqr0000000000001', self::GA);

        $visitor = $this->resolver->resolve($code, null)->toArray();

        self::assertSame('external', $visitor['view']);
        self::assertSame(['place_name' => 'Lagerplatz Ost', 'event_name' => 'Pfingstlager 2027'], $visitor['data']);
    }

    public function testGaPackAndUserCardExternalOnlyNameTheEvent(): void
    {
        $this->conn->executeStatement("INSERT INTO department_grossanlass_einsatz (id, department_id, starts_at, ends_at, created_at, updated_at) VALUES ('geiqr0000000000001', ?, now(), now(), now(), now())", [self::GA]);
        $this->conn->executeStatement("INSERT INTO department_grossanlass_pack (id, department_id, einsatz_id, created_at, updated_at) VALUES ('gpkqr0000000000001', ?, 'geiqr0000000000001', now(), now())", [self::GA]);
        $this->conn->executeStatement("INSERT INTO department_grossanlass_user_card (department_id, user_id) VALUES (?, ?)", [self::GA, self::MEMBER]);
        $pack = $this->code('ga_pack', 'gpkqr0000000000001', self::GA);
        $card = $this->code('ga_user_card', self::MEMBER, self::GA);

        $packView = $this->resolver->resolve($pack, null)->toArray();
        $cardView = $this->resolver->resolve($card, null)->toArray();

        self::assertSame('login_required', $packView['view']);
        self::assertSame(['event_name' => 'Pfingstlager 2027'], $packView['data']);
        self::assertSame('external', $cardView['view']);
        self::assertSame(['event_name' => 'Pfingstlager 2027'], $cardView['data']);
        self::assertStringNotContainsString('ousqr', json_encode($cardView, JSON_THROW_ON_ERROR), 'keine Personendaten in der externen Ansicht');
    }

    private function reservedCode(bool $released): string
    {
        $block = 'pcbqr' . str_pad((string) ++$this->seq, 15, '0', STR_PAD_LEFT);
        $code = PublicCodeFormat::fromSeed('qr-reserved-' . $this->seq);
        $this->conn->executeStatement('INSERT INTO public_code_block (id,department_id,label,quantity,created_at,released_at) VALUES (?,?,?,1,now(),?)', [$block, self::D1, 'Rolle', $released ? '2026-12-29' : null]);
        $this->conn->executeStatement("INSERT INTO public_code (id,department_id,public_code,is_public,status,version,created_at,scan_count,block_id,reserved_at) VALUES (?,?,?,true,'reserved',1,now(),0,?,now())", ['ppcres' . $this->seq, self::D1, $code, $block]);

        return $code;
    }

    public function testReservedCodeNamesTheDepartmentOnlyToThoseWhoMayAssignIt(): void
    {
        $code = $this->reservedCode(true);

        $manager = $this->resolver->resolve($code, $this->user(self::MANAGER));
        self::assertSame(200, $manager->httpStatus());
        self::assertSame('reserved', $manager->state);
        self::assertSame(['id' => self::D1, 'name' => 'Abteilung Nord'], $manager->department);

        $neutral = ['state' => 'reserved', 'code' => $code, 'message' => 'Dieses Etikett ist noch keinem Material zugeordnet.'];
        foreach ([$this->user(self::MEMBER), $this->user(self::OUTSIDER), null] as $user) {
            self::assertSame($neutral, $this->resolver->resolve($code, $user)->toArray());
        }
        self::assertSame(['reserved', 0, null], array_values($this->conn->fetchAssociative('SELECT status, scan_count, last_scanned_at FROM public_code WHERE public_code = ?', [$code])), 'Scannen verändert nichts');
    }

    public function testCodeOfAnUnreleasedBlockStaysNeutralForManagersToo(): void
    {
        self::assertNull($this->resolver->resolve($this->reservedCode(false), $this->user(self::MANAGER))->department);
    }

    private function offer(string $id, array $over = []): void
    {
        $this->conn->executeStatement(
            "INSERT INTO department_grossanlass_offer (id, department_id, title, description, price_chf, quantity, item_condition, pickup_place, visibility, status, available_until, created_at, updated_at) VALUES (?, ?, ?, '', ?, 1, 'good', '', ?, ?, ?, now(), now())",
            [$id, self::GA, $over['title'] ?? 'Holzlatten', $over['price'] ?? '12.50', $over['visibility'] ?? 'public', $over['status'] ?? 'published', $over['until'] ?? null],
        );
    }

    public function testOfferExternalShowsEventTitleAndPriceButNoPersonalData(): void
    {
        $this->offer('gofqr0000000000001');
        $code = $this->code('offer', 'gofqr0000000000001', self::GA);

        $visitor = $this->resolver->resolve($code, null)->toArray();

        self::assertSame('external', $visitor['view']);
        self::assertSame(['event_name' => 'Pfingstlager 2027', 'state' => 'open', 'offer_title' => 'Holzlatten', 'price_chf' => '12.50'], $visitor['data']);
        self::assertStringNotContainsString('ousqr', json_encode($visitor, JSON_THROW_ON_ERROR));
    }

    public function testOfferOutsideTheShopWindowOnlyShowsTheClosedState(): void
    {
        $this->offer('gofqr0000000000002');
        $this->offer('gofqr0000000000003', ['status' => 'closed']);
        $this->conn->executeStatement("UPDATE department_grossanlass_config SET shop_closes_at = '2020-01-01' WHERE department_id = ?", [self::GA]);
        $expired = $this->code('offer', 'gofqr0000000000002', self::GA);
        $this->conn->executeStatement("UPDATE department_grossanlass_config SET shop_closes_at = NULL WHERE department_id = ?", [self::GA]);
        $closedByStatus = $this->code('offer', 'gofqr0000000000003', self::GA);

        $this->conn->executeStatement("UPDATE department_grossanlass_config SET shop_closes_at = '2020-01-01' WHERE department_id = ?", [self::GA]);
        self::assertSame(['event_name' => 'Pfingstlager 2027', 'state' => 'closed'], $this->resolver->resolve($expired, null)->toArray()['data']);
        $this->conn->executeStatement("UPDATE department_grossanlass_config SET shop_closes_at = NULL WHERE department_id = ?", [self::GA]);
        self::assertSame(['event_name' => 'Pfingstlager 2027', 'state' => 'closed'], $this->resolver->resolve($closedByStatus, null)->toArray()['data']);
    }

    public function testDraftOrNonPublicOfferBehavesLikeNotExisting(): void
    {
        $this->offer('gofqr0000000000004', ['status' => 'draft']);
        $this->offer('gofqr0000000000005', ['visibility' => 'organisation']);
        foreach (['gofqr0000000000004', 'gofqr0000000000005'] as $id) {
            $result = $this->resolver->resolve($this->code('offer', $id, self::GA), null);
            self::assertSame('inactive', $result->state, $id);
            self::assertArrayNotHasKey('data', $result->toArray());
        }
    }

    public function testOfferInternalViewNamesTheOfferAndTheDepartmentForMembers(): void
    {
        $this->offer('gofqr0000000000006', ['status' => 'draft']);
        $code = $this->code('offer', 'gofqr0000000000006', self::GA);

        $member = $this->resolver->resolve($code, $this->user(self::MEMBER))->toArray();

        self::assertSame('internal', $member['view']);
        self::assertSame(['offer_id' => 'gofqr0000000000006', 'department_id' => self::GA], $member['data']);
    }

    public function testEverySuccessfulScanIsCounted(): void
    {
        $this->material();
        $code = $this->code('batch', 'mbaqr0000000000001', self::D1);

        $this->resolver->resolve($code, null);
        $this->resolver->resolve($code, $this->user(self::MEMBER));
        $this->resolver->resolve(PublicCodeFormat::fromSeed('nirgends'), null);

        self::assertSame(2, (int) $this->conn->fetchOne('SELECT scan_count FROM public_code WHERE public_code = ?', [$code]));
        self::assertNotNull($this->conn->fetchOne('SELECT last_scanned_at FROM public_code WHERE public_code = ?', [$code]));
    }
}

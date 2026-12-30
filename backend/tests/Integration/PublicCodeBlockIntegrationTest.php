<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\MaterialBatch;
use App\Entity\PublicCode;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Public\PublicCodeBlockService;
use App\Service\Public\PublicCodeFormat;
use App\Service\Public\PublicCodeService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Etikettencodes auf Vorrat (knowledge/02_core/02): Block reservieren, freigeben, Code einer Charge zuordnen. */
final class PublicCodeBlockIntegrationTest extends TestCase
{
    use IsolatedDatabase;

    private const D1 = 'odpcb0000000000000a1';
    private const D2 = 'odpcb0000000000000b1';
    private const USER = 'ouscb00000000000000a';
    private const B1 = 'mbacb00000000000000a';
    private const B2 = 'mbacb00000000000000b';

    private EntityManagerInterface $em;
    private Connection $conn;
    private PublicCodeBlockService $blocks;

    protected function setUp(): void
    {
        $this->em = $this->isolatedEntityManager([self::D1, self::D2]);
        $this->conn = $this->em->getConnection();
        $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES ('oprcb00000000000000a','cb@example.org','T','T','T','[\"ROLE_USER\"]',now(),now())");
        $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?, 'oprcb00000000000000a','active','pw',true,now(),now())", [self::USER]);
        $this->conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('mitcb00000000000000a', ?, 'Zelt', now(), now())", [self::D1]);
        foreach ([self::B1, self::B2] as $id) {
            $this->conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES (?, 'mitcb00000000000000a', current_date, 1, now())", [$id]);
        }
        $logs = new LogService($this->em);
        $this->blocks = new PublicCodeBlockService($this->em, new PublicCodeService($this->em, 'https://app.ematchef.test', 'https://qr.ematchef.test', $logs), $logs);
    }

    protected function tearDown(): void
    {
        $this->releaseIsolatedDatabase($this->em ?? null);
    }

    private function user(): User
    {
        return $this->em->find(User::class, self::USER);
    }

    private function batch(string $id = self::B1): MaterialBatch
    {
        return $this->em->find(MaterialBatch::class, $id);
    }

    /** @return list<string> */
    private function codes(string $departmentId = self::D1, int $quantity = 2, bool $release = true): array
    {
        $block = $this->blocks->reserve($departmentId, 'Rolle', $quantity, $this->user());
        if ($release) {
            $this->blocks->release((string) $block->getId(), $this->user());
        }

        return $this->conn->fetchFirstColumn('SELECT public_code FROM public_code WHERE block_id = ? ORDER BY public_code', [$block->getId()]);
    }

    private function assertStatus(int $status, callable $call): void
    {
        try {
            $call();
        } catch (HttpExceptionInterface $e) {
            self::assertSame($status, $e->getStatusCode(), $e->getMessage());

            return;
        }
        self::fail('Erwartet: ' . $status);
    }

    public function testBlockHoldsHundredDistinctValidReservedCodes(): void
    {
        $codes = $this->codes(quantity: 100, release: false);

        self::assertCount(100, array_unique($codes));
        self::assertSame([], array_filter($codes, static fn (string $c): bool => !PublicCodeFormat::isValid($c)));
        $row = $this->blocks->list(self::D1)[0];
        self::assertSame([100, 0, 0, 100, null], [$row['free'], $row['assigned'], $row['blocked'], $row['quantity'], $row['released_at']]);
        self::assertSame([], $this->blocks->list(self::D2));
        self::assertSame('code_block.reserved', $this->conn->fetchOne('SELECT action FROM log_dep_material WHERE department_id = ?', [self::D1]));
    }

    public function testReserveRejectsGrossanlassAndWrongQuantity(): void
    {
        $this->assertStatus(400, fn () => $this->blocks->reserve(self::D1, 'Rolle', 0, $this->user()));
        $this->assertStatus(400, fn () => $this->blocks->reserve(self::D1, 'Rolle', PublicCodeBlockService::MAX_QUANTITY + 1, $this->user()));
        $this->assertStatus(400, fn () => $this->blocks->reserve(self::D1, ' ', 5, $this->user()));
        $this->assertStatus(404, fn () => $this->blocks->reserve('odpgibtesnicht', 'Rolle', 5, $this->user()));
        $this->conn->executeStatement('UPDATE department SET is_grossanlass = true WHERE id = ?', [self::D2]);
        $this->assertStatus(400, fn () => $this->blocks->reserve(self::D2, 'Rolle', 5, $this->user()));
    }

    public function testAssignBindsTheCodeAndASecondAttemptConflicts(): void
    {
        [$code] = $this->codes();

        $entry = $this->blocks->assignToBatch(PublicCodeFormat::formatForPrint($code), $this->batch(), $this->user());

        self::assertSame(['active', 'batch', self::B1, self::USER], [$entry->getStatus(), $entry->getEntityType(), $entry->getEntityId(), $entry->getAssignedByUserId()]);
        self::assertNotNull($entry->getAssignedAt());
        $this->assertStatus(409, fn () => $this->blocks->assignToBatch($code, $this->batch(self::B2), $this->user()));
        self::assertSame(self::B1, $this->conn->fetchOne('SELECT entity_id FROM public_code WHERE public_code = ?', [$code]));
        $row = $this->blocks->list(self::D1)[0];
        self::assertSame([1, 1, 0], [$row['free'], $row['assigned'], $row['blocked']]);
        self::assertSame(1, (int) $this->conn->fetchOne("SELECT count(*) FROM log_dep_material WHERE action = 'batch.qr_assigned'"));
    }

    /** Der Code liegt schon als «reserviert» im Speicher, während eine andere Sitzung ihn vergibt: die Datenbank entscheidet. */
    public function testAssignChecksTheCurrentStateNotTheLoadedOne(): void
    {
        [$code] = $this->codes();
        self::assertSame('reserved', $this->em->getRepository(PublicCode::class)->findOneBy(['publicCode' => $code])->getStatus());
        $this->conn->executeStatement("UPDATE public_code SET status = 'active', entity_type = 'batch', entity_id = ? WHERE public_code = ?", [self::B2, $code]);

        $this->assertStatus(409, fn () => $this->blocks->assignToBatch($code, $this->batch(), $this->user()));
    }

    /** Zweite Verbindung mit gespeicherten Daten: solange die eine Zuordnung läuft, muss die andere auf dieselbe Zeile warten. */
    public function testConcurrentAssignWaitsForTheRowLock(): void
    {
        $url = (string) getenv('EMATCHEF_TEST_DB_URL');
        $other = DriverManager::getConnection((new \Doctrine\DBAL\Tools\DsnParser(['postgresql' => 'pdo_pgsql']))->parse($url));
        $code = PublicCodeFormat::generate();
        try {
            $other->executeStatement("INSERT INTO public_code_block (id,department_id,label,quantity,created_at,released_at) VALUES ('pcbcblock', ?, 'Rolle', 1, now(), now())", [self::D1]);
            $other->executeStatement("INSERT INTO public_code (id,department_id,public_code,is_public,status,version,created_at,scan_count,block_id) VALUES ('ppccblock', ?, ?, true, 'reserved', 1, now(), 0, 'pcbcblock')", [self::D1, $code]);

            $this->blocks->assignToBatch($code, $this->batch(), $this->user());

            $other->executeStatement("SET lock_timeout = '200ms'");
            try {
                $other->fetchOne('SELECT status FROM public_code WHERE public_code = ? FOR UPDATE', [$code]);
                self::fail('Die Zeile des Codes ist nicht gesperrt.');
            } catch (DriverException $e) {
                self::assertSame('55P03', $e->getSQLState());
            }
        } finally {
            $this->conn->rollBack();
            $other->executeStatement("DELETE FROM public_code WHERE id = 'ppccblock'");
            $other->executeStatement("DELETE FROM public_code_block WHERE id = 'pcbcblock'");
            $other->close();
        }
    }

    public function testForeignUnknownAndUnreleasedCodesAreRejected(): void
    {
        [$foreign] = $this->codes(self::D2);
        [$unreleased] = $this->codes(release: false);

        $this->assertStatus(404, fn () => $this->blocks->assignToBatch($foreign, $this->batch(), $this->user()));
        $this->assertStatus(404, fn () => $this->blocks->assignToBatch(PublicCodeFormat::generate(), $this->batch(), $this->user()));
        $this->assertStatus(404, fn () => $this->blocks->assignToBatch('hallo', $this->batch(), $this->user()));
        $this->assertStatus(409, fn () => $this->blocks->assignToBatch($unreleased, $this->batch(), $this->user()));
        self::assertSame(0, (int) $this->conn->fetchOne("SELECT count(*) FROM public_code WHERE status = 'active'"));
    }

    public function testExistingCodeIsNotReplacedWithoutRequest(): void
    {
        [$first, $second] = $this->codes();
        $this->blocks->assignToBatch($first, $this->batch(), $this->user());

        $this->assertStatus(409, fn () => $this->blocks->assignToBatch($second, $this->batch(), $this->user()));
        self::assertSame(['active', 'reserved'], $this->conn->fetchFirstColumn('SELECT status FROM public_code WHERE public_code IN (?, ?) ORDER BY status', [$first, $second]));
    }

    public function testReplacedCodeRedirectsToTheNewOne(): void
    {
        [$first, $second] = $this->codes();
        $this->blocks->assignToBatch($first, $this->batch(), $this->user());

        $this->blocks->assignToBatch($second, $this->batch(), $this->user(), true);

        self::assertSame(['inactive', $second], array_values($this->conn->fetchAssociative('SELECT status, redirect_to_code FROM public_code WHERE public_code = ?', [$first])));
        self::assertSame('active', $this->conn->fetchOne('SELECT status FROM public_code WHERE public_code = ?', [$second]));
        $row = $this->blocks->list(self::D1)[0];
        self::assertSame([0, 1, 1], [$row['free'], $row['assigned'], $row['blocked']]);
    }

    public function testEachCodePrintsOnceAndAMisprintIsReplaced(): void
    {
        $codes = $this->codes(quantity: 3, release: false);
        $id = (string) $this->conn->fetchOne('SELECT block_id FROM public_code WHERE public_code = ?', [$codes[0]]);
        $printed = [];
        $render = static function (array $batch) use (&$printed): string {
            $printed[] = $batch;

            return 'pdf';
        };

        self::assertSame('pdf', $this->blocks->print([$id => 1], false, $this->user(), $render));
        self::assertSame(0, $this->blocks->list(self::D1)[0]['unprinted']);

        $new = $this->blocks->replaceMisprint($id, PublicCodeFormat::formatForPrint($codes[1]), $this->user())->getPublicCode();
        self::assertSame('revoked', $this->conn->fetchOne('SELECT status FROM public_code WHERE public_code = ?', [$codes[1]]));
        $row = $this->blocks->list(self::D1)[0];
        self::assertSame([3, 1, 1], [$row['free'], $row['unprinted'], $row['blocked']]);

        // Nur der Ersatz ist noch offen; der bewusste Nachdruck nimmt alle freien, nie den gesperrten.
        $this->blocks->print([$id => 1], false, $this->user(), $render);
        $this->blocks->print([$id => 1], true, $this->user(), $render);
        self::assertSame([$codes, [$new]], [$printed[0], $printed[1]]);
        self::assertEqualsCanonicalizing([$codes[0], $codes[2], $new], $printed[2]);
        self::assertSame(['code_block.misprint' => 1, 'code_block.printed' => 2, 'code_block.reprinted' => 1], array_map('intval', $this->conn->fetchAllKeyValue("SELECT action, count(*) FROM log_dep_material WHERE action IN ('code_block.printed', 'code_block.reprinted', 'code_block.misprint') GROUP BY action ORDER BY action")));
        $this->assertStatus(409, fn () => $this->blocks->print([$id => 1], false, $this->user(), $render));
    }

    public function testMisprintOfAnotherBlockIsRefused(): void
    {
        [$code] = $this->codes(quantity: 1);
        $other = (string) $this->blocks->reserve(self::D1, 'Andere', 1, $this->user())->getId();

        $this->assertStatus(404, fn () => $this->blocks->replaceMisprint($other, $code, $this->user()));
    }

    public function testDatabaseRejectsReservedWithTargetAndActiveWithoutTarget(): void
    {
        [$code] = $this->codes();
        foreach (["entity_type = 'batch', entity_id = 'x'", "status = 'active'"] as $set) {
            $this->conn->executeStatement('SAVEPOINT chk');
            try {
                $this->conn->executeStatement("UPDATE public_code SET $set WHERE public_code = ?", [$code]);
                self::fail($set);
            } catch (DriverException $e) {
                self::assertSame('23514', $e->getSQLState());
                $this->conn->executeStatement('ROLLBACK TO SAVEPOINT chk');
            }
        }
    }
}

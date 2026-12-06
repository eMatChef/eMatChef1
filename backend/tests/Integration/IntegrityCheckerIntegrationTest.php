<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Service\Integrity\IntegrityChecker;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/** Läuft nur mit EMATCHEF_TEST_DB_URL (isolierte DB, Name `val_…` oder `…_test`), in zurückgerollter Transaktion. */
final class IntegrityCheckerIntegrationTest extends TestCase
{
    public function testFindsWrongRoleAdminRolesIdAndCode(): void
    {
        $url = getenv('EMATCHEF_TEST_DB_URL') ?: '';
        if ($url === '') {
            self::markTestSkipped('EMATCHEF_TEST_DB_URL nicht gesetzt.');
        }
        $dbName = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        if (!preg_match('/^val_|_test$/', $dbName) || $dbName === 'mvdb') {
            self::fail('Unsicherer Datenbankname: ' . $dbName);
        }
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        (new Dotenv())->usePutenv(false)->loadEnv(dirname(__DIR__, 2) . '/.env', 'APP_ENV', 'test', ['test']);
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;

        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $checker = new IntegrityChecker($em);
                self::assertSame([], $checker->check());

                $conn->executeStatement("INSERT INTO profile (id, email, roles, language, first_name, last_name, created_at, updated_at) VALUES ('zzz00000000000000001', 'a@b.test', '[\"ROLE_SUPERADMIN\",\"ROLE_SUBORGCHEF\"]', 'de', 'A', 'B', now(), now())");
                $conn->executeStatement('SET LOCAL session_replication_role = replica'); // Fremdschlüssel für die Fixture aus
                $conn->executeStatement("INSERT INTO public_code (id, entity_type, entity_id, department_id, public_code, is_public, status, version, created_at, scan_count) VALUES ('pco00000000000000001', 'x', 'y', 'dep00000000000000001', 'AAAAAAAAAAAAAAAAAA', false, 'active', 1, now(), 0)");

                $out = implode("\n", $checker->check());
                self::assertStringContainsString('mehrere Adminrollen', $out);
                self::assertStringContainsString('Prüfzeichen', $out);
                self::assertStringContainsString('profile: 1 ID(s)', $out);
            } finally {
                $conn->rollBack();
            }
        }, $url, [IntegrityChecker::class]);
    }
}

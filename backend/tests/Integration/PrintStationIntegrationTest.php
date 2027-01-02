<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\DepartmentPrintQueueController;
use App\Controller\DepartmentPrintSettingsController;
use App\Controller\PrintStationController;
use App\Controller\Public\PublicPrintStationController;
use App\Entity\DepartmentPrintQueueJob;
use App\Entity\User;
use App\Kernel;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Druckprogramm: Kopplung, Queue und Abruf. */
final class PrintStationIntegrationTest extends TestCase
{
    private const DEP = 'odpprnst00000000001';

    public function testPairingQueueAndClaim(): void
    {
        FreshKernel::run(function (Kernel $kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $this->seedDepartment($conn);
                $presetId = $this->createPreset($kernel, $em);

                /** @var PublicPrintStationController $public */
                $public = $kernel->getContainer()->get(PublicPrintStationController::class);
                $pairRes = $public->createPairing(new Request());
                self::assertSame(201, $pairRes->getStatusCode());
                $pairData = json_decode((string) $pairRes->getContent(), true);
                $token = $this->extractTokenFromPairUrl($pairData['pair_url']);

                /** @var PrintStationController $manage */
                $manage = $this->asUser($kernel, $em, 'mw', PrintStationController::class);
                self::assertSame(200, $manage->approve($token, new Request(content: json_encode([
                    'department_id' => self::DEP,
                    'name' => 'Test-PC',
                ])))->getStatusCode());

                $pollRes = $public->poll($pairData['request_id'], new Request(content: json_encode([
                    'poll_secret' => $pairData['poll_secret'],
                ])));
                $pollData = json_decode((string) $pollRes->getContent(), true);
                self::assertSame('approved', $pollData['status']);
                $auth = $pollData['auth'];

                $syncReq = new Request(server: ['HTTP_AUTHORIZATION' => $auth], content: json_encode([
                    'printers' => [['preset_id' => $presetId, 'os_printer_name' => 'Brother QL-720NW', 'enabled' => true]],
                ]));
                self::assertSame(200, $public->syncPrinters($syncReq)->getStatusCode());
                // Jeder Start des Druckprogramms meldet die Drucker erneut.
                self::assertSame(200, $public->syncPrinters($syncReq)->getStatusCode());

                /** @var DepartmentPrintQueueController $queue */
                $queue = $this->asUser($kernel, $em, 'u', DepartmentPrintQueueController::class);
                $pdf = base64_encode('%PDF-1.4 test');
                $createRes = $queue->create(self::DEP, new Request(content: json_encode([
                    'preset_id' => $presetId,
                    'title' => 'Test',
                    'item_count' => 1,
                    'pdf_base64' => $pdf,
                ])));
                self::assertSame(201, $createRes->getStatusCode());

                $status = json_decode((string) $queue->status(self::DEP)->getContent(), true);
                self::assertSame([$presetId], $status['preset_ids']);
                self::assertSame(400, $queue->create(self::DEP, new Request(content: json_encode([
                    'preset_id' => $presetId,
                    'pdf_base64' => base64_encode('kein PDF'),
                ])))->getStatusCode());

                $claimReq = new Request(server: ['HTTP_AUTHORIZATION' => $auth]);
                $claimRes = $public->claimJob($claimReq);
                $claimData = json_decode((string) $claimRes->getContent(), true);
                self::assertNotNull($claimData['job']['id']);

                self::assertSame('Brother QL-720NW', $claimData['job']['os_printer_name']);
                self::assertNull(json_decode((string) $public->claimJob($claimReq)->getContent(), true)['job']);

                $jobId = $claimData['job']['id'];
                self::assertSame(200, $public->jobPdf($jobId, $claimReq)->getStatusCode());
                $resultReq = new Request(server: ['HTTP_AUTHORIZATION' => $auth], content: json_encode(['success' => true]));
                self::assertSame(200, $public->jobResult($jobId, $resultReq)->getStatusCode());

                $job = $em->find(DepartmentPrintQueueJob::class, $jobId);
                self::assertInstanceOf(DepartmentPrintQueueJob::class, $job);
                self::assertSame(DepartmentPrintQueueJob::STATUS_DONE, $job->getStatus());
                self::assertSame(404, $public->jobPdf($jobId, $claimReq)->getStatusCode(), 'PDF ist nach dem Druck gelöscht');

                // Ohne freigegebenen Drucker nimmt die Warteschlange nichts an.
                $public->syncPrinters(new Request(server: ['HTTP_AUTHORIZATION' => $auth], content: json_encode(['printers' => []])));
                self::assertSame(400, $queue->create(self::DEP, new Request(content: json_encode([
                    'preset_id' => $presetId,
                    'pdf_base64' => $pdf,
                ])))->getStatusCode());
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [
            PublicPrintStationController::class,
            PrintStationController::class,
            DepartmentPrintQueueController::class,
            DepartmentPrintSettingsController::class,
        ]);
    }

    public function testOnlyMatwartMayApprovePairing(): void
    {
        FreshKernel::run(function (Kernel $kernel): void {
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $this->seedDepartment($conn);
                $public = $kernel->getContainer()->get(PublicPrintStationController::class);
                $pairData = json_decode((string) $public->createPairing(new Request())->getContent(), true);
                $token = $this->extractTokenFromPairUrl($pairData['pair_url']);

                $member = $this->asUser($kernel, $em, 'u', PrintStationController::class);
                self::assertSame(403, $member->approve($token, new Request(content: json_encode([
                    'department_id' => self::DEP,
                    'name' => 'X',
                ])))->getStatusCode());
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [PublicPrintStationController::class, PrintStationController::class]);
    }

    private function seedDepartment(\Doctrine\DBAL\Connection $conn): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgprnst00000000001','Org',now(),now())");
        $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgprnst00000000001',?,now(),now(),false,false)", [self::DEP, self::DEP]);
        foreach (['mw' => 'dep-mw', 'u' => 'dep-u'] as $key => $role) {
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','T','[\"ROLE_USER\"]',now(),now())", ["oprprnst$key", "prnst$key@example.org"]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousprnst$key", "oprprnst$key"]);
            $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ousprnst$key", self::DEP, $role]);
        }
    }

    private function createPreset(Kernel $kernel, EntityManagerInterface $em): string
    {
        $controller = $this->asUser($kernel, $em, 'mw', DepartmentPrintSettingsController::class);
        $model = $em->getRepository(\App\Entity\PrintDeviceModel::class)->findOneBy(['catalogKey' => 'brother_ql_720nw']);
        $media = $em->getRepository(\App\Entity\PrintMedia::class)->findOneBy(['catalogKey' => 'brother_dk_22205']);
        $res = $controller->createPreset(self::DEP, new Request(content: (string) json_encode([
            'name' => 'Brother',
            'device_model_id' => $model?->getId(),
            'media_id' => $media?->getId(),
            'is_default' => true,
        ])));
        $data = json_decode((string) $res->getContent(), true);

        return (string) $data['id'];
    }

    private function extractTokenFromPairUrl(string $url): string
    {
        if (preg_match('#/connect-print-station/([^/?]+)#', $url, $m)) {
            return rawurldecode($m[1]);
        }

        return '';
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function asUser(Kernel $kernel, EntityManagerInterface $em, string $key, string $class): object
    {
        $em->clear();
        $user = $em->find(User::class, "ousprnst$key");
        self::assertInstanceOf(User::class, $user);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $controller = $kernel->getContainer()->get($class);
        if (method_exists($controller, 'setContainer')) {
            $controller->setContainer($container);
        }

        return $controller;
    }
}

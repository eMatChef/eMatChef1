<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassHelper;
use App\Entity\DepartmentGrossanlassHelperAccess;
use App\Entity\User;
use App\Service\Mail\AppMailer;
use App\Service\Mail\MailLogKind;
use App\Service\Mail\MailOutboundSettingsStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Email;

/**
 * Einmalzugang für Helfer ohne Login. Der Link kommt per Mail, gilt 24 Stunden und ist in dieser Zeit mehrfach nutzbar.
 * Er zeigt nur die eigenen Einsätze und Aufgaben und lässt die eigene Verfügbarkeit erfassen. Das Token liegt nur als
 * SHA-256-Hash in der Datenbank; der Klartext steht allein im Link der Mail.
 */
final class GrossanlassHelperAccessService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassAccessService $access,
        private readonly GrossanlassHelperPoolService $helpers,
        private readonly AppMailer $mailer,
        private readonly MailOutboundSettingsStore $mailSettings,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendBaseUrl,
    ) {
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Verschickt einen neuen Link; frühere Links des Helfers bleiben bis zu ihrem Ablauf gültig, bis sie widerrufen werden.
     *
     * @return array{sent: bool, expires_at: string}
     */
    public function issue(Department $department, User $actor, string $helperId): array
    {
        [$row, $token] = $this->createAccess($department, $actor, $helperId);
        $helper = $this->findHelper($department, $helperId);
        $email = trim((string) $helper->getEmail());
        $url = rtrim($this->frontendBaseUrl, '/') . '/helfer/' . $token;
        $name = trim($helper->getFirstName() . ' ' . $helper->getLastName());
        $until = $row->getExpiresAt()->format('d.m.Y H:i');
        $message = (new Email())
            ->from($this->mailSettings->getFromAddressObject())
            ->to($email)
            ->subject('Dein Zugang zu ' . $department->getName())
            ->text(
                "Hallo {$name}\n\nHier ist dein persönlicher Link für «{$department->getName()}». Du siehst deine Einsätze und Aufgaben und kannst erfassen, wann du Zeit hast:\n\n{$url}\n\n"
                . "Der Link gilt bis {$until} und nur für dich. Gib ihn nicht weiter.\n\n"
                . "Hello {$name}\n\nThis is your personal link for “{$department->getName()}”: you can see your assignments and tasks and enter when you are available. The link is valid until {$until} and only for you.\n",
            );
        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($message, 'ga.helper_access'), null, $department->getId(), $department->getOrganisationId()));

        return ['sent' => true, 'expires_at' => $row->getExpiresAt()->format(\DateTimeInterface::ATOM)];
    }

    /**
     * Legt den Zugang an und liefert den Klartext-Token (nur hier und im Mail-Link).
     *
     * @return array{0: DepartmentGrossanlassHelperAccess, 1: string}
     */
    public function createAccess(Department $department, User $actor, string $helperId): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageStaffing($actor, $department)) {
            throw new \RuntimeException('Keine Berechtigung für den Helferpool');
        }
        $helper = $this->findHelper($department, $helperId);
        $email = trim((string) $helper->getEmail());
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Der Helfer hat keine gültige E-Mail-Adresse');
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $row = new DepartmentGrossanlassHelperAccess($department->getId(), $helper->getId(), self::hash($token), $actor->getId());
        $this->entityManager->persist($row);
        $this->entityManager->flush();


        return [$row, $token];
    }

    /** Widerruft alle noch gültigen Links eines Helfers. */
    public function revokeAll(Department $department, User $actor, string $helperId): int
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageStaffing($actor, $department)) {
            throw new \RuntimeException('Keine Berechtigung für den Helferpool');
        }
        $this->findHelper($department, $helperId);
        $count = 0;
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassHelperAccess::class)->findBy(['helperId' => $helperId, 'departmentId' => $department->getId(), 'revokedAt' => null]) as $row) {
            if (!$row->isActive(new \DateTime())) {
                continue;
            }
            $row->revoke();
            ++$count;
        }
        $this->entityManager->flush();

        return $count;
    }

    /** Löst ein Token auf; ungültig, abgelaufen oder widerrufen ergibt immer dieselbe Ausnahme. */
    public function resolve(string $token): DepartmentGrossanlassHelperAccess
    {
        $row = $token === '' ? null : $this->entityManager->getRepository(DepartmentGrossanlassHelperAccess::class)->findOneBy(['tokenHash' => self::hash($token)]);
        if (!$row instanceof DepartmentGrossanlassHelperAccess || !$row->isActive(new \DateTime())) {
            throw new \RuntimeException('Der Link ist ungültig oder abgelaufen');
        }
        $row->touch();
        $this->entityManager->flush();

        return $row;
    }

    /** @return array<string, mixed> */
    public function overview(DepartmentGrossanlassHelperAccess $access): array
    {
        $department = $this->department($access);
        $helper = $this->findHelper($department, $access->getHelperId());
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT a.id, a.starts_at, a.ends_at, a.status, t.title AS task_title, g.name AS group_name
             FROM department_grossanlass_staffing_assignment a
             JOIN department_grossanlass_staffing_need n ON n.id = a.need_id
             LEFT JOIN department_grossanlass_task t ON t.id = n.task_id
             LEFT JOIN "group" g ON g.id = t.group_id
             WHERE a.helper_id = ? AND a.department_id = ? AND a.status NOT IN (\'cancelled\', \'conflict\')
             ORDER BY a.starts_at',
            [$helper->getId(), $department->getId()],
        );

        return [
            'department_name' => $department->getName(),
            'helper_name' => trim($helper->getFirstName() . ' ' . $helper->getLastName()),
            'expires_at' => $access->getExpiresAt()->format(\DateTimeInterface::ATOM),
            'availability' => $this->helpers->availabilityOfHelper($helper->getId()),
            'assignments' => array_map(static fn (array $r): array => [
                'id' => $r['id'],
                'starts_at' => str_replace(' ', 'T', (string) $r['starts_at']),
                'ends_at' => str_replace(' ', 'T', (string) $r['ends_at']),
                'status' => $r['status'],
                'task_title' => $r['task_title'],
                'group_name' => $r['group_name'],
            ], $rows),
        ];
    }

    /** @return array<string, mixed> */
    public function addAvailability(DepartmentGrossanlassHelperAccess $access, mixed $from, mixed $to): array
    {
        return $this->helpers->addAvailabilityUnchecked($this->department($access), $access->getHelperId(), $from, $to);
    }

    public function removeAvailability(DepartmentGrossanlassHelperAccess $access, string $availabilityId): void
    {
        $this->helpers->removeAvailabilityUnchecked($this->department($access), $availabilityId, $access->getHelperId());
    }

    private function department(DepartmentGrossanlassHelperAccess $access): Department
    {
        $department = $this->entityManager->find(Department::class, $access->getDepartmentId());
        if (!$department instanceof Department) {
            throw new \RuntimeException('Der Link ist ungültig oder abgelaufen');
        }

        return $department;
    }

    private function findHelper(Department $department, string $helperId): DepartmentGrossanlassHelper
    {
        $helper = $this->entityManager->find(DepartmentGrossanlassHelper::class, $helperId);
        if (!$helper instanceof DepartmentGrossanlassHelper || $helper->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Helfer nicht gefunden');
        }

        return $helper;
    }
}

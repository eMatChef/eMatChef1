<?php

declare(strict_types=1);

namespace App\Service\Label;

use App\Entity\Department;
use App\Entity\InboxMessage;
use App\Entity\LabelOrder;
use App\Entity\Membership;
use App\Entity\User;
use App\Service\MembershipNotificationEmailResolver;
use App\Service\VerificationEmailService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mails und Nachrichten zu Etikettenbestellungen: an die bestellende Person und bei neuen Bestellungen an den Etikettenservice.
 * Läuft nach dem Speichern; ein Fehler ändert am Stand der Bestellung nichts.
 */
class LabelOrderNotifier
{
    private const MAIL_EVENTS = ['submitted', 'accepted', 'shipped', 'cancelled'];
    private const INBOX_EVENTS = ['accepted', 'shipped', 'cancelled'];

    private bool $mailsOff = false;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VerificationEmailService $mails,
        private readonly MembershipNotificationEmailResolver $notificationEmails,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    /** Demo-Seed: Nachrichten in der App ja, Mails nie. */
    public function withoutMails(\Closure $action): void
    {
        $this->mailsOff = true;
        try {
            $action();
        } finally {
            $this->mailsOff = false;
        }
    }

    /** @param non-empty-list<LabelOrder> $orders Bestellungen eines Departments; je bestellende Person entsteht eine Meldung */
    public function notify(array $orders, string $event): void
    {
        if (!\in_array($event, self::MAIL_EVENTS, true)) {
            return;
        }
        $this->attempt($orders, $event, function () use ($orders, $event): void {
            $department = $this->entityManager->find(Department::class, $orders[0]->getDepartmentId());
            if ($department === null) {
                return;
            }
            $byBuyer = [];
            foreach ($orders as $order) {
                $byBuyer[(string) $order->getCreatedByUserId()][] = $order;
            }
            foreach ($byBuyer as $buyerId => $own) {
                $buyer = $this->entityManager->find(User::class, (string) $buyerId);
                if ($buyer === null) {
                    continue;
                }
                if (\in_array($event, self::INBOX_EVENTS, true)) {
                    $this->attempt($own, $event, fn () => $this->message($own, $event, $department, $buyer));
                }
                $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $buyer->getId(), 'departmentId' => $department->getId()]);
                $email = $membership !== null ? $this->notificationEmails->effectiveEmail($membership) : (string) $buyer->getProfile()?->getEmail();
                $this->mail($own, $event, $department, $buyer, $email, '/shop/orders?department=' . $department->getId() . '&order=' . $own[0]->getId());
            }
            if ($event === 'submitted') {
                foreach ($this->servicePeople() as $user) {
                    $this->mail($orders, 'new', $department, $user, (string) $user->getProfile()?->getEmail(), '/etikettenservice?tab=new');
                }
            }
        });
    }

    /** @param non-empty-list<LabelOrder> $orders eines Departments, neu dieser Person zugewiesen; ohne Preise */
    public function assigned(array $orders, User $user): void
    {
        $this->attempt($orders, 'assigned', function () use ($orders, $user): void {
            $department = $this->entityManager->find(Department::class, $orders[0]->getDepartmentId());
            if ($department === null) {
                return;
            }
            // Nachrichten liegen je Department: in das eigene der Person, nicht in das bestellende.
            $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $user->getId()], ['isPrimary' => 'DESC', 'departmentId' => 'ASC']);
            $own = $membership === null ? null : $this->entityManager->find(Department::class, $membership->getDepartmentId());
            if ($own !== null) {
                $this->attempt($orders, 'assigned', fn () => $this->message($orders, 'assigned', $department, $user, $own));
            }
            $email = $membership !== null ? $this->notificationEmails->effectiveEmail($membership) : (string) $user->getProfile()?->getEmail();
            $this->mail($orders, 'assigned', $department, $user, $email, '/etikettenservice?tab=print');
        });
    }

    /** @param non-empty-list<LabelOrder> $orders */
    private function mail(array $orders, string $event, Department $department, User $user, string $email, string $path): void
    {
        if ($email !== '' && !$this->mailsOff) {
            $this->attempt($orders, $event, fn () => $this->mails->sendLabelOrderNotification($user, $email, $event, $orders, $department->getName(), rtrim($this->frontendUrl, '/') . $path));
        }
    }

    /** @param non-empty-list<LabelOrder> $orders */
    private function message(array $orders, string $event, Department $department, User $buyer, ?Department $inbox = null): void
    {
        $texts = $this->mails->labelOrderTexts($buyer, $event, $orders, $department->getName());
        $row = new InboxMessage();
        $row->setDepartment($inbox ?? $department);
        $row->setCategory(InboxMessage::CATEGORY_USER_MESSAGE);
        $row->setType($event === 'assigned' ? 'label_print' : 'label_order');
        $row->setRecipientScope(InboxMessage::RECIPIENT_USER);
        $row->setRecipientUserId($buyer->getId());
        $row->setSubject($texts['title']);
        $row->setBody($texts['text'] . "\n\n" . $texts['orders']);
        $row->setSourceRefId($orders[0]->getId());
        $row->setPayload(['sender_name' => 'eMatChef Etikettenservice', 'sender_avatar_initials' => 'eM', 'event' => $event]);
        $this->entityManager->persist($row);
        $this->entityManager->flush();
    }

    /** @return list<User> Personen mit der Freigabe, sonst die Superadmins */
    private function servicePeople(): array
    {
        foreach ([LabelOrderService::SERVICE_ROLE, 'ROLE_SUPERADMIN'] as $role) {
            $ids = $this->userIdsWithRole([$role]);
            if ($ids !== []) {
                return $this->entityManager->getRepository(User::class)->findBy(['id' => $ids]);
            }
        }

        return [];
    }

    /**
     * @param non-empty-list<string> $roles
     * @return list<string> aktive Benutzer mit mindestens einer dieser Rollen
     */
    public function userIdsWithRole(array $roles): array
    {
        return $this->entityManager->getConnection()->fetchFirstColumn(
            "SELECT u.id FROM \"user\" u JOIN profile p ON p.id = u.profile_id WHERE u.state = 'active' AND EXISTS (SELECT 1 FROM jsonb_array_elements_text(CAST(p.roles AS jsonb)) r WHERE r IN (?)) ORDER BY u.id",
            [$roles],
            [ArrayParameterType::STRING],
        );
    }

    /** @param non-empty-list<LabelOrder> $orders */
    private function attempt(array $orders, string $event, \Closure $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->logger->warning('Meldung zur Etikettenbestellung nicht versendet', ['order_ids' => array_map(static fn (LabelOrder $order): ?string => $order->getId(), $orders), 'event' => $event, 'error' => $e->getMessage()]);
        }
    }
}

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
    private const INBOX_EVENTS = ['accepted', 'shipped'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VerificationEmailService $mails,
        private readonly MembershipNotificationEmailResolver $notificationEmails,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    public function notify(LabelOrder $order, string $event): void
    {
        if (!\in_array($event, self::MAIL_EVENTS, true)) {
            return;
        }
        $this->attempt($order, $event, function () use ($order, $event): void {
            $department = $this->entityManager->find(Department::class, $order->getDepartmentId());
            $buyer = $order->getCreatedByUserId() !== null ? $this->entityManager->find(User::class, $order->getCreatedByUserId()) : null;
            if ($department === null) {
                return;
            }
            if ($buyer !== null && \in_array($event, self::INBOX_EVENTS, true)) {
                $this->attempt($order, $event, fn () => $this->message($order, $event, $department, $buyer));
            }
            if ($buyer !== null) {
                $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $buyer->getId(), 'departmentId' => $department->getId()]);
                $email = $membership !== null ? $this->notificationEmails->effectiveEmail($membership) : (string) $buyer->getProfile()?->getEmail();
                $this->mail($order, $event, $department, $buyer, $email, '/shop?area=labels&department=' . $department->getId());
            }
            if ($event === 'submitted') {
                foreach ($this->servicePeople() as $user) {
                    $this->mail($order, 'new', $department, $user, (string) $user->getProfile()?->getEmail(), '/etikettenservice?tab=new');
                }
            }
        });
    }

    private function mail(LabelOrder $order, string $event, Department $department, User $user, string $email, string $path): void
    {
        if ($email !== '') {
            $this->attempt($order, $event, fn () => $this->mails->sendLabelOrderNotification($user, $email, $event, $order, $department->getName(), rtrim($this->frontendUrl, '/') . $path));
        }
    }

    private function message(LabelOrder $order, string $event, Department $department, User $buyer): void
    {
        $texts = $this->mails->labelOrderTexts($buyer, $event, $order, $department->getName());
        $row = new InboxMessage();
        $row->setDepartment($department);
        $row->setCategory(InboxMessage::CATEGORY_USER_MESSAGE);
        $row->setType('label_order');
        $row->setRecipientScope(InboxMessage::RECIPIENT_USER);
        $row->setRecipientUserId($buyer->getId());
        $row->setSubject($texts['title']);
        $row->setBody($texts['text']);
        $row->setSourceRefId($order->getId());
        $row->setPayload(['sender_name' => 'eMatChef Etikettenservice']);
        $this->entityManager->persist($row);
        $this->entityManager->flush();
    }

    /** @return list<User> Personen mit der Freigabe, sonst die Superadmins */
    private function servicePeople(): array
    {
        foreach ([LabelOrderService::SERVICE_ROLE, 'ROLE_SUPERADMIN'] as $role) {
            $ids = $this->entityManager->getConnection()->fetchFirstColumn(
                "SELECT u.id FROM \"user\" u JOIN profile p ON p.id = u.profile_id WHERE u.state = 'active' AND CAST(p.roles AS jsonb) @> CAST(? AS jsonb) ORDER BY u.id",
                [json_encode([$role], JSON_THROW_ON_ERROR)],
            );
            if ($ids !== []) {
                return $this->entityManager->getRepository(User::class)->findBy(['id' => $ids]);
            }
        }

        return [];
    }

    private function attempt(LabelOrder $order, string $event, \Closure $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->logger->warning('Meldung zur Etikettenbestellung nicht versendet', ['order_id' => $order->getId(), 'event' => $event, 'error' => $e->getMessage()]);
        }
    }
}

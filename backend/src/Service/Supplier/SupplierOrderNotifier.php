<?php

declare(strict_types=1);

namespace App\Service\Supplier;

use App\Entity\Department;
use App\Entity\InboxMessage;
use App\Entity\Membership;
use App\Entity\SupplierCompany;
use App\Entity\SupplierMembership;
use App\Entity\SupplierOrder;
use App\Entity\User;
use App\Service\MembershipNotificationEmailResolver;
use App\Service\VerificationEmailService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mails und Nachrichten zu Bestellanfragen. Läuft nach dem Speichern; ein Fehler ändert am Stand der Anfrage nichts.
 */
class SupplierOrderNotifier
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VerificationEmailService $mails,
        private readonly MembershipNotificationEmailResolver $notificationEmails,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    /**
     * Wer bei der Firma eine Anfrage bekommt: die hinterlegte Adresse, sonst alle Personen mit Zugriff. Leer = nicht erreichbar.
     * Nur eine Adresse genügt: In der Mail stehen alle Angaben, die Firma kann sich direkt melden.
     *
     * @return array<string, User|null> E-Mail => Person
     */
    public function companyRecipients(SupplierCompany $company): array
    {
        $email = trim((string) $company->getSupplierAddress()?->getEmail());
        $members = [];
        foreach ($this->entityManager->getRepository(SupplierMembership::class)->findBy(['supplierCompanyId' => $company->getId()], ['userId' => 'ASC']) as $membership) {
            $user = $membership->getUser();
            $address = (string) $user->getProfile()?->getEmail();
            if ($user->getState() === 'active' && $address !== '') {
                $members[$address] = $user;
            }
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? [$email => $members[$email] ?? null] : $members;
    }

    /** @param 'new'|'accepted'|'cancelled' $event */
    public function notifyCompany(SupplierOrder $order, string $event): void
    {
        $this->attempt($order, $event, function () use ($order, $event): void {
            $company = $this->entityManager->find(SupplierCompany::class, $order->getSupplierCompanyId());
            if ($company === null) {
                return;
            }
            foreach ($this->companyRecipients($company) as $email => $user) {
                $this->mail($order, $event, $company, (string) $email, $user, '/supplier/' . $company->getId() . '/orders?order=' . $order->getId());
            }
        });
    }

    /** An die bestellende Person: Mail immer, Nachricht in der App bei jeder Antwort der Firma. */
    public function notifyBuyer(SupplierOrder $order, string $event): void
    {
        $this->attempt($order, $event, function () use ($order, $event): void {
            $company = $this->entityManager->find(SupplierCompany::class, $order->getSupplierCompanyId());
            $department = $this->entityManager->find(Department::class, $order->getDepartmentId());
            $buyer = $this->entityManager->find(User::class, $order->getCreatedByUserId());
            if ($company === null || $department === null || $buyer === null) {
                return;
            }
            if ($event !== 'requested') {
                $this->attempt($order, $event, fn () => $this->message($order, $event, $company, $department, $buyer));
            }
            $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $buyer->getId(), 'departmentId' => $department->getId()]);
            $email = $membership !== null ? $this->notificationEmails->effectiveEmail($membership) : (string) $buyer->getProfile()?->getEmail();
            if ($email !== '') {
                $this->mail($order, $event, $company, $email, $buyer, '/shop/orders?department=' . $department->getId() . '&order=' . $order->getId());
            }
        });
    }

    private function mail(SupplierOrder $order, string $event, SupplierCompany $company, string $email, ?User $user, string $path): void
    {
        $department = $this->entityManager->find(Department::class, $order->getDepartmentId());
        $this->attempt($order, $event, fn () => $this->mails->sendSupplierOrderNotification($user, $email, $event, $order, $company->getName(), $department?->getName() ?? '', rtrim($this->frontendUrl, '/') . $path));
    }

    private function message(SupplierOrder $order, string $event, SupplierCompany $company, Department $department, User $buyer): void
    {
        $texts = $this->mails->supplierOrderTexts($buyer, $event, $order, $company->getName(), $department->getName());
        $row = new InboxMessage();
        $row->setDepartment($department);
        $row->setCategory(InboxMessage::CATEGORY_USER_MESSAGE);
        $row->setType('supplier_order');
        $row->setRecipientScope(InboxMessage::RECIPIENT_USER);
        $row->setRecipientUserId($buyer->getId());
        $row->setSubject($texts['title']);
        $row->setBody($texts['text'] . ($order->getReply() !== null ? "\n\n" . $order->getReply() : ''));
        $row->setSourceRefId($order->getId());
        $row->setPayload(['sender_name' => $company->getName(), 'event' => $event]);
        $this->entityManager->persist($row);
        $this->entityManager->flush();
    }

    private function attempt(SupplierOrder $order, string $event, \Closure $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->logger->warning('Meldung zur Bestellanfrage nicht versendet', ['order_id' => $order->getId(), 'event' => $event, 'error' => $e->getMessage()]);
        }
    }
}

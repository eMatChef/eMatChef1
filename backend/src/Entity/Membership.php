<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'membership')]
#[ORM\UniqueConstraint(name: 'uniq_membership_role_chief', columns: ['department_id', 'role'], options: ['where' => '(is_role_chief = true)'])]
class Membership
{
    #[ORM\Id]
    #[ORM\Column(name: 'user_id', type: 'string', length: 25)]
    private string $userId;

    #[ORM\Id]
    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'memberships')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Department::class, inversedBy: 'memberships')]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    #[ORM\Column(type: 'string', length: 20)]
    #[Assert\Choice(choices: [
        'dep-mw', 'dep-dc', 'dep-l1', 'dep-l2', 'dep-l3', 'dep-u',
        'ga-mw', 'ga-cmw', 'ga-dc', 'ga-komm', 'ga-spon', 'ga-lw', 'ga-clw', 'ga-bl', 'ga-hv', 'ga-subhv', 'ga-u', 'ga-b', 'ga-h', 'ga-archiveviewer',
    ], message: 'Ungültige Rolle')]
    private string $role = 'dep-u';

    #[ORM\Column(name: 'is_primary', type: 'boolean', options: ['default' => false])]
    private bool $isPrimary = false;

    /** J+S-Coach-Flag (Zusatz zur Rolle, wie Gruppenchef ★). */
    #[ORM\Column(name: 'is_js_coach', type: 'boolean', options: ['default' => false])]
    private bool $isJsCoach = false;

    /** Helfer-Flag (Zusatz zur Rolle, verleiht keine Rechte). */
    #[ORM\Column(name: 'is_helper', type: 'boolean', options: ['default' => false])]
    private bool $isHelper = false;

    /** Rollenchef (Entscheid PO, 2026-10-27): im Grossanlass einmalig je Rolle; als Funktion der Mitgliedschaft, nicht als eigene Rolle. */
    #[ORM\Column(name: 'is_role_chief', type: 'boolean', options: ['default' => false])]
    private bool $isRoleChief = false;

    /** Empfänger für Mails dieses Departments. Leer = Hauptadresse (Profil). */
    #[ORM\Column(name: 'notification_email', type: 'string', length: 180, nullable: true)]
    private ?string $notificationEmail = null;

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function setUserId(string $userId): self
    {
        $this->userId = $userId;
        return $this;
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function setDepartmentId(string $departmentId): self
    {
        $this->departmentId = $departmentId;
        return $this;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): self
    {
        $this->user = $user;
        $this->userId = $user->getId();
        return $this;
    }

    public function getDepartment(): Department
    {
        return $this->department;
    }

    public function setDepartment(Department $department): self
    {
        $this->department = $department;
        $this->departmentId = $department->getId();
        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): self
    {
        $this->role = $role;
        return $this;
    }

    public function getIsPrimary(): bool
    {
        return $this->isPrimary;
    }

    public function setIsPrimary(bool $isPrimary): self
    {
        $this->isPrimary = $isPrimary;
        return $this;
    }

    public function getIsJsCoach(): bool
    {
        return $this->isJsCoach;
    }

    public function setIsJsCoach(bool $isJsCoach): self
    {
        $this->isJsCoach = $isJsCoach;
        return $this;
    }

    public function isRoleChief(): bool
    {
        return $this->isRoleChief;
    }

    public function setIsRoleChief(bool $isRoleChief): self
    {
        $this->isRoleChief = $isRoleChief;
        return $this;
    }

    public function getIsHelper(): bool
    {
        return $this->isHelper;
    }

    public function setIsHelper(bool $isHelper): self
    {
        $this->isHelper = $isHelper;
        return $this;
    }

    public function getNotificationEmail(): ?string
    {
        return $this->notificationEmail;
    }

    public function setNotificationEmail(?string $notificationEmail): self
    {
        $normalized = strtolower(trim((string) $notificationEmail));
        $this->notificationEmail = $normalized !== '' ? $normalized : null;

        return $this;
    }
}

<?php

namespace App\Command;

use App\Entity\ActivityGrossanlassProcurementLine;
use App\Entity\ActivityGrossanlassRound;
use App\Entity\ActivityGrossanlassWishLine;
use App\Entity\ActivityGrossanlassWishResponse;
use App\Entity\User;
use App\Entity\Profile;
use App\Entity\Department;
use App\Entity\Membership;
use App\Service\Auth\TotpService;
use App\Service\Bootstrap\DevBootstrapContextService;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Bootstrap\DemoGrossanlassSeedService;
use App\Service\Bootstrap\DemoSupplierSeedService;
use App\Util\DemoAccounts;
use App\Util\DemoUserNames;
use App\Util\E2eSmokeUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-role-users',
    description: 'Legt Demo-Konten (demo-accounts.json) an/aktualisiert sie; Löschen nur mit --delete-demo-users und Freigabe'
)]
class CreateRoleUsersCommand extends Command
{
    /** Seed-Passwort für alle Demo-User (entspricht demo-accounts.json) */
    public const DEMO_PASSWORD = 'test!ematchef';

    /**
     * Demo-Konten je Rolle: Anzeigename, Profilrollen (globale Admin-Rollen stehen in profile.roles) und Mitgliedschaftsrolle
     * (null = globale Rolle ohne Mitgliedschaft).
     *
     * @var array<string, array{label: string, profile: list<string>, membership: ?string}>
     */
    private const ROLE_SPECS = [
        'superadmin' => ['label' => 'Superadmin', 'profile' => ['ROLE_USER', 'ROLE_SUPERADMIN', 'ROLE_WEBADMIN'], 'membership' => null],
        'organisationschef' => ['label' => 'Organisationschef', 'profile' => ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], 'membership' => null],
        'suborgchef' => ['label' => 'Suborgchef', 'profile' => ['ROLE_USER', 'ROLE_SUBORGCHEF'], 'membership' => null],
        'matwart' => ['label' => 'Materialchef', 'profile' => ['ROLE_USER'], 'membership' => 'dep-mw'],
        'depchef' => ['label' => 'Departmentchef', 'profile' => ['ROLE_USER'], 'membership' => 'dep-dc'],
        'leader1' => ['label' => 'Leader 1', 'profile' => ['ROLE_USER'], 'membership' => 'dep-l1'],
        'leader2' => ['label' => 'Leader 2', 'profile' => ['ROLE_USER'], 'membership' => 'dep-l2'],
        'leader3' => ['label' => 'Leader 3', 'profile' => ['ROLE_USER'], 'membership' => 'dep-l3'],
        'user' => ['label' => 'User', 'profile' => ['ROLE_USER'], 'membership' => 'dep-u'],
    ];

    /**
     * @return array{label: string, profile: list<string>, membership: ?string}
     */
    private static function gaRole(string $membership): array
    {
        return ['label' => $membership, 'profile' => ['ROLE_USER'], 'membership' => $membership];
    }

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $passwordHasher,
        private DevBootstrapContextService $bootstrapContext,
        private DemoSupplierSeedService $demoSupplierSeed,
        private DemoGrossanlassSeedService $demoGrossanlassSeed,
        private DemoEnvironmentGuard $environmentGuard,
        private TotpService $totpService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'skip-delete',
            null,
            InputOption::VALUE_NONE,
            'Veraltet und wirkungslos: Löschen ist standardmässig aus (siehe --delete-demo-users)',
        );
        $this->addOption(
            'delete-demo-users',
            null,
            InputOption::VALUE_NONE,
            'Konten aus demo-accounts.json (exakte Adresse) vorher löschen und neu anlegen. Nur local/develop mit Freigabe (EMATCHEF_DEMO_DESTRUCTIVE=1 auf develop)',
        );
        $this->addOption(
            'department',
            null,
            InputOption::VALUE_REQUIRED,
            'ID des Demo-Departments für die Rollen-User (Standard: das eindeutige Department mit demo_mode)',
        );
        $this->addOption(
            'mark-department-demo',
            null,
            InputOption::VALUE_NONE,
            'Mit --department: das Department ausdrücklich als Demo (demo_mode) markieren',
        );
        $this->addOption(
            'with-ga-demo',
            null,
            InputOption::VALUE_NONE,
            'Demo-Grossanlass-Department + PFF-Szenario anlegen (Standard: aus)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $denial = $this->environmentGuard->additiveDenial();
        if ($denial !== null) {
            $io->error($denial . ' Demo-Konten werden nur in freigegebenen Umgebungen angelegt.');

            return Command::FAILURE;
        }
        $deleteDemoUsers = (bool) $input->getOption('delete-demo-users');
        if ($deleteDemoUsers) {
            $denial = $this->environmentGuard->destructiveDenial();
            if ($denial !== null) {
                $io->error($denial);

                return Command::FAILURE;
            }
        }

        $io->title('Erstelle Benutzer für alle Rollen');

        try {
            [$organisation, $department] = $this->bootstrapContext->findOwnedDemoOrganisationAndDepartment(
                ($input->getOption('department') ?: null),
                (bool) $input->getOption('mark-department-demo'),
            );
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($input->getOption('with-ga-demo')) {
            try {
                $this->demoGrossanlassSeed->assertLegacyDepartmentAvailable($organisation);
            } catch (\RuntimeException $e) {
                $io->error($e->getMessage());

                return Command::FAILURE;
            }
        }

        if ($this->environmentGuard->destructiveDenial() === null) {
            $this->migrateLegacyDemoEmails($io);
        } else {
            $io->note('Umbenennung alter *@ematchef.ch-Konten übersprungen (nur local/develop mit Freigabe).');
        }

        if (!$deleteDemoUsers) {
            $io->note('Bestehende Konten werden nicht gelöscht (nur anlegen/aktualisieren).');
        } else {
        // Nur Konten mit exakter Adresse aus demo-accounts.json (ausser Superadmin, Lieferant, E2E-Smoke)
        $io->section('Lösche alte Demo-Konten...');
        $allUsers = $this->em->getRepository(User::class)->findAll();
        $deletedCount = 0;
        $superadminProfile = $this->em->getRepository(Profile::class)->findOneBy(['email' => DemoAccounts::email('superadmin')]);
        $superadminKeep = $superadminProfile
            ? $this->em->getRepository(User::class)->findOneBy(['profileId' => $superadminProfile->getId()])
            : null;
        foreach ($allUsers as $user) {
            $profile = $user->getProfile();
            if (!$profile || !DemoAccounts::isSeedOwnedEmail($profile->getEmail())) {
                continue;
            }
            // Lieferant wird idempotent weiterverwendet (Supplier-Mitgliedschaft nicht anfassen)
            if ($profile->getEmail() === DemoAccounts::email('supplier')) {
                continue;
            }
            // Superadmin bleibt (created_by für GA-Runden u. a.)
            if ($profile->getEmail() === DemoAccounts::email('superadmin')) {
                continue;
            }
            // E2E-Smoke bleibt erhalten (wird von app:ensure-e2e-user / app:dev-demo:reset gepflegt)
            if (E2eSmokeUser::isExcluded($profile->getEmail())) {
                continue;
            }
            if ($superadminKeep instanceof User && $superadminKeep->getId() !== $user->getId()) {
                $this->reassignCreatedByReferences($user->getId(), $superadminKeep->getId());
            }
            // Lösche Membership-Zuordnungen
            $memberships = $this->em->getRepository(Membership::class)
                ->findBy(['userId' => $user->getId()]);
            foreach ($memberships as $m) {
                $this->em->remove($m);
            }
            // Lösche User und Profile
            $this->em->remove($user);
            $this->em->remove($profile);
            $deletedCount++;
        }
        $this->em->flush();
        $io->success("$deletedCount alte Test-User gelöscht");
        }

        // Erstelle einen Superadmin als Erstes (wird als createdBy verwendet)
        $io->section('Erstelle Superadmin...');
        $superadminUser = $this->createUser(
            DemoAccounts::email('superadmin'),
            DemoUserNames::firstNameForEmail(DemoAccounts::email('superadmin')),
            self::ROLE_SPECS['superadmin']['label'],
            DemoUserNames::firstNameForEmail(DemoAccounts::email('superadmin')),
            self::ROLE_SPECS['superadmin'],
            $department,
            true
        );
        $this->em->flush();
        $io->success('Superadmin erstellt: ' . DemoAccounts::email('superadmin') . ' / ' . self::DEMO_PASSWORD);

        // Erstelle für jede andere Rolle einen Benutzer
        $io->section('Erstelle Benutzer für alle Rollen...');
        $roles = ['organisationschef', 'suborgchef', 'matwart', 'depchef', 'leader1', 'leader2', 'leader3', 'user'];

        foreach ($roles as $roleKey) {
            $role = self::ROLE_SPECS[$roleKey];
            $email = DemoAccounts::email($roleKey === 'organisationschef' ? 'orgchef' : $roleKey);
            $firstName = DemoUserNames::firstNameForEmail($email);
            $lastName = $role['label'];
            $nickname = $firstName;

            $this->createUser(
                $email,
                $firstName,
                $lastName,
                $nickname,
                $role,
                $department,
                false,
                $superadminUser
            );
            $io->text("✓ {$role['label']}: $email / " . self::DEMO_PASSWORD);
        }

        $this->em->flush();
        $io->success('Alle Rollen-Benutzer erfolgreich erstellt!');

        $gaSpecs = [
            ['email' => DemoAccounts::email('ga-mw'), 'first' => 'GA', 'last' => 'Materialchef', 'nick' => 'GA-MW', 'role' => self::gaRole('ga-mw')],
            ['email' => DemoAccounts::email('ga-cmw'), 'first' => 'GA', 'last' => 'Co-Materialchef', 'nick' => 'GA-CMW', 'role' => self::gaRole('ga-cmw')],
            ['email' => DemoAccounts::email('ga-ok'), 'first' => 'GA', 'last' => 'OK-Leitung', 'nick' => 'GA-OK', 'role' => self::gaRole('ga-dc')],
            ['email' => DemoAccounts::email('ga-komm'), 'first' => 'GA', 'last' => 'Kommunikation', 'nick' => 'GA-Komm', 'role' => self::gaRole('ga-komm')],
            ['email' => DemoAccounts::email('ga-spon'), 'first' => 'GA', 'last' => 'Sponsoring', 'nick' => 'GA-Spon', 'role' => self::gaRole('ga-spon')],
            ['email' => DemoAccounts::email('ga-lw'), 'first' => 'GA', 'last' => 'Logistikwart', 'nick' => 'GA-LW', 'role' => self::gaRole('ga-lw')],
            ['email' => DemoAccounts::email('ga-clw'), 'first' => 'GA', 'last' => 'Co-Logistikwart', 'nick' => 'GA-CLW', 'role' => self::gaRole('ga-clw')],
            ['email' => DemoAccounts::email('ga-bereich'), 'first' => 'GA', 'last' => 'Bereichsleitung', 'nick' => 'GA-BL', 'role' => self::gaRole('ga-bl')],
            ['email' => DemoAccounts::email('ga-helfer'), 'first' => 'GA', 'last' => 'Helfer', 'nick' => 'GA-Helfer', 'role' => self::gaRole('ga-u')],
        ];

        $io->section('Grossanlass-Rollen (Demo Grossanlass)…');
        if (!$input->getOption('with-ga-demo')) {
            $io->note('Überspringe Demo-Grossanlass (--with-ga-demo zum Anlegen). GA-User werden ohne Grossanlass-Dept aktualisiert.');
            $this->ensureGaUsersWithoutDepartment($gaSpecs, $superadminUser, $io);
        } else {
        $gaDepartment = $this->demoGrossanlassSeed->ensureDepartment($organisation, $superadminUser);
        $gaUsers = [];
        foreach ($gaSpecs as $spec) {
            $gaUsers[$spec['email']] = $this->createUser(
                $spec['email'],
                DemoUserNames::firstNameForEmail($spec['email']),
                $spec['last'],
                $spec['nick'],
                $spec['role'],
                $gaDepartment,
                true,
                $superadminUser
            );
            $io->text("✓ {$spec['nick']}: {$spec['email']} / " . self::DEMO_PASSWORD);
        }
        $this->em->flush();
        $this->demoGrossanlassSeed->ensureDemoScenario(
            $gaDepartment,
            $gaUsers,
            $superadminUser,
        );
        $io->success(sprintf(
            'Grossanlass-Demo: %s — %s / %s / %s',
            DemoGrossanlassSeedService::DEPARTMENT_NAME,
            DemoGrossanlassSeedService::NAME_INFRASTRUKTUR,
            DemoGrossanlassSeedService::NAME_BAUTEN,
            DemoGrossanlassSeedService::NAME_LOGISTIK,
        ));
        }

        $io->section('Erstelle Demo-Lieferant...');
        $this->demoSupplierSeed->ensure($superadminUser);
        $io->success('Demo-Lieferant: ' . DemoSupplierSeedService::EMAIL . ' / ' . self::DEMO_PASSWORD);

        $this->provisionDemoTotp($io);

        $io->note(array_merge(
            ['Alle Benutzer haben das Passwort: ' . self::DEMO_PASSWORD, 'Login-Emails (Testdaten, siehe docs.ematchef.ch → Entwicklung → Testumgebung):'],
            array_map(
                static fn (array $a): string => sprintf('  - %s (%s)%s', $a['email'], $a['label'], isset($a['totpSecret']) ? ' + TOTP' : ''),
                DemoAccounts::all(),
            ),
        ));

        return Command::SUCCESS;
    }

    /**
     * Bestehende Dev-/Staging-Konten mit der früheren Adresse (`*@ematchef.ch`) auf die Demo-Domain umstellen,
     * damit Daten und Memberships erhalten bleiben.
     */
    private function migrateLegacyDemoEmails(SymfonyStyle $io): void
    {
        foreach (DemoAccounts::all() as $account) {
            if (!isset($account['legacyEmail'])) {
                continue; // neuere Konten haben keine Altadresse
            }
            $legacy = $this->em->getRepository(Profile::class)->findOneBy(['email' => $account['legacyEmail']]);
            if (!$legacy instanceof Profile) {
                continue;
            }
            if ($this->em->getRepository(Profile::class)->findOneBy(['email' => $account['email']]) instanceof Profile) {
                continue;
            }
            $legacy->setEmail($account['email']);
            $io->text(sprintf('↪ %s → %s', $account['legacyEmail'], $account['email']));
        }
        $this->em->flush();
    }

    /** Reproduzierbares Test-TOTP der Admin-Demo-Konten; unverändert, wenn schon gesetzt. */
    private function provisionDemoTotp(SymfonyStyle $io): void
    {
        foreach (DemoAccounts::all() as $account) {
            if (!isset($account['totpSecret'])) {
                continue;
            }
            $profile = $this->em->getRepository(Profile::class)->findOneBy(['email' => $account['email']]);
            $user = $profile instanceof Profile ? $this->em->getRepository(User::class)->findOneBy(['profileId' => $profile->getId()]) : null;
            if (!$user instanceof User) {
                continue;
            }
            $changed = $this->totpService->provisionFixedSecret($user, $account['totpSecret']);
            $io->text(sprintf('%s TOTP %s', $changed ? '✓' : '=', $account['email']));
        }
    }

    private function createUser(
        string $email,
        string $firstName,
        string $lastName,
        string $nickname,
        array $role,
        Department $department,
        bool $isPrimary,
        ?User $createdBy = null
    ): User {
        // Prüfe ob User bereits existiert
        $existingProfile = $this->em->getRepository(Profile::class)->findOneBy(['email' => $email]);
        if ($existingProfile) {
            $existingUser = $this->em->getRepository(User::class)->findOneBy(['profileId' => $existingProfile->getId()]);
            if ($existingUser) {
                // Profile-Rollen aktualisieren (für sa/org/sub)
                $existingProfile->setRoles($this->getProfileRolesForRole($role));
                $existingProfile->setFirstName($firstName);
                $existingProfile->setLastName($lastName);
                $existingProfile->setNickname($nickname);
                $existingUser->setPassword($this->passwordHasher->hashPassword($existingUser, self::DEMO_PASSWORD));
                $existingUser->setState('active');
                $existingUser->setEmailVerified(true);
                $this->updateMembership($existingUser, $department, $role, $isPrimary);
                return $existingUser;
            }
        }

        // Profile erstellen
        $profile = new Profile();
        $profile->setEmail($email);
        $profile->setFirstName($firstName);
        $profile->setLastName($lastName);
        $profile->setNickname($nickname);
        // Globale Admin-Rollen (sa/org/sub) kommen aus profile.roles
        $profile->setRoles($this->getProfileRolesForRole($role));
        $this->em->persist($profile);

        // User erstellen
        $user = new User();
        $user->setProfile($profile);
        $user->setState('active');
        $hashedPassword = $this->passwordHasher->hashPassword($user, self::DEMO_PASSWORD);
        $user->setPassword($hashedPassword);
        $user->setEmailVerified(true);

        if ($createdBy) {
            $user->setCreatedBy($createdBy);
        }
        
        $this->em->persist($user);

        // Membership-Zuordnung erstellen (sa/org/sub erhalten keine Mitgliedschaft)
        $this->createMembership($user, $department, $role, $isPrimary);

        return $user;
    }

    /**
     * GA-Testuser aktualisieren/anlegen ohne Grossanlass-Department (Passwort, Profil).
     *
     * @param list<array{email: string, first: string, last: string, nick: string, role: array{label: string, profile: list<string>, membership: ?string}}> $gaSpecs
     */
    private function ensureGaUsersWithoutDepartment(array $gaSpecs, User $superadminUser, SymfonyStyle $io): void
    {
        foreach ($gaSpecs as $spec) {
            $existingProfile = $this->em->getRepository(Profile::class)->findOneBy(['email' => $spec['email']]);
            if ($existingProfile) {
                $existingUser = $this->em->getRepository(User::class)->findOneBy(['profileId' => $existingProfile->getId()]);
                if ($existingUser) {
                    $existingProfile->setRoles($this->getProfileRolesForRole($spec['role']));
                    $existingProfile->setFirstName(DemoUserNames::firstNameForEmail($spec['email']));
                    $existingProfile->setLastName($spec['last']);
                    $existingProfile->setNickname($spec['nick']);
                    $existingUser->setPassword($this->passwordHasher->hashPassword($existingUser, self::DEMO_PASSWORD));
                    $existingUser->setState('active');
                    $existingUser->setEmailVerified(true);
                    $io->text("↻ {$spec['nick']}: {$spec['email']} (ohne Dept)");
                    continue;
                }
            }

            $profile = new Profile();
            $profile->setEmail($spec['email']);
            $profile->setFirstName(DemoUserNames::firstNameForEmail($spec['email']));
            $profile->setLastName($spec['last']);
            $profile->setNickname($spec['nick']);
            $profile->setRoles($this->getProfileRolesForRole($spec['role']));
            $this->em->persist($profile);

            $user = new User();
            $user->setProfile($profile);
            $user->setState('active');
            $user->setPassword($this->passwordHasher->hashPassword($user, self::DEMO_PASSWORD));
            $user->setEmailVerified(true);
            $user->setCreatedBy($superadminUser);
            $this->em->persist($user);
            $io->text("✓ {$spec['nick']}: {$spec['email']} (ohne Dept)");
        }
        $this->em->flush();
    }

    /**
     * Grossanlass-Entitäten referenzieren created_by mit ON DELETE RESTRICT.
     */
    private function reassignCreatedByReferences(string $fromUserId, string $toUserId): void
    {
        foreach (
            [
                ActivityGrossanlassRound::class,
                ActivityGrossanlassWishLine::class,
                ActivityGrossanlassWishResponse::class,
                ActivityGrossanlassProcurementLine::class,
            ] as $entityClass
        ) {
            $this->em->createQuery(
                'UPDATE ' . $entityClass . ' e SET e.createdByUserId = :to WHERE e.createdByUserId = :from',
            )
                ->setParameter('to', $toUserId)
                ->setParameter('from', $fromUserId)
                ->execute();
        }
    }

    /**
     * @param array{label: string, profile: list<string>, membership: ?string} $role
     *
     * @return list<string>
     */
    private function getProfileRolesForRole(array $role): array
    {
        return $role['profile'];
    }

    /** Globale Rollen (sa/org/sub) stehen in profile.roles und erhalten nie automatisch eine Mitgliedschaft. */
    private function isGlobalOnlyRole(array $role): bool
    {
        return $role['membership'] === null;
    }

    private function getMembershipRole(array $role): string
    {
        return (string) $role['membership'];
    }

    private function createMembership(
        User $user,
        Department $department,
        array $role,
        bool $isPrimary
    ): void {
        if ($this->isGlobalOnlyRole($role)) {
            return; // bestehende Mitgliedschaften bleiben unangetastet, neue gibt es nicht
        }
        // Prüfe ob bereits zugeordnet
        $existing = $this->em->getRepository(Membership::class)->findOneBy([
            'userId' => $user->getId(),
            'departmentId' => $department->getId()
        ]);
        if ($existing) {
            $existing->setRole($this->getMembershipRole($role));
            $existing->setIsPrimary($isPrimary && !$this->hasOtherPrimaryMembership($user, $department));
            return;
        }

        $membership = new Membership();
        $membership->setUser($user);
        $membership->setDepartment($department);
        $membership->setRole($this->getMembershipRole($role));
        $membership->setIsPrimary($isPrimary && !$this->hasOtherPrimaryMembership($user, $department));
        $this->em->persist($membership);
    }

    /**
     * Fremde Primär-Mitgliedschaften werden nie angefasst; eine zweite Primäre wird nicht gesetzt
     * (Schutz vor uniq_membership_one_primary_per_user und vor Umhängen echter Zuordnungen).
     */
    private function hasOtherPrimaryMembership(User $user, Department $department): bool
    {
        if ($user->getId() === null) {
            return false;
        }
        foreach ($this->em->getRepository(Membership::class)->findBy(['userId' => $user->getId(), 'isPrimary' => true]) as $other) {
            if ($other->getDepartmentId() !== $department->getId()) {
                return true;
            }
        }

        return false;
    }

    private function updateMembership(
        User $user,
        Department $department,
        array $role,
        bool $isPrimary
    ): void {
        if ($this->isGlobalOnlyRole($role)) {
            return;
        }
        $existing = $this->em->getRepository(Membership::class)->findOneBy([
            'userId' => $user->getId(),
            'departmentId' => $department->getId()
        ]);
        if ($existing) {
            $existing->setRole($this->getMembershipRole($role));
            $existing->setIsPrimary($isPrimary && !$this->hasOtherPrimaryMembership($user, $department));
        } else {
            $this->createMembership($user, $department, $role, $isPrimary);
        }
    }
}

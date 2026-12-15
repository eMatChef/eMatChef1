<?php

declare(strict_types=1);

namespace App\Service\Bootstrap;

use App\Command\CreateRoleUsersCommand;
use App\Entity\Profile;
use App\Entity\RepairTemplate;
use App\Entity\SupplierRepairTemplate;
use App\Util\DemoUserNames;
use App\Entity\SupplierCompany;
use App\Entity\SupplierMembership;
use App\Entity\User;
use App\Service\Supplier\SupplierCompanyFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Dev-Demo: Testfirma + supplier@demo.ematchef.ch (kein Department, Zugang zum Supplier-Bereich).
 */
final class DemoSupplierSeedService
{
    public const EMAIL = 'supplier@demo.ematchef.ch';
    public const MANUFACTURER_KEY = 'ematchef-demo';
    public const COMPANY_NAME = 'Demo Lieferant';
    /** Eigene Reparaturvorlage der Demo-Firma (fiktives Modell, keine echte Marke). */
    public const REPAIR_TEMPLATE_KEY = 'demo_lieferant_gruppenzelt';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private SupplierCompanyFactory $supplierCompanyFactory,
    ) {
    }

    public function ensure(?User $createdBy = null): User
    {
        $user = $this->ensureUser($createdBy);
        $company = $this->ensureCompany();
        $this->ensureMembership($company, $user);
        $this->ensureOwnRepairTemplate($company);
        $user->setLastUsedSupplierCompany($company);
        $this->entityManager->flush();

        return $user;
    }

    private function ensureUser(?User $createdBy): User
    {
        $profile = $this->entityManager->getRepository(Profile::class)->findOneBy(['email' => self::EMAIL]);
        if (!$profile) {
            $profile = new Profile();
            $profile->setEmail(self::EMAIL);
            $this->entityManager->persist($profile);
        }
        $profile->setFirstName(DemoUserNames::firstNameForEmail(self::EMAIL));
        $profile->setLastName('Lieferant');
        $profile->setNickname(DemoUserNames::firstNameForEmail(self::EMAIL));
        $profile->setRoles(['ROLE_USER']);

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['profileId' => $profile->getId()]);
        if (!$user) {
            $user = new User();
            $user->setProfile($profile);
            $this->entityManager->persist($user);
        }

        $user->setState('active');
        $user->setEmailVerified(true);
        $user->setPassword($this->passwordHasher->hashPassword($user, CreateRoleUsersCommand::DEMO_PASSWORD));
        if ($createdBy !== null && $user->getCreatedBy() === null) {
            $user->setCreatedBy($createdBy);
        }

        return $user;
    }

    private function ensureCompany(): SupplierCompany
    {
        $company = $this->entityManager->getRepository(SupplierCompany::class)->findOneBy([
            'manufacturerKey' => self::MANUFACTURER_KEY,
        ]);

        $capabilities = [
            SupplierCompany::CAPABILITY_CATALOG,
            SupplierCompany::CAPABILITY_DELIVERY,
            SupplierCompany::CAPABILITY_TEMPLATES,
            SupplierCompany::CAPABILITY_REPAIRS,
        ];

        if ($company instanceof SupplierCompany) {
            $company->setName(self::COMPANY_NAME);
            $company->setStatus(SupplierCompany::STATUS_ACTIVE);
            $company->setCapabilities($capabilities);

            return $company;
        }

        return $this->supplierCompanyFactory->createWithAddress(
            name: self::COMPANY_NAME,
            addressData: [
                'street' => 'Teststrasse',
                'street_number' => '1',
                'postal_code' => '8000',
                'city' => 'Zürich',
                'email' => self::EMAIL,
                'contact_first_name' => 'Supplier',
                'contact_last_name' => 'User',
            ],
            manufacturerKey: self::MANUFACTURER_KEY,
            capabilities: $capabilities,
            status: SupplierCompany::STATUS_ACTIVE,
        );
    }

    private function ensureMembership(SupplierCompany $company, User $user): void
    {
        $existing = $this->entityManager->getRepository(SupplierMembership::class)->findOneBy([
            'userId' => $user->getId(),
            'supplierCompanyId' => $company->getId(),
        ]);
        if ($existing instanceof SupplierMembership) {
            $existing->setRole(SupplierMembership::ROLE_ADMIN);
            $existing->setIsPrimary(true);

            return;
        }

        $this->supplierCompanyFactory->addMembership(
            $company,
            $user,
            SupplierMembership::ROLE_ADMIN,
            true,
        );
    }

    /**
     * Eigene Reparaturvorlage mit Preisen und Pauschale (Konzept reparaturen-firmen.md, 4.2 und 7).
     * Idempotent: bestehende Vorlage und Preise bleiben unverändert.
     */
    private function ensureOwnRepairTemplate(SupplierCompany $company): void
    {
        $template = $this->entityManager->getRepository(RepairTemplate::class)
            ->findOneBy(['templateKey' => self::REPAIR_TEMPLATE_KEY]);
        if (!$template instanceof RepairTemplate) {
            $template = new RepairTemplate();
            $template->setTemplateKey(self::REPAIR_TEMPLATE_KEY);
            $template->setName('Gruppenzelt 8P');
            $template->setManufacturer('Demo Zeltbau');
            $template->setOwnerSupplierCompany($company);
            $template->setStructureJson([
                'whole_unit_option' => true,
                'sections' => [
                    ['key' => 'aussenzelt', 'label' => 'Aussenzelt', 'items' => [
                        ['key' => 'aussenzelt_riss', 'label' => 'Riss flicken'],
                        ['key' => 'aussenzelt_naht', 'label' => 'Naht nähen'],
                        ['key' => 'aussenzelt_oese', 'label' => 'Öse ersetzen'],
                    ]],
                    ['key' => 'innenzelt', 'label' => 'Innenzelt', 'items' => [
                        ['key' => 'innenzelt_reissverschluss', 'label' => 'Reissverschluss ersetzen'],
                        ['key' => 'innenzelt_boden', 'label' => 'Boden flicken'],
                    ]],
                    ['key' => 'gestaenge', 'label' => 'Gestänge', 'items' => [
                        ['key' => 'gestaenge_segment', 'label' => 'Segment ersetzen'],
                    ]],
                ],
            ]);
            $template->setDiagramJson([
                'viewBox' => '0 0 400 260',
                'markers' => [
                    ['id' => 'm_aussenzelt_1', 'section_key' => 'aussenzelt', 'x' => 200, 'y' => 80, 'label' => 'Aussenzelt'],
                    ['id' => 'm_innenzelt_1', 'section_key' => 'innenzelt', 'x' => 200, 'y' => 170, 'label' => 'Innenzelt'],
                    ['id' => 'm_gestaenge_1', 'section_key' => 'gestaenge', 'x' => 90, 'y' => 200, 'label' => 'Gestänge'],
                ],
            ]);
            $this->entityManager->persist($template);
        }

        $prices = $this->entityManager->getRepository(SupplierRepairTemplate::class)->findOneBy([
            'supplierCompanyId' => $company->getId(),
            'templateKey' => self::REPAIR_TEMPLATE_KEY,
        ]);
        if ($prices instanceof SupplierRepairTemplate) {
            return;
        }

        $prices = new SupplierRepairTemplate();
        $prices->setSupplierCompany($company);
        $prices->setTemplateKey(self::REPAIR_TEMPLATE_KEY);
        $prices->setFlatRateChf('120.00');
        $prices->setPricesJson([
            'aussenzelt_riss' => ['unit_price_chf' => '18.00', 'is_active' => true],
            'aussenzelt_naht' => ['unit_price_chf' => '12.00', 'is_active' => true],
            'aussenzelt_oese' => ['unit_price_chf' => '6.50', 'is_active' => true],
            'innenzelt_reissverschluss' => ['unit_price_chf' => '45.00', 'is_active' => true],
            'innenzelt_boden' => ['unit_price_chf' => '22.00', 'is_active' => true],
            'gestaenge_segment' => ['unit_price_chf' => '15.00', 'is_active' => true],
        ]);
        $prices->setServicesJson(['services' => [
            ['key' => 'waschen', 'label' => 'Waschen', 'type' => 'cleaning', 'unit_price_chf' => '60.00', 'is_active' => true],
            ['key' => 'impraegnieren', 'label' => 'Imprägnieren', 'type' => 'cleaning', 'unit_price_chf' => '80.00', 'is_active' => true],
        ]]);
        $this->entityManager->persist($prices);
    }
}

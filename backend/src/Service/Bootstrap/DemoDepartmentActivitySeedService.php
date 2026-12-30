<?php

declare(strict_types=1);

namespace App\Service\Bootstrap;

use App\Entity\Activity;
use App\Entity\Profile;
use App\Entity\User;
use App\Service\Activity\ActivityNumberService;
use App\Service\Demo\DemoStableCodes;
use App\Service\Demo\Organisation\ManagedSeedApplier;
use App\Service\Demo\Organisation\ManagedSpec;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Public\PublicCodeService;
use App\Util\DemoAccounts;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Feste Beispiel-Aktivitäten des normalen Demo-Departments: für jeden Typ (`activity`, `external`, `camp`, `event`) und jeden Status,
 * den der Typ kennt, genau eine Aktivität (10 bzw. 12 Zustände, zusammen 44), damit man alle Zustände ohne Zeitleiste sieht.
 *
 * Ledger-geführt (`<szenario>:aktivitaet:<typ>:<status>`), mit festem QR-Code ({@see DemoStableCodes}). Der Zustand wird direkt
 * gesetzt (mit den dazu passenden Zeitstempeln); es werden keine Materialzeilen, Packaufträge oder Buchungen erfunden. Die Daten liegen
 * um den Uhr-Ausgangspunkt des Szenarios (2027-03-01): frühe Zustände in der Zukunft, Zustände am Anlass um den Ausgangspunkt, spätere in
 * der Vergangenheit.
 */
class DemoDepartmentActivitySeedService
{
    public const TYPES = ['activity' => 'Aktivität', 'external' => 'Extern', 'camp' => 'Lager', 'event' => 'Anlass'];

    private const STATUS_LABELS = [
        Activity::STATUS_DRAFT => 'Entwurf',
        Activity::STATUS_SUBMITTED => 'Eingereicht',
        Activity::STATUS_APPROVED => 'Genehmigt',
        Activity::STATUS_PACKING => 'Packen',
        Activity::STATUS_PACKED => 'Gepackt',
        Activity::STATUS_TRANSPORT_OUT => 'Transport hin',
        Activity::STATUS_AT_EVENT => 'Am Anlass',
        Activity::STATUS_TRANSPORT_BACK => 'Transport zurück',
        Activity::STATUS_RETURNED => 'Zurückgegeben',
        Activity::STATUS_STORING => 'Einlagern',
        Activity::STATUS_COMPLETED => 'Abgeschlossen',
        Activity::STATUS_CANCELLED => 'Storniert',
    ];

    private const DAY = 86400;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagedSeedApplier $applier,
        private PublicCodeService $publicCodes,
        private ActivityNumberService $numbers,
    ) {
    }

    /** @return list<array{type: string, status: string, key: string, name: string, no: int}> */
    public function examples(): array
    {
        $out = [];
        $no = 0;
        foreach (self::TYPES as $type => $label) {
            foreach (Activity::ALL_STATUSES as $status) {
                // Transportstufen gibt es nur im Logistik-Ablauf (Lager, Anlass).
                if (!Activity::usesLogisticsWorkflow($type) && \in_array($status, [Activity::STATUS_TRANSPORT_OUT, Activity::STATUS_TRANSPORT_BACK], true)) {
                    continue;
                }
                $out[] = ['type' => $type, 'status' => $status, 'key' => 'aktivitaet:' . $type . ':' . $status, 'name' => sprintf('Beispiel %s: %s', $label, self::STATUS_LABELS[$status]), 'no' => ++$no];
            }
        }

        return $out;
    }

    /** @return list<string> */
    public function expectedSeedKeys(string $scenarioKey): array
    {
        return array_map(static fn (array $e): string => $scenarioKey . ':' . $e['key'], $this->examples());
    }

    /** @return list<string> */
    public function verifyScenario(SeedContext $context): array
    {
        $violations = [];
        foreach ($this->examples() as $example) {
            $seedKey = $context->scenarioKey() . ':' . $example['key'];
            $record = $context->findRecord($seedKey);
            if ($record === null) {
                $violations[] = sprintf('Seed-Eintrag «%s» fehlt (Sync ergänzt ihn).', $seedKey);
            } elseif ($this->entityManager->find(Activity::class, $record->getEntityId()) === null) {
                $violations[] = sprintf('Datensatz zu «%s» existiert nicht mehr (Sync legt ihn neu an).', $seedKey);
            }
        }

        return $violations;
    }

    public function sync(SeedContext $context, SyncReport $report, string $version): void
    {
        $department = $context->requireDepartment();
        $owner = $this->userFor('matwart');
        $key = $context->scenarioKey();
        foreach ($this->examples() as $example) {
            $seedKey = $key . ':' . $example['key'];
            $desired = $this->desired($example);
            $activity = $this->applier->ensure($context, $report, new ManagedSpec(
                seedKey: $seedKey,
                create: function () use ($department, $example, $owner): Activity {
                    $a = new Activity();
                    $a->setDepartment($department);
                    $this->numbers->assign($a, $example['no']);
                    if ($owner instanceof User) {
                        $a->setCreatedByUser($owner);
                        $a->setResponsibleUser($owner);
                    }

                    return $a;
                },
                find: fn (string $id): ?object => $this->entityManager->find(Activity::class, $id),
                idOf: static fn (object $a): string => (string) $a->getId(),
                read: fn (object $a): array => [
                    'name' => $a->getName(),
                    'type' => $a->getType(),
                    'status' => $a->getStatus(),
                    'usage_start' => $this->fmt($a->getUsageStart()),
                    'usage_end' => $this->fmt($a->getUsageEnd()),
                    'submitted_at' => $this->fmt($a->getSubmittedAt()),
                    'approved_at' => $this->fmt($a->getApprovedAt()),
                    'issued_at' => $this->fmt($a->getIssuedAt()),
                    'returned_at' => $this->fmt($a->getReturnedAt()),
                    'completed_at' => $this->fmt($a->getCompletedAt()),
                ],
                write: function (object $a, array $d): void {
                    $a->setName($d['name'])->setType($d['type'])->setStatus($d['status'])
                        ->setUsageStart($this->date($d['usage_start']))->setUsageEnd($this->date($d['usage_end']))
                        ->setSubmittedAt($this->date($d['submitted_at']))->setApprovedAt($this->date($d['approved_at']))
                        ->setIssuedAt($this->date($d['issued_at']))->setReturnedAt($this->date($d['returned_at']))
                        ->setCompletedAt($this->date($d['completed_at']));
                },
                desired: $desired,
                resettable: true,
            ), $version);
            if ($activity instanceof Activity) {
                $this->entityManager->flush();
                $this->publicCodes->assignStableCode(PublicCodeService::ENTITY_ACTIVITY, (string) $activity->getId(), (string) $department->getId(), DemoStableCodes::code($key, $seedKey), true, true);
            }
        }
        $this->entityManager->flush();
    }

    /**
     * @param array{type: string, status: string, name: string} $example
     *
     * @return array<string, string|null>
     */
    private function desired(array $example): array
    {
        $rank = (int) array_search($example['status'], Activity::ALL_STATUSES, true);
        $cancelled = $example['status'] === Activity::STATUS_CANCELLED;
        // Anlass-Fenster je Zustand relativ zum Uhr-Ausgangspunkt 2027-03-01: früh = Zukunft, am Anlass = laufend, spät = Vergangenheit.
        $origin = new \DateTimeImmutable('2027-03-01 00:00:00');
        $start = match (true) {
            $cancelled => $origin->modify('+40 days'),
            $rank <= 4 => $origin->modify('+' . (14 + $rank) . ' days'),
            $rank <= 7 => $origin->modify('-2 days'),
            default => $origin->modify('-' . (30 - $rank) . ' days'),
        };
        $end = $start->modify('+3 days');
        $at = static fn (string $day, string $time): string => $day . ' ' . $time;

        return [
            'name' => $example['name'],
            'type' => $example['type'],
            'status' => $example['status'],
            'usage_start' => $start->format('Y-m-d 09:00:00'),
            'usage_end' => $end->format('Y-m-d 17:00:00'),
            'submitted_at' => $rank >= 1 ? $at('2027-02-10', '10:00:00') : null,
            'approved_at' => $rank >= 2 && !$cancelled ? $at('2027-02-12', '09:30:00') : null,
            'issued_at' => $rank >= 6 && !$cancelled ? $at('2027-02-27', '08:00:00') : null,
            'returned_at' => $rank >= 8 && !$cancelled ? $at('2027-03-01', '08:00:00') : null,
            'completed_at' => $example['status'] === Activity::STATUS_COMPLETED ? $at('2027-03-01', '08:30:00') : null,
        ];
    }

    private function fmt(?\DateTimeInterface $d): ?string
    {
        return $d?->format('Y-m-d H:i:s');
    }

    private function date(?string $s): ?\DateTime
    {
        return $s === null ? null : new \DateTime($s);
    }

    public function userFor(string $account): ?User
    {
        $profile = $this->entityManager->getRepository(Profile::class)->findOneBy(['email' => DemoAccounts::email($account)]);
        $user = $profile instanceof Profile ? $this->entityManager->getRepository(User::class)->findOneBy(['profileId' => $profile->getId()]) : null;

        return $user instanceof User ? $user : null;
    }
}

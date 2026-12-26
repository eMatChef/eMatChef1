<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Tests\Wiring\FreshKernel;
use App\Util\Id\IdRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\TestCase;

/**
 * Neues ID-Format: 20 Zeichen, Spalten VARCHAR(25) (knowledge/02_core/03_ID-Generator.md).
 * Prüft das Mapping aller Entities ohne Datenbankverbindung.
 */
class EntityIdMappingTest extends TestCase
{
    /** Spalten mit Namen «…_id», die keine Verweise auf eigene Entities sind (Fremdsysteme, Freitext, mehrtypig). */
    private const NOT_ENTITY_IDS = [
        'App\Entity\User' => ['google_id'],
        'App\Entity\DepartmentGrossanlassInquiry' => ['gmail_draft_id', 'gmail_thread_id', 'gmail_message_id'],
        'App\Entity\DepartmentGrossanlassGmailUnmatched' => ['gmail_message_id', 'gmail_thread_id'],
        'App\Entity\ExternalIdentity' => ['external_user_id'],
        'App\Entity\ExternalStructureIdentity' => ['external_group_id', 'external_parent_id'],
        'App\Entity\MiDataMembershipCandidate' => ['external_group_id'],
        'App\Entity\MiDataDepartmentOnboarding' => ['external_person_id', 'external_department_group_id'],
        'App\Entity\DemoSeedRecord' => ['entity_id'],
        'App\Entity\AuditEvent' => ['entity_id'],
        'App\Entity\DepartmentGrossanlassCommitment' => ['category_id'],
        'App\Entity\DepartmentGrossanlassDispatchEvent' => ['subject_id'],
        'App\Entity\InboxMessage' => ['source_ref_id'],
        'App\Entity\MaterialBatch' => ['conversion_group_id'],
        'App\Entity\MaterialMovement' => ['ref_id'],
        'App\Entity\OAuthProviderSetting' => ['client_id'],
        'App\Entity\Address' => [],
    ];

    /** @return list<ClassMetadata> */
    private function metadata(): array
    {
        $all = [];
        FreshKernel::run(function ($kernel) use (&$all): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $all = array_values(array_filter(
                $em->getMetadataFactory()->getAllMetadata(),
                static fn (ClassMetadata $m): bool => str_starts_with($m->getName(), 'App\\Entity\\'),
            ));
        });

        return $all;
    }

    public function testNoFixedWidthIdColumns(): void
    {
        foreach ($this->metadata() as $m) {
            foreach ($m->fieldMappings as $field) {
                $field = (array) $field;
                $definition = (string) ($field['columnDefinition'] ?? '');
                $isIdLength = in_array($field['length'] ?? null, [12, 13], true) && (preg_match('/(^|_)id$/', $field['columnName']) === 1);
                self::assertDoesNotMatchRegularExpression('/CHAR(ACTER)?\((12|13)\)/i', $definition, $m->getName() . '.' . $field['columnName']);
                if (isset(((array) ($field['options'] ?? []))['fixed'])) {
                    self::assertSame(64, $field['length'], $m->getName() . '.' . $field['columnName'] . ' (fixed nur für Hash-Spalten)');
                }
                self::assertFalse($isIdLength, $m->getName() . '.' . $field['columnName'] . ' hat noch die alte ID-Länge');
            }
        }
    }

    public function testEntityIdsAreVarchar25(): void
    {
        foreach ($this->metadata() as $m) {
            $skip = self::NOT_ENTITY_IDS[$m->getName()] ?? [];
            foreach ($m->fieldMappings as $field) {
                $field = (array) $field;
                $name = $field['columnName'];
                if ($field['type'] !== 'string' || preg_match('/(^|_)id$/', $name) !== 1 || in_array($name, $skip, true)) {
                    continue;
                }
                self::assertSame(25, $field['length'] ?? null, $m->getName() . '.' . $name);
            }
        }
    }

    public function testRegisteredEntitiesHaveVarchar25Identifier(): void
    {
        foreach ($this->metadata() as $m) {
            if (!IdRegistry::has($m->getName())) {
                continue;
            }
            self::assertCount(1, $m->identifier, $m->getName());
            $mapping = (array) $m->fieldMappings[$m->identifier[0]];
            self::assertSame('string', $mapping['type'], $m->getName());
            self::assertSame(25, $mapping['length'], $m->getName());
            self::assertEmpty($mapping['columnDefinition'] ?? null, $m->getName());
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Service\Supplier;

use App\Entity\RepairTemplate;
use App\Entity\SupplierCompany;
use App\Entity\SupplierRepairTemplate;
use App\Repository\RepairTemplateRepository;
use App\Repository\SupplierRepairTemplateRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Reparaturvorlagen einer Firma: Preise/Dienste zu Plattform-Vorlagen und eigene Vorlagen
 * (Zeltblatt-Struktur im Besitz der Firma, `repair_template.owner_supplier_company_id`).
 */
final class SupplierRepairTemplateService
{
    private const KEY_PATTERN = '/^[a-z0-9_]{1,50}$/';
    private const MAX_NAME_LENGTH = 160;
    private const MAX_MANUFACTURER_LENGTH = 120;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SupplierRepairTemplateRepository $supplierRepairTemplateRepository,
        private RepairTemplateRepository $repairTemplateRepository,
    ) {
    }

    /**
     * @param float $discountPercent Rabatt eines Favoriten; 0 = Listenpreise
     *
     * @return list<array<string, mixed>>
     */
    public function listMergedForCompany(string $companyId, bool $detailed = true, bool $activeOnly = false, float $discountPercent = 0.0): array
    {
        $templates = $this->supplierRepairTemplateRepository->findByCompanyId($companyId, $activeOnly);
        $result = [];

        foreach ($templates as $supplierTemplate) {
            $platform = $this->repairTemplateRepository->findOneByTemplateKey($supplierTemplate->getTemplateKey());
            if (!$platform instanceof RepairTemplate || !$platform->isActive()) {
                continue;
            }
            $result[] = $this->withDiscount($this->serializeMerged($supplierTemplate, $platform, $detailed), $discountPercent);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function serialize(SupplierRepairTemplate $supplierTemplate): array
    {
        $template = $this->repairTemplateRepository->findOneByTemplateKey($supplierTemplate->getTemplateKey());
        if (!$template instanceof RepairTemplate) {
            throw new \OutOfBoundsException('Vorlage nicht gefunden');
        }

        return $this->serializeMerged($supplierTemplate, $template, true);
    }

    /**
     * Preise, Dienste, Pauschale und Aktiv-Status einer Vorlage der Firma ändern; bei eigenen Vorlagen auch Name, Hersteller und
     * Struktur. Der Aufrufer speichert (flush).
     *
     * @param array<string, mixed> $data
     *
     * @throws \OutOfBoundsException      Vorlage nicht gefunden
     * @throws AccessDeniedHttpException Struktur einer Plattform-Vorlage
     * @throws \InvalidArgumentException  ungültige Daten
     */
    public function update(SupplierCompany $company, string $templateKey, array $data): SupplierRepairTemplate
    {
        $companyId = (string) $company->getId();
        $templateKey = strtolower(trim($templateKey));
        $supplierTemplate = $this->supplierRepairTemplateRepository->findOneByCompanyAndKey($companyId, $templateKey);
        if (!$supplierTemplate instanceof SupplierRepairTemplate) {
            throw new \OutOfBoundsException('Supplier-Vorlage nicht gefunden');
        }
        $platform = $this->repairTemplateRepository->findOneByTemplateKey($templateKey);
        if (!$platform instanceof RepairTemplate) {
            throw new \OutOfBoundsException('Plattform-Vorlage nicht gefunden');
        }

        // Zuerst alles prüfen: ein Fehler darf keine halb geänderte Vorlage hinterlassen.
        if (array_key_exists('prices_json', $data)) {
            if (!\is_array($data['prices_json'])) {
                throw new \InvalidArgumentException('prices_json muss ein Objekt sein');
            }
            foreach ($data['prices_json'] as $entry) {
                $this->assertPriceEntry($entry, 'prices_json');
            }
        }
        if (array_key_exists('services_json', $data)) {
            $services = \is_array($data['services_json']) ? ($data['services_json']['services'] ?? []) : null;
            if (!\is_array($services)) {
                throw new \InvalidArgumentException('services_json muss ein Objekt mit der Liste services sein');
            }
            foreach ($services as $entry) {
                $this->assertPriceEntry($entry, 'services_json');
                $this->requireKey($entry['key'] ?? null, 'Dienst');
                $this->requireLabel($entry['label'] ?? null, 'Dienst');
            }
        }
        $flat = $data['flat_rate_chf'] ?? null;
        $this->assertPriceEntry(['unit_price_chf' => $flat], 'flat_rate_chf');

        $structureFields = array_intersect_key(
            $data,
            array_flip(['name', 'manufacturer', 'material_class', 'structure_json', 'diagram_json']),
        );
        if ($structureFields !== []) {
            if (!$platform->isOwnedBy($companyId)) {
                throw new AccessDeniedHttpException('Plattform-Vorlagen können nicht verändert werden; bitte kopieren');
            }
            $this->updateOwnTemplate($company, $platform, $supplierTemplate, $structureFields);
        }

        if (array_key_exists('prices_json', $data)) {
            $supplierTemplate->setPricesJson($data['prices_json']);
        }
        if (array_key_exists('services_json', $data)) {
            $supplierTemplate->setServicesJson($data['services_json']);
        }
        if (array_key_exists('flat_rate_chf', $data)) {
            $supplierTemplate->setFlatRateChf($flat !== null && $flat !== '' ? str_replace(',', '.', (string) $flat) : null);
        }
        if (array_key_exists('is_active', $data)) {
            $supplierTemplate->setIsActive((bool) $data['is_active']);
        }
        $supplierTemplate->updateTimestamps();

        return $supplierTemplate;
    }

    private function assertPriceEntry(mixed $entry, string $field): void
    {
        if (!\is_array($entry)) {
            throw new \InvalidArgumentException($field . ': jeder Eintrag muss ein Objekt sein');
        }
        $price = $entry['unit_price_chf'] ?? null;
        if ($price === null || $price === '') {
            return;
        }
        $number = \is_scalar($price) ? str_replace(',', '.', (string) $price) : '';
        if (!is_numeric($number) || (float) $number < 0 || (float) $number >= 1e8) {
            throw new \InvalidArgumentException($field . ': Preis muss eine Zahl ≥ 0 sein');
        }
    }

    /**
     * Wendet den Rabatt auf Positionspreise, Pauschale und Dienste an.
     *
     * @param array<string, mixed> $template
     *
     * @return array<string, mixed>
     */
    private function withDiscount(array $template, float $percent): array
    {
        if ($percent <= 0) {
            return $template;
        }
        $reduce = static function (mixed $price) use ($percent): mixed {
            $number = str_replace(',', '.', (string) $price);

            return is_numeric($number) ? number_format((float) $number * (100 - $percent) / 100, 2, '.', '') : $price;
        };
        $template['flat_rate_chf'] = $reduce($template['flat_rate_chf']);
        foreach ($template['prices_json'] as $key => $price) {
            if (isset($price['unit_price_chf'])) {
                $template['prices_json'][$key]['unit_price_chf'] = $reduce($price['unit_price_chf']);
            }
        }
        foreach ($template['services_json']['services'] ?? [] as $key => $service) {
            if (isset($service['unit_price_chf'])) {
                $template['services_json']['services'][$key]['unit_price_chf'] = $reduce($service['unit_price_chf']);
            }
        }

        return $template;
    }

    public function importFromPlatform(SupplierCompany $company, RepairTemplate $platform): SupplierRepairTemplate
    {
        $templateKey = strtolower(trim($platform->getTemplateKey()));
        $existing = $this->supplierRepairTemplateRepository->findOneByCompanyAndKey($company->getId(), $templateKey);
        if ($existing instanceof SupplierRepairTemplate) {
            return $existing;
        }

        $supplierTemplate = new SupplierRepairTemplate();
        $supplierTemplate->setSupplierCompany($company);
        $supplierTemplate->setTemplateKey($templateKey);
        $supplierTemplate->setPricesJson($this->buildDefaultPricesJson($platform));
        $supplierTemplate->setServicesJson(['services' => []]);

        $this->entityManager->persist($supplierTemplate);

        return $supplierTemplate;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeMerged(
        SupplierRepairTemplate $supplierTemplate,
        RepairTemplate $platform,
        bool $detailed,
    ): array {
        $result = [
            'id' => $supplierTemplate->getId(),
            'supplier_company_id' => $supplierTemplate->getSupplierCompanyId(),
            'template_key' => $supplierTemplate->getTemplateKey(),
            'name' => $platform->getName(),
            'manufacturer' => $platform->getManufacturer(),
            'material_class' => $platform->getMaterialClass(),
            'owner_supplier_company_id' => $platform->getOwnerSupplierCompanyId(),
            'is_own' => !$platform->isPlatformTemplate(),
            'flat_rate_chf' => $supplierTemplate->getFlatRateChf(),
            'is_active' => $supplierTemplate->isActive(),
            'prices_json' => $supplierTemplate->getPricesJson(),
            'services_json' => $supplierTemplate->getServicesJson(),
            'created_at' => $supplierTemplate->getCreatedAt()->format('c'),
            'updated_at' => $supplierTemplate->getUpdatedAt()->format('c'),
        ];

        if ($detailed) {
            $result['structure_json'] = $platform->getStructureJson();
            $result['diagram_json'] = $platform->getDiagramJson();
        }

        return $result;
    }

    /**
     * Legt eine eigene Vorlage der Firma an (Struktur + Preise).
     *
     * @param array<string, mixed> $data name, manufacturer, material_class, structure_json, diagram_json
     *
     * @throws \InvalidArgumentException bei ungültigen Daten
     */
    public function createOwnTemplate(SupplierCompany $company, array $data): SupplierRepairTemplate
    {
        $name = $this->requireName($data['name'] ?? null);
        $structure = $data['structure_json'] ?? ['sections' => []];
        if (!\is_array($structure)) {
            throw new \InvalidArgumentException('structure_json muss ein Objekt sein');
        }
        $this->assertValidStructure($structure);

        $template = new RepairTemplate();
        $template->setOwnerSupplierCompany($company);
        $template->setTemplateKey($this->generateTemplateKey($name));
        $template->setName($name);
        $template->setManufacturer($this->normalizeManufacturer($data['manufacturer'] ?? null));
        $template->setMaterialClass($this->normalizeMaterialClass($data['material_class'] ?? null));
        $template->setStructureJson($structure);
        $template->setDiagramJson($this->normalizeDiagram($data['diagram_json'] ?? null));
        $this->entityManager->persist($template);

        return $this->createPriceRow($company, $template, null);
    }

    /**
     * Kopiert eine Plattform-Vorlage (oder eine eigene) als neue eigene Vorlage der Firma.
     * Vorhandene Preise der Firma zur Quelle werden übernommen.
     *
     * @throws \InvalidArgumentException wenn die Quelle einer anderen Firma gehört
     */
    public function copyTemplate(SupplierCompany $company, RepairTemplate $source, ?string $name = null): SupplierRepairTemplate
    {
        $companyId = (string) $company->getId();
        if (!$source->isPlatformTemplate() && !$source->isOwnedBy($companyId)) {
            throw new \InvalidArgumentException('Vorlage einer anderen Firma kann nicht kopiert werden');
        }

        $newName = $name !== null && trim($name) !== ''
            ? $this->requireName($name)
            : mb_substr($source->getName() . ' (Kopie)', 0, self::MAX_NAME_LENGTH);

        $template = new RepairTemplate();
        $template->setOwnerSupplierCompany($company);
        $template->setTemplateKey($this->generateTemplateKey($newName));
        $template->setName($newName);
        $template->setManufacturer($source->getManufacturer());
        $template->setMaterialClass($source->getMaterialClass());
        $template->setStructureJson($source->getStructureJson());
        $template->setDiagramJson($source->getDiagramJson());
        $this->entityManager->persist($template);

        $sourcePrices = $this->supplierRepairTemplateRepository->findOneByCompanyAndKey($companyId, $source->getTemplateKey());

        return $this->createPriceRow($company, $template, $sourcePrices);
    }

    /**
     * Ändert Name, Hersteller, Struktur oder Diagramm einer eigenen Vorlage.
     * Preise neuer Positionen werden ergänzt, Preise entfernter Positionen gelöscht.
     *
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException bei ungültigen Daten oder fremder Vorlage
     */
    public function updateOwnTemplate(
        SupplierCompany $company,
        RepairTemplate $template,
        SupplierRepairTemplate $supplierTemplate,
        array $data,
    ): void {
        if (!$template->isOwnedBy((string) $company->getId())) {
            throw new \InvalidArgumentException('Nur eigene Vorlagen können bearbeitet werden');
        }

        if (array_key_exists('name', $data)) {
            $template->setName($this->requireName($data['name']));
        }
        if (array_key_exists('manufacturer', $data)) {
            $template->setManufacturer($this->normalizeManufacturer($data['manufacturer']));
        }
        if (array_key_exists('material_class', $data)) {
            $template->setMaterialClass($this->normalizeMaterialClass($data['material_class']));
        }
        if (array_key_exists('diagram_json', $data)) {
            $template->setDiagramJson($this->normalizeDiagram($data['diagram_json']));
        }
        if (array_key_exists('structure_json', $data)) {
            if (!\is_array($data['structure_json'])) {
                throw new \InvalidArgumentException('structure_json muss ein Objekt sein');
            }
            $this->assertValidStructure($data['structure_json']);
            $template->setStructureJson($data['structure_json']);
            $supplierTemplate->setPricesJson(
                $this->syncPricesWithStructure($supplierTemplate->getPricesJson(), $data['structure_json']),
            );
        }

        $template->updateTimestamps();
        $supplierTemplate->updateTimestamps();
    }

    /**
     * Prüft die Zeltblatt-Struktur: Teile (sections) und Positionen (items) mit eindeutigem Schlüssel und Bezeichnung.
     *
     * @param array<mixed> $structure
     *
     * @throws \InvalidArgumentException
     */
    public function assertValidStructure(array $structure): void
    {
        $sections = $structure['sections'] ?? null;
        if (!\is_array($sections) || !array_is_list($sections)) {
            throw new \InvalidArgumentException('structure_json.sections muss eine Liste sein');
        }

        $sectionKeys = [];
        $itemKeys = [];
        foreach ($sections as $section) {
            if (!\is_array($section)) {
                throw new \InvalidArgumentException('Ungültiges Teil in structure_json');
            }
            $sectionKey = $this->requireKey($section['key'] ?? null, 'Teil');
            $this->requireLabel($section['label'] ?? null, 'Teil');
            if (isset($sectionKeys[$sectionKey])) {
                throw new \InvalidArgumentException(sprintf('Teil-Schlüssel «%s» ist doppelt', $sectionKey));
            }
            $sectionKeys[$sectionKey] = true;

            $items = $section['items'] ?? [];
            if (!\is_array($items) || !array_is_list($items)) {
                throw new \InvalidArgumentException('items muss eine Liste sein');
            }
            foreach ($items as $item) {
                if (!\is_array($item)) {
                    throw new \InvalidArgumentException('Ungültige Position in structure_json');
                }
                $itemKey = $this->requireKey($item['key'] ?? null, 'Position');
                $this->requireLabel($item['label'] ?? null, 'Position');
                if (isset($itemKeys[$itemKey])) {
                    throw new \InvalidArgumentException(sprintf('Positions-Schlüssel «%s» ist doppelt', $itemKey));
                }
                $itemKeys[$itemKey] = true;
            }
        }
    }

    /**
     * @param array<string, mixed> $prices
     * @param array<mixed>         $structure
     *
     * @return array<string, mixed>
     */
    public function syncPricesWithStructure(array $prices, array $structure): array
    {
        $result = [];
        foreach ($structure['sections'] ?? [] as $section) {
            if (!\is_array($section)) {
                continue;
            }
            foreach ($section['items'] ?? [] as $item) {
                if (!\is_array($item) || empty($item['key'])) {
                    continue;
                }
                $key = (string) $item['key'];
                $result[$key] = isset($prices[$key]) && \is_array($prices[$key])
                    ? $prices[$key]
                    : ['unit_price_chf' => null, 'is_active' => true];
            }
        }

        return $result;
    }

    public function generateTemplateKey(string $name): string
    {
        $base = $this->slugify($name);
        $base = substr($base !== '' ? $base : 'vorlage', 0, 40);

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $candidate = $base . '_' . bin2hex(random_bytes(3));
            if (!$this->repairTemplateRepository->findOneByTemplateKey($candidate) instanceof RepairTemplate) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Kein freier Vorlagen-Schlüssel gefunden');
    }

    private function createPriceRow(
        SupplierCompany $company,
        RepairTemplate $template,
        ?SupplierRepairTemplate $copyFrom,
    ): SupplierRepairTemplate {
        $supplierTemplate = new SupplierRepairTemplate();
        $supplierTemplate->setSupplierCompany($company);
        $supplierTemplate->setTemplateKey($template->getTemplateKey());
        if ($copyFrom instanceof SupplierRepairTemplate) {
            $supplierTemplate->setPricesJson(
                $this->syncPricesWithStructure($copyFrom->getPricesJson(), $template->getStructureJson()),
            );
            $supplierTemplate->setServicesJson($copyFrom->getServicesJson());
            $supplierTemplate->setFlatRateChf($copyFrom->getFlatRateChf());
        } else {
            $supplierTemplate->setPricesJson($this->buildDefaultPricesJson($template));
            $supplierTemplate->setServicesJson(['services' => []]);
        }
        $this->entityManager->persist($supplierTemplate);

        return $supplierTemplate;
    }

    private function requireName(mixed $name): string
    {
        if (!\is_string($name) || trim($name) === '') {
            throw new \InvalidArgumentException('name ist erforderlich');
        }
        $name = trim($name);
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new \InvalidArgumentException('name ist zu lang (max. 160 Zeichen)');
        }

        return $name;
    }

    private function normalizeManufacturer(mixed $manufacturer): ?string
    {
        if ($manufacturer === null || $manufacturer === '') {
            return null;
        }
        if (!\is_string($manufacturer)) {
            throw new \InvalidArgumentException('manufacturer muss Text sein');
        }
        if (mb_strlen(trim($manufacturer)) > self::MAX_MANUFACTURER_LENGTH) {
            throw new \InvalidArgumentException('manufacturer ist zu lang (max. 120 Zeichen)');
        }

        return trim($manufacturer);
    }

    private function normalizeMaterialClass(mixed $materialClass): string
    {
        if ($materialClass === null || $materialClass === '') {
            return RepairTemplate::MATERIAL_CLASS_TENT;
        }
        if (!\in_array($materialClass, RepairTemplate::ALL_MATERIAL_CLASSES, true)) {
            throw new \InvalidArgumentException(
                'Ungültige material_class. Erlaubt: ' . implode(', ', RepairTemplate::ALL_MATERIAL_CLASSES),
            );
        }

        return $materialClass;
    }

    /**
     * @return array<mixed>|null
     */
    private function normalizeDiagram(mixed $diagram): ?array
    {
        if ($diagram === null) {
            return null;
        }
        if (!\is_array($diagram)) {
            throw new \InvalidArgumentException('diagram_json muss ein Objekt sein');
        }

        return $diagram;
    }

    private function requireKey(mixed $key, string $what): string
    {
        if (!\is_string($key) || !preg_match(self::KEY_PATTERN, $key)) {
            throw new \InvalidArgumentException(sprintf('%s: Schlüssel nur aus Kleinbuchstaben, Ziffern und Unterstrich', $what));
        }

        return $key;
    }

    private function requireLabel(mixed $label, string $what): void
    {
        if (!\is_string($label) || trim($label) === '') {
            throw new \InvalidArgumentException(sprintf('%s: Bezeichnung ist erforderlich', $what));
        }
    }

    private function slugify(string $value): string
    {
        $value = mb_strtolower($value);
        $value = strtr($value, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'à' => 'a']);
        $value = (string) preg_replace('/[^a-z0-9]+/', '_', $value);

        return trim($value, '_');
    }

    /**
     * @return array<string, array{unit_price_chf: null, is_active: bool}>
     */
    public function buildDefaultPricesJson(RepairTemplate $platform): array
    {
        $prices = [];
        $structure = $platform->getStructureJson();
        $sections = $structure['sections'] ?? [];

        foreach ($sections as $section) {
            if (!\is_array($section)) {
                continue;
            }
            foreach ($section['items'] ?? [] as $item) {
                if (!\is_array($item) || empty($item['key'])) {
                    continue;
                }
                $key = (string) $item['key'];
                $prices[$key] = [
                    'unit_price_chf' => null,
                    'is_active' => true,
                ];
            }
        }

        return $prices;
    }
}

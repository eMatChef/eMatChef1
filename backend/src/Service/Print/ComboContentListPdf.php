<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Entity\MaterialComboComponent;
use App\Entity\MaterialComboOption;
use App\Entity\MaterialComboOptionDelta;
use App\Entity\MaterialComboOptionGroup;
use App\Entity\MaterialItem;
use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfPage;
use App\Service\Pdf\PdfRenderer;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Pdf\PdfResult;
use App\Entity\PublicCode;
use App\Service\Public\PublicCodeService;
use App\Service\Storage\PrimaryStorageLookup;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Inhaltsliste einer Kombo als A4-Blatt zum Kontrollieren, ohne Preise.
 * Die Leseprüfung macht der Aufrufer. QR nur, wenn die Kombo schon einen eigenen Code hat.
 *
 * @phpstan-type Line array{qty: int, name: string, detail: string}
 */
class ComboContentListPdf
{
    private const TYPES = ['physical_combo' => 'Physische Kombo', 'virtual_combo' => 'Virtuelle Kombo'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PdfRenderer $renderer,
        private PublicCodeService $publicCodes,
        private PrimaryStorageLookup $primaryStorage,
    ) {
    }

    public function render(MaterialItem $combo): PdfResult
    {
        return new PdfResult(
            $this->renderer->render(new PdfDocument($this->html($combo), 'Inhaltsliste ' . $combo->getName())),
            'inhaltsliste-' . PdfResponseFactory::safeStem($combo->getName(), 'kombo') . '.pdf',
        );
    }

    public function html(MaterialItem $combo): string
    {
        $code = $this->ownPublicCode($combo);
        $body = PrintSheet::head([
            'Kombo' => $combo->getName(),
            'Typ' => self::TYPES[$combo->getMaterialType()] ?? $combo->getMaterialType(),
            'Department' => $combo->getDepartment()->getName(),
            'Lagerort' => $this->location($combo),
        ], $code?->getPublicCode(), $code === null ? null : $this->publicCodes->buildQrUrl($code->getPublicCode()));

        $parts = $this->partRows($combo);
        $body .= $parts === ''
            ? '<p class="muted">Keine Teile eingetragen.</p>'
            : '<table class="list"><thead><tr><th class="qty">Menge</th><th>Teil</th><th class="check">kontrolliert</th></tr></thead><tbody>'
                . $parts . '</tbody></table>';

        $options = $this->optionRows($combo);
        if ($options !== '') {
            $body .= '<h2>Optionen</h2><table class="list"><thead><tr><th class="qty">Menge</th><th>Teil</th><th class="check">kontrolliert</th></tr></thead><tbody>'
                . $options . '</tbody></table>';
        }

        return PdfPage::wrap(
            'Inhaltsliste',
            $body,
            $combo->getName(),
            PrintSheet::local(new \DateTimeImmutable()),
            PrintSheet::CSS . '.group{font-weight:bold;padding-top:9px;}',
        );
    }

    /** QR der verknüpften Kiste, sonst der Charge der physischen Kombo. Virtuelle Kombos haben keinen eigenen Code. */
    public function ownPublicCode(MaterialItem $combo): ?PublicCode
    {
        if ($combo->getMaterialType() !== 'physical_combo') {
            return null;
        }

        $linkedId = $combo->getLinkedContainerBatchId();
        if ($linkedId !== null && $linkedId !== '') {
            $linked = $this->publicCodes->getActiveBatchPublicCode($linkedId);
            if ($linked !== null) {
                return $linked;
            }
        }

        foreach ($combo->getBatches() as $batch) {
            if ($batch->getStatus() !== 'active') {
                continue;
            }
            $code = $this->publicCodes->getActiveBatchPublicCode((string) $batch->getId());
            if ($code !== null) {
                return $code;
            }
        }

        return null;
    }

    private function location(MaterialItem $combo): string
    {
        $place = $this->primaryStorage->byMaterialIds([(string) $combo->getId()])[(string) $combo->getId()] ?? null;

        return $this->publicCodes->buildStorageSlotLabel(
            (string) $combo->getStorageAddress()?->getName(),
            (string) ($place['rack_name'] ?? $combo->getLocation()),
            (string) ($place['slot_name'] ?? ''),
        );
    }

    private function partRows(MaterialItem $combo): string
    {
        $rows = '';
        foreach ($this->components($combo) as $component) {
            $rows .= $this->row($component['qty'], $component['name'], $component['detail']);
        }

        return $rows;
    }

    /**
     * @return list<Line>
     */
    public function parts(MaterialItem $combo): array
    {
        return $this->components($combo);
    }

    /** @return list<Line> */
    private function components(MaterialItem $combo): array
    {
        /** @var list<MaterialComboComponent> $components */
        $components = $this->entityManager->getRepository(MaterialComboComponent::class)->createQueryBuilder('cc')
            ->leftJoin('cc.componentMaterial', 'cm')->addSelect('cm')
            ->leftJoin('cc.componentBatch', 'cb')->addSelect('cb')
            ->where('cc.parentMaterialId = :id')
            ->setParameter('id', $combo->getId())
            ->orderBy('cc.sortOrder', 'ASC')
            ->addOrderBy('cm.name', 'ASC')
            ->getQuery()
            ->getResult();

        $lines = [];
        foreach ($components as $component) {
            $notes = [];
            $serial = trim((string) $component->getComponentBatch()?->getSerialNumber());
            if ($serial !== '') {
                $notes[] = 'S/N ' . $serial;
            }
            if ($component->getIsOptional()) {
                $notes[] = 'optional';
            }
            if ($component->getComponentSource() === 'self_provided') {
                $notes[] = 'selbst mitbringen';
            }
            $lines[] = [
                'qty' => $component->getQty(),
                'name' => $component->getComponentMaterial()->getName(),
                'detail' => implode(' · ', $notes),
            ];
        }

        return $lines;
    }

    private function optionRows(MaterialItem $combo): string
    {
        if ($combo->getMaterialType() !== 'virtual_combo') {
            return '';
        }

        /** @var list<MaterialComboOptionGroup> $groups */
        $groups = $this->entityManager->getRepository(MaterialComboOptionGroup::class)
            ->findBy(['materialItemId' => $combo->getId()], ['sortOrder' => 'ASC', 'name' => 'ASC']);
        /** @var list<MaterialComboOption> $options */
        $options = $this->entityManager->getRepository(MaterialComboOption::class)
            ->findBy(['materialItemId' => $combo->getId()], ['sortOrder' => 'ASC', 'name' => 'ASC']);

        $byGroup = [];
        $standalone = [];
        foreach ($options as $option) {
            $groupId = $option->getOptionGroupId();
            if ($groupId === null) {
                $standalone[] = $option;
            } else {
                $byGroup[$groupId][] = $option;
            }
        }

        $rows = '';
        foreach ($groups as $group) {
            $rows .= '<tr><td colspan="3" class="group">' . PdfPage::e($group->getName()) . '</td></tr>';
            foreach ($byGroup[(string) $group->getId()] ?? [] as $option) {
                $rows .= $this->optionBlock($option);
            }
        }
        foreach ($standalone as $option) {
            $rows .= $this->optionBlock($option);
        }

        return $rows;
    }

    private function optionBlock(MaterialComboOption $option): string
    {
        $label = $option->getName();
        if ($option->getDefaultSelected()) {
            $label .= ' (vorausgewählt)';
        } elseif ($option->getDisplayMode() === 'toggle') {
            $label .= ' (optional)';
        }
        $rows = '<tr><td colspan="3" class="group">' . PdfPage::e($label) . '</td></tr>';

        /** @var list<MaterialComboOptionDelta> $deltas */
        $deltas = $this->entityManager->getRepository(MaterialComboOptionDelta::class)->createQueryBuilder('d')
            ->leftJoin('d.componentMaterial', 'cm')->addSelect('cm')
            ->where('d.optionId = :id')
            ->setParameter('id', $option->getId())
            ->orderBy('d.sortOrder', 'ASC')
            ->getQuery()
            ->getResult();

        foreach ($deltas as $delta) {
            $detail = $delta->getComponentSource() === 'self_provided' ? 'selbst mitbringen' : '';
            $rows .= $this->row($delta->getQtyDelta(), $delta->getComponentMaterial()->getName(), $detail);
        }

        return $rows;
    }

    private function row(int $qty, string $name, string $detail): string
    {
        $nameHtml = PdfPage::e($name) . ($detail !== '' ? '<div class="muted">' . PdfPage::e($detail) . '</div>' : '');

        return '<tr><td class="qty">' . $qty . '</td><td>' . $nameHtml . '</td><td class="check">' . PrintSheet::BOX . '</td></tr>';
    }
}

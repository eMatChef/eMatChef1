<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Entity\Activity;
use App\Entity\ActivityItem;
use App\Entity\ActivityPackContainer;
use App\Entity\ActivityPackContainerItem;
use App\Entity\MaterialItem;
use App\Service\ActivityKisteMaterialLinker;
use App\Service\ComboResolutionService;
use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfPage;
use App\Service\Pdf\PdfRenderer;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Pdf\PdfResult;
use App\Service\Public\PublicCodeService;
use App\Service\Storage\PrimaryStorageLookup;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Packliste einer Aktivität als A4-Blatt, ohne Preise. Die Leseprüfung macht der Aufrufer.
 * shortcut: Dompdf braucht bei 128 MB Limit höchstens rund 500 Zeilen; bei grösseren Listen Speicherlimit oder Erzeugung anpassen.
 *
 * @phpstan-type Part array{qty: int, name: string, location: string}
 * @phpstan-type Line array{material_id: string, qty: int, name: string, location: string, category: string, note: string, parts: list<Part>}
 */
class ActivityPackListPdf
{
    private const TYPES = ['activity' => 'Aktivität', 'camp' => 'Lager', 'event' => 'Event', 'external' => 'Extern'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PdfRenderer $renderer,
        private PublicCodeService $publicCodes,
        private ComboResolutionService $combos,
        private ActivityKisteMaterialLinker $kisteLinker,
        private PrimaryStorageLookup $primaryStorage,
    ) {
    }

    public function render(Activity $activity, bool $byCategory = false, bool $withParts = true, bool $signatures = true): PdfResult
    {
        $html = $this->html($activity, $byCategory, $withParts, $signatures);

        return new PdfResult(
            $this->renderer->render(new PdfDocument($html, 'Packliste ' . $activity->getName())),
            'packliste-' . PdfResponseFactory::safeStem($activity->getName(), 'aktivitaet') . '.pdf',
        );
    }

    public function html(Activity $activity, bool $byCategory = false, bool $withParts = true, bool $signatures = true): string
    {
        $e = PdfPage::e(...);
        $rows = '';
        $category = null;
        foreach ($this->lines($activity, $byCategory) as $line) {
            if ($byCategory && $line['category'] !== $category) {
                $category = $line['category'];
                $rows .= '<tr><td colspan="5" class="group">' . $e($category !== '' ? $category : 'Ohne Kategorie') . '</td></tr>';
            }
            $rows .= $this->row($line['qty'], $e($line['name']) . ($line['note'] !== '' ? '<div class="muted">' . nl2br($e($line['note'])) . '</div>' : ''), $line['location']);
            foreach ($withParts ? $line['parts'] : [] as $part) {
                $rows .= $this->row($part['qty'], '<div class="part">' . $e($part['name']) . '</div>', $part['location']);
            }
        }

        $code = $this->publicCodes->getActiveActivityPublicCode((string) $activity->getId())?->getPublicCode();
        $body = PrintSheet::head([
            'Aktivität' => $activity->getName(),
            'Typ' => self::TYPES[$activity->getType()] ?? $activity->getType(),
            'Von / bis' => implode(' – ', array_map(
                static fn (\DateTimeInterface $d): string => PrintSheet::local($d)->format('d.m.Y H:i'),
                array_filter([$activity->getUsageStart(), $activity->getUsageEnd()]),
            )),
            'Ort' => implode(', ', array_unique(array_filter([
                trim((string) $activity->getVenueAddress()?->getName()),
                trim((string) $activity->getVenueAddress()?->getFullAddress()),
            ]))),
            'Verantwortlich' => (string) ($activity->getResponsibleUser() ?? $activity->getCreatedByUser())?->getProfile()?->getDisplayName(),
            'Department' => $activity->getDepartment()->getName(),
        ], $code, $code === null ? null : $this->publicCodes->buildQrUrl($code));

        $body .= $rows === ''
            ? '<p class="muted">Kein Material eingetragen.</p>'
            : '<table class="list"><thead><tr><th class="qty">Menge</th><th>Material</th><th class="place">Lagerort</th><th class="check">gepackt</th><th class="check">zurück</th></tr></thead><tbody>'
                . $rows . '</tbody></table>';
        if (trim((string) $activity->getNotes()) !== '') {
            $body .= '<h2>Notizen</h2><div>' . nl2br($e(trim((string) $activity->getNotes()))) . '</div>';
        }
        if ($signatures) {
            $body .= PrintSheet::signatures(['Ausgabe: Datum, Unterschrift', 'Rücknahme: Datum, Unterschrift']);
        }

        return PdfPage::wrap(
            'Packliste',
            $body,
            $activity->getName(),
            PrintSheet::local(new \DateTimeImmutable()),
            PrintSheet::CSS . '.place{width:48mm;}.part{padding-left:6mm;}.group{font-weight:bold;padding-top:9px;}',
        );
    }

    /**
     * Zeilen der Packliste. Was in einer Kiste gepackt ist, steht bei der Kiste und nicht ein zweites Mal als eigene Zeile;
     * die Summe je Material bleibt gleich wie in der Materialliste.
     *
     * @return list<Line>
     */
    public function lines(Activity $activity, bool $byCategory = false): array
    {
        /** @var list<ActivityItem> $items */
        $items = $this->entityManager->getRepository(ActivityItem::class)->createQueryBuilder('ai')
            ->innerJoin('ai.materialItem', 'mi')->addSelect('mi')
            ->leftJoin('mi.category', 'c')->addSelect('c')
            ->leftJoin('mi.storageAddress', 'sa')->addSelect('sa')
            ->where('ai.activityId = :id')
            ->setParameter('id', $activity->getId())
            ->orderBy('mi.name', 'ASC')
            ->getQuery()
            ->getResult();

        /** @var array<string, list<ActivityItem>> $children */
        $children = [];
        foreach ($items as $item) {
            if ($item->getParentActivityItemId() !== null) {
                $children[$item->getParentActivityItemId()][] = $item;
            }
        }

        /** @var array<string, MaterialItem> $materials alle Materialien des Blatts, für die Lagerorte */
        $materials = [];
        /** @var list<array{material: MaterialItem, qty: int, name: string, note: string, parts: list<array{qty: int, name: string, material: ?MaterialItem}>}> $lines */
        $lines = [];
        foreach ($items as $item) {
            $material = $item->getMaterialItem();
            $materials[(string) $material->getId()] = $material;
            if ($item->getParentActivityItemId() !== null) {
                continue;
            }
            $notes = [trim((string) $item->getNotes())];
            if ($material->getDepartmentId() !== $activity->getDepartmentId()) {
                $notes[] = 'von ' . $material->getDepartment()->getName();
            }
            $lines[] = [
                'material' => $material,
                'qty' => $item->getQuantity(),
                'name' => $material->getName(),
                'note' => implode("\n", array_filter($notes)),
                'parts' => $this->comboParts($item, $children[(string) $item->getId()] ?? []),
            ];
        }

        $lines = $this->moveIntoCrates($activity, $lines);

        foreach ($lines as $line) {
            foreach ($line['parts'] as $part) {
                if ($part['material'] !== null) {
                    $materials[(string) $part['material']->getId()] = $part['material'];
                }
            }
        }
        $places = $this->primaryStorage->byMaterialIds(array_map(strval(...), array_keys($materials)));
        $location = fn (?MaterialItem $m): string => $m === null ? '' : $this->publicCodes->buildStorageSlotLabel(
            (string) $m->getStorageAddress()?->getName(),
            (string) ($places[(string) $m->getId()]['rack_name'] ?? $m->getLocation()),
            (string) ($places[(string) $m->getId()]['slot_name'] ?? ''),
        );

        $result = array_map(static fn (array $line): array => [
            'material_id' => (string) $line['material']->getId(),
            'qty' => $line['qty'],
            'name' => $line['name'],
            'location' => $location($line['material']),
            'category' => (string) $line['material']->getCategory()?->getName(),
            'note' => $line['note'],
            'parts' => array_map(static fn (array $p): array => ['qty' => $p['qty'], 'name' => $p['name'], 'location' => $location($p['material'])], $line['parts']),
        ], $lines);

        $key = $byCategory ? 'category' : 'location';
        usort($result, static fn (array $a, array $b): int => [$a[$key] === ''] <=> [$b[$key] === '']
            ?: strnatcasecmp($a[$key], $b[$key])
            ?: strnatcasecmp($a['name'], $b['name']));

        return $result;
    }

    /**
     * @param list<ActivityItem> $children gebuchte Teile einer virtuellen Kombo
     *
     * @return list<array{qty: int, name: string, material: ?MaterialItem}>
     */
    private function comboParts(ActivityItem $item, array $children): array
    {
        $material = $item->getMaterialItem();
        $snapshot = $item->getConfigSnapshot() ?? [];
        $parts = array_map(static fn (ActivityItem $child): array => [
            'qty' => $child->getQuantity(),
            'name' => $child->getMaterialItem()->getName(),
            'material' => $child->getMaterialItem(),
        ], $children);

        if ($material->getMaterialType() === 'physical_combo') {
            $comboId = (string) $material->getId();
            $options = \is_array($snapshot['selected_option_ids'] ?? null)
                ? array_values(array_map(strval(...), $snapshot['selected_option_ids']))
                : $this->combos->defaultSelectedOptionIds($comboId);
            foreach ($this->combos->resolve($comboId, $options)['stock'] as $id => $part) {
                $parts[] = [
                    'qty' => $part['qty_per_combo'] * $item->getQuantity(),
                    'name' => $part['name'],
                    'material' => $this->entityManager->find(MaterialItem::class, (string) $id),
                ];
            }
        }

        foreach (\is_array($snapshot['self_provided'] ?? null) ? $snapshot['self_provided'] : [] as $own) {
            $parts[] = ['qty' => (int) ($own['total_qty'] ?? 1), 'name' => ($own['name'] ?? '') . ' (selbst mitbringen)', 'material' => null];
        }

        return $parts;
    }

    /**
     * @param list<array{material: MaterialItem, qty: int, name: string, note: string, parts: list<array{qty: int, name: string, material: ?MaterialItem}>}> $lines
     *
     * @return list<array{material: MaterialItem, qty: int, name: string, note: string, parts: list<array{qty: int, name: string, material: ?MaterialItem}>}>
     */
    private function moveIntoCrates(Activity $activity, array $lines): array
    {
        /** @var list<ActivityPackContainer> $containers */
        $containers = $this->entityManager->getRepository(ActivityPackContainer::class)
            ->findBy(['activityId' => $activity->getId(), 'sourceActivityItemId' => null], ['label' => 'ASC']);

        $crates = [];
        foreach ($containers as $container) {
            $shellId = $this->kisteLinker->shellMaterialIdForPackContainer($container);
            $shell = $shellId === null ? null : $this->entityManager->find(MaterialItem::class, $shellId);
            if ($shell === null) {
                continue;
            }
            $target = null;
            foreach ($lines as $i => $line) {
                if ($line['qty'] > 0 && $line['material']->getId() === $shellId) {
                    $target = $i;
                    break;
                }
            }

            /** @var list<ActivityPackContainerItem> $contents */
            $contents = $this->entityManager->getRepository(ActivityPackContainerItem::class)->findBy(['packContainerId' => $container->getId()]);
            $isCombo = $shell->getMaterialType() === 'physical_combo';
            if ($isCombo && $target === null) {
                continue;
            }
            if (!$isCombo && $target !== null) {
                --$lines[$target]['qty'];
            }

            $parts = [];
            foreach ($contents as $content) {
                $open = $content->getQuantityPacked();
                $moved = 0;
                foreach ($lines as $i => $line) {
                    if ($line['parts'] === [] && $line['material']->getId() === $content->getMaterialItemId()) {
                        $take = min($open - $moved, $line['qty']);
                        $lines[$i]['qty'] -= $take;
                        $moved += $take;
                    }
                }
                if ($moved > 0) {
                    $parts[] = ['qty' => $moved, 'name' => $content->getMaterialItem()->getName(), 'material' => $content->getMaterialItem()];
                }
            }
            if ($isCombo) {
                $lines[$target]['parts'] = [...$lines[$target]['parts'], ...$parts];
            } else {
                $crates[] = [
                    'material' => $shell,
                    'qty' => 1,
                    'name' => $container->getLabel(),
                    'note' => $target === null ? '' : $lines[$target]['note'],
                    'parts' => $parts,
                ];
            }
        }

        return array_values(array_filter([...$lines, ...$crates], static fn (array $line): bool => $line['qty'] > 0));
    }

    private function row(int $qty, string $nameHtml, string $location): string
    {
        return '<tr><td class="qty">' . $qty . '</td><td>' . $nameHtml . '</td><td>' . PdfPage::e($location) . '</td><td class="check">'
            . PrintSheet::BOX . '</td><td class="check">' . PrintSheet::BOX . '</td></tr>';
    }
}

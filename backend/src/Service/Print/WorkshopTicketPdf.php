<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Entity\MaterialBatch;
use App\Entity\RepairTemplate;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Issue\IssuePhotoAccessService;
use App\Service\Media\MediaPhotoNormalizer;
use App\Service\Media\MediaStorageService;
use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfPage;
use App\Service\Pdf\PdfRenderer;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Pdf\PdfResult;
use App\Service\Public\PublicCodeService;
use App\Service\Storage\PrimaryStorageLookup;
use App\Service\Workshop\WorkshopPhotoAccessService;
use Doctrine\ORM\EntityManagerInterface;

/** Auftragsblatt eines Werkstatt-Tickets als A4-Blatt, ohne Preise. Die Leseprüfung des Tickets macht der Aufrufer. */
class WorkshopTicketPdf
{
    private const MAX_PHOTOS = 2;
    private const PHOTO_WIDTH_PX = 1000;
    private const PHOTO_BOX_MM = [84, 48];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PdfRenderer $renderer,
        private PublicCodeService $publicCodes,
        private PrimaryStorageLookup $primaryStorage,
        private MediaStorageService $mediaStorage,
        private MediaPhotoNormalizer $photoNormalizer,
        private WorkshopPhotoAccessService $ticketPhotoAccess,
        private IssuePhotoAccessService $issuePhotoAccess,
    ) {
    }

    public function render(WorkshopTicket $ticket, User $viewer): PdfResult
    {
        return new PdfResult(
            $this->renderer->render(new PdfDocument($this->html($ticket, $viewer), 'Werkstattauftrag ' . $ticket->getTitle())),
            'werkstattauftrag-' . PdfResponseFactory::safeStem($ticket->getTitle(), 'auftrag') . '.pdf',
        );
    }

    public function html(WorkshopTicket $ticket, User $viewer): string
    {
        $e = PdfPage::e(...);
        $material = $ticket->getMaterialItem();
        $batch = $ticket->getMaterialBatch();
        $code = $this->publicCodes->getActiveWorkshopPublicCode((string) $ticket->getId())?->getPublicCode();

        $body = PrintSheet::head([
            'Auftrag' => $ticket->getTitle(),
            'Art' => $ticket->getTypeLabel(),
            'Status' => $ticket->getStatusLabel(),
            'Priorität' => $ticket->getPriorityLabel(),
            'Erstellt am' => PrintSheet::local($ticket->getCreatedAt())->format('d.m.Y'),
            'Aktivität' => (string) $ticket->getActivity()?->getName(),
            'Department' => $ticket->getDepartment()->getName(),
        ], $code, $code === null ? null : $this->publicCodes->buildQrUrl($code));

        $serial = trim((string) $batch?->getSerialNumber());
        $label = trim((string) $batch?->getLabel());
        $body .= '<h2>Material</h2><table><thead><tr><th class="qty">Menge</th><th>Material</th><th>Charge / Seriennummer</th><th>Lagerort</th></tr></thead><tbody>'
            . '<tr><td class="qty">' . max(1, $ticket->getAffectedQuantity() ?? 1) . '</td><td>' . $e($material->getName()) . '</td><td>'
            . $e(implode(' · ', array_filter([$label, $serial !== '' ? 'S/N ' . $serial : '']))) . '</td><td>' . $e($this->location($ticket, $batch)) . '</td></tr>';
        foreach ($ticket->getComboPartsSummary() as $part) {
            $body .= '<tr><td class="qty">' . $part['qty'] . '</td><td>Teil: ' . $e($part['name']) . '</td><td>'
                . $e(trim((string) $part['serial_number']) !== '' ? 'S/N ' . $part['serial_number'] : '') . '</td><td></td></tr>';
        }
        $body .= '</tbody></table>';

        $report = $ticket->getIssueReport();
        $texts = array_unique(array_filter([trim((string) $ticket->getDescription()), trim((string) $report?->getDescription())]));
        $body .= '<h2>Schaden</h2><div>' . ($texts === [] ? '<span class="muted">Keine Beschreibung erfasst.</span>' : nl2br($e(implode("\n", $texts)))) . '</div>';
        $photos = $this->photos($ticket, $viewer);
        if ($photos !== []) {
            $body .= '<table class="photos"><tr><td>' . implode('</td><td>', $photos) . '</td></tr></table>';
        }

        $body .= $this->checklist($ticket)
            . '<h2>Erledigte Arbeiten</h2>' . str_repeat('<div class="line"></div>', 4)
            . '<h2>Ersatzteile</h2><table class="spare"><thead><tr><th class="qty">Menge</th><th>Bezeichnung</th></tr></thead><tbody>'
            . str_repeat('<tr><td></td><td></td></tr>', 3) . '</tbody></table>'
            . PrintSheet::signatures(['Datum', 'Unterschrift']);

        return PdfPage::wrap(
            'Werkstattauftrag',
            $body,
            $ticket->getTitle(),
            PrintSheet::local(new \DateTimeImmutable()),
            PrintSheet::CSS . 'h2{page-break-after:avoid;}.photos td{border:0;padding:0;width:50%;}'
                . '.spare{page-break-inside:avoid;}.spare td{height:5mm;}.group{font-weight:bold;}',
        );
    }

    private function location(WorkshopTicket $ticket, ?MaterialBatch $batch): string
    {
        $material = $ticket->getMaterialItem();
        $rack = $batch?->getSlot()?->getRack() ?? $batch?->getRack();
        $slot = $batch?->getSlot();
        if ($rack === null) {
            foreach ($batch?->getAllocations() ?? [] as $allocation) {
                if ($allocation->getRack() !== null) {
                    $rack = $allocation->getRack();
                    $slot = $allocation->getSlot();
                    break;
                }
            }
        }
        $place = $rack !== null
            ? ['rack_name' => $rack->getName(), 'slot_name' => $slot?->getName()]
            : ($this->primaryStorage->byMaterialIds([(string) $material->getId()])[(string) $material->getId()] ?? null);

        return $this->publicCodes->buildStorageSlotLabel(
            (string) ($batch?->getStorageAddress() ?? $rack?->getStorageAddress() ?? $material->getStorageAddress())?->getName(),
            (string) ($place['rack_name'] ?? $material->getLocation()),
            (string) ($place['slot_name'] ?? ''),
        );
    }

    /** Positionen der Reparaturvorlage des Materials, mit den im Ticket gewählten Mengen. */
    private function checklist(WorkshopTicket $ticket): string
    {
        $e = PdfPage::e(...);
        $checklist = $ticket->getRepairChecklist() ?? [];
        $key = trim((string) $ticket->getMaterialItem()->getRepairTemplateKey());
        $template = $key === '' ? null : $this->entityManager->getRepository(RepairTemplate::class)->findOneBy(['templateKey' => $key]);

        $rows = '';
        foreach ($template?->getStructureJson()['sections'] ?? [] as $section) {
            if (($section['items'] ?? []) === []) {
                continue;
            }
            $rows .= '<tr><td colspan="3" class="group">' . $e((string) ($section['label'] ?? '')) . '</td></tr>';
            foreach ($section['items'] as $item) {
                $qty = (int) ($checklist['items'][$item['key'] ?? '']['quantity'] ?? 0);
                $rows .= '<tr><td class="check">' . PrintSheet::BOX . '</td><td>' . $e((string) ($item['label'] ?? '')) . '</td><td class="qty">' . ($qty > 0 ? $qty : '') . '</td></tr>';
            }
        }
        $notes = array_filter([
            ($checklist['scope'] ?? '') === 'whole_unit' ? 'Umfang: ganze Einheit' : '',
            \is_string($checklist['notes'] ?? null) ? trim($checklist['notes']) : '',
        ]);
        if ($rows === '' && $notes === []) {
            return '';
        }

        return '<h2>Checkliste</h2>' . ($notes === [] ? '' : '<div>' . nl2br($e(implode("\n", $notes))) . '</div>')
            . ($rows === '' ? '' : '<table><thead><tr><th class="check">erledigt</th><th>Position</th><th class="qty">Menge</th></tr></thead><tbody>' . $rows . '</tbody></table>');
    }

    /**
     * Fotos der Schadenmeldung (nur mit deren Leserecht), dann des Tickets, als eingebettete Bilder. Ablageort immer aus den Entitäten,
     * nie aus dem Foto-JSON: das kann der Client frei schreiben.
     *
     * @return list<string>
     */
    private function photos(WorkshopTicket $ticket, User $viewer): array
    {
        $paths = [];
        $report = $ticket->getIssueReport();
        if ($report !== null && $this->issuePhotoAccess->canViewPhoto($viewer, $report->getActivity(), $report)) {
            foreach ($this->filenames($report->getPhotos()) as $name) {
                $paths[] = fn (): string => $this->mediaStorage->resolveStoredFilePath(
                    MediaStorageService::CONTEXT_ISSUE_REPORT,
                    $report->getActivity()->getDepartmentId(),
                    (string) $report->getId(),
                    $name,
                );
            }
        }
        foreach ($this->filenames($ticket->getPhotos()) as $name) {
            $paths[] = fn (): string => $this->mediaStorage->resolveWorkshopTicketFilePath(
                $ticket->getDepartmentId(),
                (string) $ticket->getId(),
                $name,
                $this->ticketPhotoAccess->resolveLegacySupplierCompanyIdForPhoto($ticket, $name),
            );
        }

        $images = [];
        foreach ($paths as $path) {
            if (\count($images) === self::MAX_PHOTOS) {
                break;
            }
            try {
                $image = $this->photoTag($path());
            } catch (\InvalidArgumentException) {
                continue; // Datei fehlt oder Name ungültig: Blatt trotzdem drucken
            }
            if ($image !== null) {
                $images[] = $image;
            }
        }

        return $images;
    }

    /**
     * @param list<mixed>|null $photos
     *
     * @return list<string>
     */
    private function filenames(?array $photos): array
    {
        return array_values(array_filter(
            array_column($this->photoNormalizer->normalizeOutgoing($photos), 'filename'),
            static fn (mixed $name): bool => \is_string($name) && $name !== '',
        ));
    }

    /** Verkleinert als JPEG: Dompdf bettet WebP sonst als grosses PNG ein. */
    private function photoTag(string $path): ?string
    {
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            return null;
        }
        if (imagesx($image) > self::PHOTO_WIDTH_PX) {
            $image = imagescale($image, self::PHOTO_WIDTH_PX) ?: $image;
        }
        ob_start();
        imagejpeg($image, null, 80);

        $width = min(self::PHOTO_BOX_MM[0], self::PHOTO_BOX_MM[1] * imagesx($image) / imagesy($image));

        return sprintf('<img src="data:image/jpeg;base64,%s" style="width:%.1Fmm" alt="Foto">', base64_encode((string) ob_get_clean()), $width);
    }
}

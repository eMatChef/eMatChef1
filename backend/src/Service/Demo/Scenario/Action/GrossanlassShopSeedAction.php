<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\DepartmentGrossanlassOffer;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Grossanlass\GrossanlassOfferService;
use App\Service\Grossanlass\GrossanlassPlanungService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `ga.shop.seed`: Weiterverkaufs-Shop des Anlasses mit Fenster und veröffentlichten Angeboten (Dienste von Planung und Shop, wie
 * der `ga-mw` es in der Verwaltung tut). Params: `account` (Konto mit Shop-Verwaltung), `name`, `opens`, `closes` (Wandzeit, ISO),
 * `offers` (Liste mit `title`, `description`, `price_chf`, `quantity`, `condition`, `pickup_place`, `visibility`).
 * Ledger-Schlüssel je Angebot `<szenario>:angebot:<titel>`; vorhandene Angebote bleiben unberührt.
 */
final class GrossanlassShopSeedAction implements DemoTimelineAction
{
    public function __construct(
        private GrossanlassPlanungService $planung,
        private GrossanlassOfferService $offers,
        private DemoActors $actors,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function key(): string
    {
        return 'ga.shop.seed';
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public static function seedKey(string $scenarioKey, string $title): string
    {
        $ascii = strtr(mb_strtolower($title), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return $scenarioKey . ':angebot:' . trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $department = $context->requireDepartment();
        $user = $this->actors->user((string) $params['account']);
        $this->planung->update($department, $user, ['shop_name' => (string) $params['name'], 'shop_opens_at' => (string) $params['opens'], 'shop_closes_at' => (string) $params['closes']]);
        foreach ((array) $params['offers'] as $def) {
            $def = (array) $def;
            $seedKey = self::seedKey($context->scenarioKey(), (string) $def['title']);
            if ($context->findRecord($seedKey) !== null) {
                ++$report->unchanged;
                continue;
            }
            $saved = $this->offers->save($department, $user, null, $def);
            $this->offers->setStatus($department, $user, (string) $saved['id'], DepartmentGrossanlassOffer::STATUS_PUBLISHED);
            $offer = $this->entityManager->find(DepartmentGrossanlassOffer::class, $saved['id']);
            \assert($offer instanceof DepartmentGrossanlassOffer);
            $context->record($seedKey, $offer, $offer->getId());
            ++$report->created;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Service\Inventory;

use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Auswahl einer Inventur: alles, Lagerorte (Standort, Gestell, Fach, Kiste – samt allem darin), Kategorien (samt
 * Unterkategorien) oder einzelne Artikel.
 *
 * @phpstan-import-type Row from WarehouseStock
 * @phpstan-type Scope array{type: 'all'|'places'|'categories'|'items', ids: list<string>}
 */
class InventoryScope
{
    private const TYPES = ['all', 'places', 'categories', 'items'];

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return Scope
     *
     * @throws \InvalidArgumentException
     */
    public function normalize(mixed $raw): array
    {
        $type = \is_array($raw) ? ($raw['type'] ?? null) : null;
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Auswahl fehlt: alles, Lagerorte, Kategorien oder Artikel');
        }
        $ids = array_values(array_unique(array_filter(\is_array($raw['ids'] ?? null) ? $raw['ids'] : [], static fn (mixed $id): bool => \is_string($id) && $id !== '')));
        if ($type !== 'all' && $ids === []) {
            throw new \InvalidArgumentException('Mindestens einen Eintrag auswählen');
        }

        return ['type' => $type, 'ids' => $type === 'all' ? [] : $ids];
    }

    /**
     * @param Scope $scope
     * @return callable(Row): bool
     */
    public function filter(array $scope, WarehouseStock $stock, string $departmentId): callable
    {
        $ids = $scope['ids'];
        if ($scope['type'] === 'categories') {
            /** @var list<Category> $categories */
            $categories = $this->entityManager->getRepository(Category::class)->findBy(['departmentId' => $departmentId]);
            do {
                $before = \count($ids);
                foreach ($categories as $category) {
                    if (\in_array($category->getParentId(), $ids, true) && !\in_array($category->getId(), $ids, true)) {
                        $ids[] = (string) $category->getId();
                    }
                }
            } while (\count($ids) > $before);
        }

        return match ($scope['type']) {
            'places' => static function (array $row) use ($ids, $stock): bool {
                foreach ($ids as $id) {
                    if ($stock->isWithin($row['place'], $id)) {
                        return true;
                    }
                }

                return false;
            },
            'categories' => static fn (array $row): bool => \in_array($row['category_id'], $ids, true),
            'items' => static fn (array $row): bool => \in_array($row['material_id'], $ids, true),
            default => static fn (array $row): bool => true,
        };
    }
}

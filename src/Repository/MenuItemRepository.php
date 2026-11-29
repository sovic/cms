<?php

namespace Sovic\Cms\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use SortDirection;
use Sovic\Cms\Entity\MenuItem;

/**
 * @method MenuItem|null find($id, $lockMode = null, $lockVersion = null)
 * @method MenuItem|null findOneBy(array $criteria, array $orderBy = null)
 * @method MenuItem[]    findAll()
 * @method MenuItem[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class MenuItemRepository extends EntityRepository
{
    /**
     * @return MenuItem[]
     */
    public function findAllOrdered(): array
    {
        return $this->findBy(
            [],
            ['sequence' => 'ASC', 'id' => 'ASC'],
        );
    }

    /**
     * @return MenuItem[]
     */
    public function findPublishedOrdered(): array
    {
        return $this->findBy(
            ['isPublic' => true],
            ['sequence' => 'ASC', 'id' => 'ASC'],
        );
    }

    public function createRootQueryBuilder(): QueryBuilder
    {
        $qb = $this->createQueryBuilder('m');
        $qb->where('m.position IS NOT NULL');
        $qb->andWhere('m.parentId IS NULL');
        $qb->addOrderBy('m.name', SortDirection::Ascending);
        $qb->addOrderBy('m.id', SortDirection::Ascending);

        return $qb;
    }

    /**
     * @return MenuItem[]
     */
    public function findRootWithPosition(): array
    {
        return $this->createRootQueryBuilder()->getQuery()->getResult();
    }

    /**
     * @return MenuItem[]
     */
    public function findByPosition(string $position): array
    {
        return $this->findBy(
            ['position' => $position],
            ['sequence' => 'ASC', 'id' => 'ASC'],
        );
    }

    /**
     * Build a hierarchical tree structure from a flat list.
     *
     * @param MenuItem[] $items
     * @return array<int, array{item: MenuItem, children: array}>
     */
    public function buildTree(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $parentId = $item->getParentId() ?? 0;
            $grouped[$parentId][] = $item;
        }

        return $this->buildSubtree($grouped, 0);
    }

    /**
     * Build a tree for a specific position (root items with a given position and all their descendants).
     *
     * @param MenuItem[] $items
     * @return array<int, array{item: MenuItem, children: array}>
     */
    public function buildTreeForPosition(array $items, string $position): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $parentId = $item->getParentId() ?? 0;
            $grouped[$parentId][] = $item;
        }

        // find root items with the given position
        $roots = [];
        foreach ($grouped[0] ?? [] as $item) {
            if ($item->getPosition() === $position) {
                $roots[] = [
                    'item' => $item,
                    'children' => $this->buildSubtree($grouped, $item->getId()),
                ];
            }
        }

        return $roots;
    }

    public function resequenceTree(MenuItem $item): void
    {
        $em = $this->getEntityManager();
        $allItems = $this->findAllOrdered();

        $itemsById = [];
        foreach ($allItems as $i) {
            $itemsById[$i->getId()] = $i;
        }

        $root = $item;
        while ($root->getParentId() !== null && isset($itemsById[$root->getParentId()])) {
            $root = $itemsById[$root->getParentId()];
        }

        $grouped = [];
        foreach ($allItems as $i) {
            $grouped[$i->getParentId() ?? 0][] = $i;
        }

        $subtreeParentIds = [$root->getId()];
        $groupedSubtree = [0 => [$root]];
        while (!empty($subtreeParentIds)) {
            $parentId = array_shift($subtreeParentIds);
            if (isset($grouped[$parentId])) {
                $groupedSubtree[$parentId] = $grouped[$parentId];
                foreach ($grouped[$parentId] as $child) {
                    $subtreeParentIds[] = $child->getId();
                }
            }
        }

        foreach ($groupedSubtree as $siblings) {
            $seq = 1;
            foreach ($siblings as $sibling) {
                $sibling->setSequence($seq++);
                $em->persist($sibling);
            }
        }

        $em->flush();
    }

    /**
     * @param array<int, MenuItem[]> $grouped
     * @return array<int, array{item: MenuItem, children: array}>
     */
    private function buildSubtree(array $grouped, int $parentId): array
    {
        $tree = [];
        foreach ($grouped[$parentId] ?? [] as $item) {
            $tree[] = [
                'item' => $item,
                'children' => $this->buildSubtree($grouped, $item->getId()),
            ];
        }

        return $tree;
    }
}

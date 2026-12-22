<?php

namespace Sovic\Cms\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Exception;
use SortDirection;
use Sovic\Cms\Entity\Gallery;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Gallery\GalleryUtils;

/**
 * @method GalleryItem|null find($id, $lockMode = null, $lockVersion = null)
 * @method GalleryItem|null findOneBy(array $criteria, array $orderBy = null)
 * @method GalleryItem[]    findAll()
 * @method GalleryItem[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class GalleryItemRepository extends EntityRepository
{
    private function getGalleryQueryBuilder(Gallery $gallery): QueryBuilder
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $qb->select('gi')
            ->from(Gallery::class, 'g')
            ->where('g.model = :model');
        $qb->leftJoin(GalleryItem::class, 'gi', Join::ON, 'gi.galleryId = g.id');

        $qb->setParameter(':model', $gallery->getModel());
        $qb->andWhere('g.modelId = :model_id');
        $qb->setParameter(':model_id', $gallery->getModelId());
        $qb->andWhere('g.name = :gallery_name');
        $qb->setParameter(':gallery_name', $gallery->getName());

        // items are left-joined, skip the null row of an empty gallery
        $qb->andWhere('gi.id IS NOT NULL');

        return $qb;
    }

    private function getBatchQueryBuilder(string $model, array $modelIds, string $galleryName): QueryBuilder
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $qb->select('gi')
            ->from(Gallery::class, 'g')
            ->where('g.model = :model');
        $qb->leftJoin(GalleryItem::class, 'gi', Join::ON, 'gi.galleryId = g.id');

        $qb->andWhere('g.model = :model');
        $qb->setParameter(':model', $model);
        $qb->andWhere('g.modelId IN (:model_id)');
        $qb->setParameter(':model_id', $modelIds);
        $qb->andWhere('g.name = :gallery_name');
        $qb->setParameter(':gallery_name', $galleryName);

        // items are left-joined, skip the null row of an empty gallery
        $qb->andWhere('gi.id IS NOT NULL');

        return $qb;
    }

    public function findByGallery(Gallery $gallery, ?int $offset = null, ?int $limit = null): array
    {
        $qb = $this->getGalleryQueryBuilder($gallery);
        $qb->addOrderBy('gi.sequence', SortDirection::Ascending);
        // same sequence (items of an upload batch, older 1-based vs. renumbered 0-based sequences): upload order
        $qb->addOrderBy('gi.id', SortDirection::Ascending);
        if ($offset) {
            $qb->setFirstResult($offset);
        }
        if ($limit) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    public function countByGallery(Gallery $gallery): int
    {
        $qb = $this->getGalleryQueryBuilder($gallery);
        $qb->select('COUNT(gi.id)');

        try {
            return (int) $qb->getQuery()->getSingleScalarResult();
        } catch (NoResultException|NonUniqueResultException) {
            // TODO log

            return 0;
        }
    }

    public function findGalleryCoverImage(Gallery $gallery): ?GalleryItem
    {
        $qb = $this->getGalleryQueryBuilder($gallery);
        $qb->andWhere('gi.isCover = 1');
        $qb->orderBy('gi.id', SortDirection::Descending);
        $qb->setMaxResults(1);

        try {
            return $qb->getQuery()->getSingleResult();
        } catch (Exception) {
        }

        return null;
    }

    public function findGalleriesCovers(string $model, array $modelIds, string $galleryName): array
    {
        $qb = $this->getBatchQueryBuilder($model, $modelIds, $galleryName);
        $qb->andWhere('gi.isCover = 1');

        return $qb->getQuery()->getResult();
    }

    public function findGalleryHeroImage(Gallery $gallery): ?GalleryItem
    {
        $qb = $this->getGalleryQueryBuilder($gallery);
        // TODO single item, multiple variants
        $qb->andWhere($qb->expr()->orX('gi.isHero = 1', 'gi.isHeroMobile = 1'));
        $qb->setMaxResults(1);

        try {
            return $qb->getQuery()->getSingleResult();
        } catch (Exception) {
        }

        return null;
    }

    /**
     * Images of the gallery for GalleryOptimizer, ordered by id after the cursor.
     *
     * @return GalleryItem[]
     */
    public function findForOptimization(Gallery $gallery, ?int $afterId, int $limit, bool $force = false): array
    {
        $qb = $this->getOptimizationQueryBuilder($gallery, $afterId, $force);
        $qb->orderBy('gi.id', SortDirection::Ascending);
        $qb->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    public function countForOptimization(Gallery $gallery, ?int $afterId = null, bool $force = false): int
    {
        $qb = $this->getOptimizationQueryBuilder($gallery, $afterId, $force);
        $qb->select('COUNT(gi.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function getOptimizationQueryBuilder(Gallery $gallery, ?int $afterId, bool $force): QueryBuilder
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $qb->select('gi');
        $qb->from(GalleryItem::class, 'gi');
        $qb->where('gi.gallery = :gallery');
        $qb->setParameter('gallery', $gallery);
        $qb->andWhere('gi.path IS NOT NULL');
        $qb->andWhere('LOWER(gi.extension) IN (:extensions)');
        $qb->setParameter('extensions', GalleryUtils::ImageExtensions);

        if (!$force) {
            $qb->andWhere('gi.isOptimized = false');
        }
        if ($afterId !== null) {
            $qb->andWhere('gi.id > :after_id');
            $qb->setParameter('after_id', $afterId);
        }

        return $qb;
    }

    /**
     * Images of the gallery for "Přegenerovat náhledy", ordered by id after the cursor.
     *
     * @return GalleryItem[]
     */
    public function findForThumbRegeneration(Gallery $gallery, ?int $afterId, int $limit): array
    {
        $qb = $this->getThumbQueryBuilder($gallery, false);
        if ($afterId !== null) {
            $qb->andWhere('gi.id > :after_id');
            $qb->setParameter('after_id', $afterId);
        }
        $qb->orderBy('gi.id', SortDirection::Ascending);
        $qb->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    public function countForThumbRegeneration(Gallery $gallery, ?int $afterId = null): int
    {
        $qb = $this->getThumbQueryBuilder($gallery, false);
        if ($afterId !== null) {
            $qb->andWhere('gi.id > :after_id');
            $qb->setParameter('after_id', $afterId);
        }
        $qb->select('COUNT(gi.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Images without a thumbnail (all images with $force), newest first, before the cursor.
     *
     * @return GalleryItem[]
     */
    public function findMissingThumbs(?Gallery $gallery, ?int $beforeId, int $limit, bool $force = false): array
    {
        $qb = $this->getThumbQueryBuilder($gallery, !$force);
        if ($beforeId !== null) {
            $qb->andWhere('gi.id < :before_id');
            $qb->setParameter('before_id', $beforeId);
        }
        $qb->orderBy('gi.id', SortDirection::Descending);
        $qb->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    public function countMissingThumbs(?Gallery $gallery, ?int $beforeId = null, bool $force = false): int
    {
        $qb = $this->getThumbQueryBuilder($gallery, !$force);
        if ($beforeId !== null) {
            $qb->andWhere('gi.id < :before_id');
            $qb->setParameter('before_id', $beforeId);
        }
        $qb->select('COUNT(gi.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function getThumbQueryBuilder(?Gallery $gallery, bool $missingOnly): QueryBuilder
    {
        $qb = $this->getEntityManager()->createQueryBuilder();
        $qb->select('gi');
        $qb->from(GalleryItem::class, 'gi');
        $qb->where('gi.path IS NOT NULL');
        $qb->andWhere('LOWER(gi.extension) IN (:extensions)');
        $qb->setParameter('extensions', GalleryUtils::ImageExtensions);

        if ($gallery !== null) {
            $qb->andWhere('gi.gallery = :gallery');
            $qb->setParameter('gallery', $gallery);
        }
        if ($missingOnly) {
            $qb->andWhere('gi.isThumbGenerated = false');
        }

        return $qb;
    }
}

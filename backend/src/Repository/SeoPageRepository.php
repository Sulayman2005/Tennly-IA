<?php

namespace App\Repository;

use App\Entity\SeoPage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SeoPage>
 */
class SeoPageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SeoPage::class);
    }

    public function findPublishedBySlug(string $slug): ?SeoPage
    {
        return $this->findOneBy(['slug' => $slug, 'status' => SeoPage::STATUS_PUBLISHED]);
    }

    /**
     * Pages publiées ET validées : les seules listées dans /analyses, le
     * sitemap et /llms.txt.
     *
     * @return list<SeoPage>
     */
    public function findLatestIndexable(int $limit, int $offset = 0): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.status = :status')
            ->andWhere('p.approvedAt IS NOT NULL')
            ->setParameter('status', SeoPage::STATUS_PUBLISHED)
            ->orderBy('p.publishedAt', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countIndexable(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.status = :status')
            ->andWhere('p.approvedAt IS NOT NULL')
            ->setParameter('status', SeoPage::STATUS_PUBLISHED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Pages publiées en attente de relecture (servies en noindex).
     *
     * @return list<SeoPage>
     */
    public function findPendingReview(): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.status = :status')
            ->andWhere('p.approvedAt IS NULL')
            ->setParameter('status', SeoPage::STATUS_PUBLISHED)
            ->orderBy('p.publishedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneBySlug(string $slug): ?SeoPage
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Sujets déjà traités (publiés ou rejetés), pour ne jamais les régénérer.
     *
     * @return array<string, true>
     */
    public function findKnownSubjectKeys(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.subjectKey')
            ->getQuery()
            ->getSingleColumnResult();

        return array_fill_keys($rows, true);
    }

    /**
     * @return array<string, true>
     */
    public function findKnownSlugs(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.slug')
            ->getQuery()
            ->getSingleColumnResult();

        return array_fill_keys($rows, true);
    }
}

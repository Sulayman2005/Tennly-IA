<?php

namespace App\Repository;

use App\Entity\FreeTrialAssignment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FreeTrialAssignment>
 */
class FreeTrialAssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FreeTrialAssignment::class);
    }

    public function findByVisitorToken(string $visitorToken): ?FreeTrialAssignment
    {
        return $this->findOneBy(['visitorToken' => $visitorToken]);
    }
}

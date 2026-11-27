<?php

namespace App\Repository;

use App\Entity\Enum\SubscriptionStatus;
use App\Entity\Subscription;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Subscription>
 */
class SubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Subscription::class);
    }

    /**
     * L'abonnement en cours d'un utilisateur (trialing ou active) — utilisé
     * par CancelSubscriptionController pour savoir quoi résilier côté
     * Stripe. Un utilisateur ne devrait jamais avoir plus d'un abonnement
     * actif à la fois (le paywall ne propose de payer que si aucun n'est
     * déjà actif), donc le premier trouvé suffit ; on trie par date de
     * création décroissante pour rester correct même si ça arrivait.
     */
    public function findActiveForUser(User $user): ?Subscription
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->andWhere('s.status IN (:activeStatuses)')
            ->setParameter('user', $user->getId())
            ->setParameter('activeStatuses', [SubscriptionStatus::ACTIVE, SubscriptionStatus::TRIALING])
            ->orderBy('s.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}

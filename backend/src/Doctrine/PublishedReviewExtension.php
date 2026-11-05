<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Enum\ReviewStatus;
use App\Entity\Review;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * GET /api/reviews : restreint la collection aux avis APPROVED pour tout le
 * monde SAUF un ROLE_ADMIN, qui voit tout (y compris pending/rejected — sert
 * au back-office de modération, AdminReviewsView.vue). Même principe que
 * CurrentUserSubscriptionExtension pour Subscription::class, voir ce
 * fichier pour le contexte général sur cette convention.
 *
 * Sans ce filtre, n'importe quel visiteur pourrait lire des avis encore en
 * attente de modération (voire rejetés) juste en appelant GET /api/reviews
 * directement, en plus de les afficher sur la page d'accueil avant
 * validation — exactement ce que la modération manuelle est censée éviter.
 *
 * Trie aussi par date de dépôt décroissante (le plus récent en premier),
 * aussi bien pour l'affichage public que pour la liste de modération.
 */
final class PublishedReviewExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if (Review::class !== $resourceClass) {
            return;
        }

        $rootAlias = $queryBuilder->getRootAliases()[0];

        if (!$this->security->isGranted('ROLE_ADMIN')) {
            $queryBuilder
                ->andWhere(sprintf('%s.status = :published_status', $rootAlias))
                ->setParameter('published_status', ReviewStatus::APPROVED);
        }

        $queryBuilder->addOrderBy(sprintf('%s.createdAt', $rootAlias), 'DESC');
    }
}

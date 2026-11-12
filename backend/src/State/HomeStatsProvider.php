<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\HomeStatsSummary;
use App\Entity\Enum\MatchStatus;
use App\Entity\Prediction;
use App\Entity\TennisMatch;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Calcule GET /api/stats. Reprend volontairement le même calcul de "taux de
 * réussite" que AdminDashboardProvider::computeModelAccuracy() /
 * ModelReliabilityProvider (comparaison Prediction::favoritePlayer vs
 * TennisMatch::winner sur les matchs réellement terminés) plutôt que de le
 * factoriser dans un service partagé — même choix que ModelReliabilityProvider,
 * pour ne jamais risquer de régression sur les endpoints déjà en place en les
 * modifiant pour ce nouveau. Seule différence ici : ce chiffre est limité aux
 * 90 derniers jours (label "réussite sur 90 jours" de la page d'accueil).
 *
 * Perf (13/10/2026) : cet endpoint est appelé à CHAQUE visite de la page
 * d'accueil (la page la plus vue du site), et computeBrierScore() ci-dessous
 * recharge et recalcule en PHP l'historique COMPLET des matchs terminés
 * depuis le début du projet, sans aucune limite — son coût grandit avec le
 * volume total de matchs analysés, et il grandissait donc un peu plus à
 * chaque import ml-service. Mis en cache 10 minutes (cache.app, le pool par
 * défaut de Symfony — fichiers locaux, persiste entre deploys) : ces chiffres
 * sont des stats globales qui n'ont aucune raison d'être recalculées à la
 * milliseconde près pour chaque visiteur. Les valeurs renvoyées sont
 * strictement les mêmes qu'avant, juste recalculées moins souvent.
 */
final class HomeStatsProvider implements ProviderInterface
{
    private const CACHE_TTL_SECONDS = 600;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheInterface $cache,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): HomeStatsSummary
    {
        // Clé de cache passée en v2 (05/11/2026, ajout de $recentWinMatchIds) :
        // évite de servir jusqu'à 10 minutes un payload v1 en cache qui
        // n'aurait pas ce champ juste après le déploiement de cette
        // fonctionnalité.
        // Clé passée en v3 (12/11/2026, ajout des chiffres de la semaine).
        return $this->cache->get('home_stats_summary_v3', function (ItemInterface $item): HomeStatsSummary {
            $item->expiresAfter(self::CACHE_TTL_SECONDS);

            [$successRateLast7Days, $analyzedMatchesLast7Days] = $this->computeLast7DaysStats();

            return new HomeStatsSummary(
                successRateLast90Days: $this->computeSuccessRateLast90Days(),
                analyzedMatchesCount: $this->countAnalyzedMatches(),
                averageValueEdgePercent: $this->computeAverageValueEdgePercent(),
                brierScore: $this->computeBrierScore(),
                yearsOfHistory: $this->computeYearsOfHistory(),
                recentWinMatchIds: $this->computeRecentWinMatchIds(),
                successRateLast7Days: $successRateLast7Days,
                analyzedMatchesLast7Days: $analyzedMatchesLast7Days,
            );
        });
    }

    private function computeSuccessRateLast90Days(): ?float
    {
        $cutoff = (new \DateTimeImmutable('today'))->modify('-89 days');

        /** @var TennisMatch[] $finishedMatches */
        $finishedMatches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('prediction')
            ->join('m.prediction', 'prediction')
            ->andWhere('m.status = :finished')
            ->andWhere('m.winner IS NOT NULL')
            ->andWhere('m.scheduledAt >= :cutoff')
            ->setParameter('finished', MatchStatus::FINISHED)
            ->setParameter('cutoff', $cutoff, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $total = count($finishedMatches);
        if (0 === $total) {
            return null;
        }

        $correct = 0;
        foreach ($finishedMatches as $match) {
            if ($match->getPrediction()?->getFavoritePlayer() === $match->getWinner()) {
                ++$correct;
            }
        }

        return round(($correct / $total) * 100, 1);
    }

    /**
     * Taux de réussite et nombre de matchs analysés de la SEMAINE : matchs
     * réellement terminés (avec vainqueur) et ayant une analyse, sur les 7
     * derniers jours glissants (aujourd'hui + 6 jours précédents, comme
     * computeRecentWinMatchIds()). Même base de calcul pour les deux chiffres,
     * pour que « X % sur N matchs » soit cohérent.
     *
     * @return array{0: ?float, 1: int}
     */
    private function computeLast7DaysStats(): array
    {
        $cutoff = (new \DateTimeImmutable('today'))->modify('-6 days');

        /** @var TennisMatch[] $finishedMatches */
        $finishedMatches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('prediction')
            ->join('m.prediction', 'prediction')
            ->andWhere('m.status = :finished')
            ->andWhere('m.winner IS NOT NULL')
            ->andWhere('m.scheduledAt >= :cutoff')
            ->setParameter('finished', MatchStatus::FINISHED)
            ->setParameter('cutoff', $cutoff, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $total = count($finishedMatches);
        if (0 === $total) {
            return [null, 0];
        }

        $correct = 0;
        foreach ($finishedMatches as $match) {
            if ($match->getPrediction()?->getFavoritePlayer() === $match->getWinner()) {
                ++$correct;
            }
        }

        return [round(($correct / $total) * 100, 1), $total];
    }

    private function countAnalyzedMatches(): int
    {
        return (int) $this->entityManager
            ->createQuery('SELECT COUNT(p) FROM '.Prediction::class.' p')
            ->getSingleScalarResult();
    }

    /**
     * TOUJOURS null pour l'instant : Prediction::$valueEdge n'est encore
     * jamais renseigné par ml-service (voir le docstring de HomeStatsSummary).
     * Écrit comme une vraie requête plutôt qu'un `return null;` codé en dur,
     * pour que ce chiffre s'affiche automatiquement le jour où une source de
     * cotes de marché sera intégrée côté ml-service, sans toucher à ce fichier.
     */
    private function computeAverageValueEdgePercent(): ?float
    {
        $result = $this->entityManager
            ->getRepository(Prediction::class)
            ->createQueryBuilder('p')
            ->select('AVG(p.valueEdge) as avgEdge, COUNT(p.valueEdge) as sampleSize')
            ->andWhere('p.valueEdge IS NOT NULL')
            ->getQuery()
            ->getOneOrNullResult();

        if (null === $result || 0 === (int) $result['sampleSize']) {
            return null;
        }

        // Prediction::$valueEdge est stocké en fraction (0.041 = +4,1 %).
        return round(((float) $result['avgEdge']) * 100, 1);
    }

    private function computeBrierScore(): ?float
    {
        /** @var TennisMatch[] $finishedMatches */
        $finishedMatches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('prediction')
            ->join('m.prediction', 'prediction')
            ->andWhere('m.status = :finished')
            ->andWhere('m.winner IS NOT NULL')
            ->setParameter('finished', MatchStatus::FINISHED)
            ->getQuery()
            ->getResult();

        $total = count($finishedMatches);
        if (0 === $total) {
            return null;
        }

        // Brier score classique (binaire) : moyenne de (probabilité annoncée
        // pour le favori - résultat réel [1 si le favori a gagné, 0 sinon])².
        // Plus bas = modèle mieux calibré (0 = parfait, 1 = toujours faux).
        $sumSquaredError = 0.0;
        foreach ($finishedMatches as $match) {
            $prediction = $match->getPrediction();
            $outcome = $prediction?->getFavoritePlayer() === $match->getWinner() ? 1.0 : 0.0;
            $sumSquaredError += ($prediction->getProbabilityFavorite() - $outcome) ** 2;
        }

        return round($sumSquaredError / $total, 2);
    }

    /**
     * Nombre d'années couvertes par l'historique réel de matchs en base
     * (du plus ancien au plus récent scheduledAt), pas une constante codée
     * en dur — reflète ce qui a vraiment été importé, quelle que soit la
     * profondeur d'historique choisie côté ml-service.
     */
    private function computeYearsOfHistory(): ?float
    {
        $bounds = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->select('MIN(m.scheduledAt) as earliest, MAX(m.scheduledAt) as latest')
            ->getQuery()
            ->getOneOrNullResult();

        if (null === $bounds || null === $bounds['earliest'] || null === $bounds['latest']) {
            return null;
        }

        $earliest = new \DateTimeImmutable($bounds['earliest']);
        $latest = new \DateTimeImmutable($bounds['latest']);
        $days = $latest->diff($earliest)->days;

        return round($days / 365.25, 1);
    }

    /**
     * "Victoires de la semaine" du hero (05/11/2026, demande explicite, puis
     * corrigée deux fois : "pas de nouveau design, les vraies cartes comme
     * dans les matchs terminés", puis "précise que c'est 3 victoires parmi
     * plein d'autres, les 3 MEILLEURES de la semaine, pas les 3 seules"
     * [06/11/2026]) : jusqu'à 3 ids de matchs RÉELLEMENT terminés des 7
     * derniers jours glissants où le pronostic était RÉELLEMENT correct
     * (favori du modèle = vainqueur réel) — même logique de "correct" que
     * computeSuccessRateLast90Days() ci-dessus.
     * "Meilleures" = triées par Prediction::$probabilityFavorite décroissant
     * (la probabilité que le modèle avait donnée à CE favori, qui s'est
     * avéré être le vainqueur) : parmi les pronostics corrects de la
     * semaine, ce sont ceux où le modèle était le plus confiant ET avait
     * raison, pas simplement les 3 plus récents comme avant cette demande.
     * Renvoie uniquement des ids : le frontend recharge chaque match via GET
     * /api/tennis_matches/{id} (déjà public) et réutilise MatchCard.vue tel
     * quel plutôt qu'un nouveau composant — la sérialisation normale de
     * TennisMatch masque déjà confidenceLevel/probabilityFavorite pour un
     * visiteur non abonné, donc rien à refaire ici pour ne pas fuiter de
     * donnée réservée (le TRI se fait ici côté serveur sur la valeur brute,
     * jamais renvoyée telle quelle).
     * `setMaxResults(500)` avant le filtre + tri : large marge pour ne
     * jamais rater un pronostic correct de la semaine à cause de l'ordre de
     * la requête (contrairement à l'ancien `setMaxResults(20)` couplé à un
     * tri par date, qui suffisait tant qu'on gardait juste "les plus
     * récents" mais aurait pu exclure par erreur un meilleur pronostic plus
     * ancien dans la semaine une fois le tri par confiance introduit) — un
     * volume de matchs sur 7 jours glissants reste de toute façon largement
     * sous cette limite, voir le docstring de classe plus haut sur le coût
     * de computeBrierScore() qui lui n'a AUCUNE limite (différence
     * volontaire : celui-ci recharge tout l'historique, pas seulement 7
     * jours). Rafraîchi automatiquement chaque semaine par construction
     * (fenêtre glissante sur scheduledAt, recalculée à chaque expiration du
     * cache 10 minutes ci-dessus) — pas besoin d'une tâche planifiée
     * séparée.
     */
    private function computeRecentWinMatchIds(): array
    {
        $cutoff = (new \DateTimeImmutable('today'))->modify('-6 days');

        /** @var TennisMatch[] $finishedMatches */
        $finishedMatches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('prediction')
            ->join('m.prediction', 'prediction')
            ->andWhere('m.status = :finished')
            ->andWhere('m.winner IS NOT NULL')
            ->andWhere('m.scheduledAt >= :cutoff')
            ->setParameter('finished', MatchStatus::FINISHED)
            ->setParameter('cutoff', $cutoff, Types::DATETIME_IMMUTABLE)
            ->setMaxResults(500)
            ->getQuery()
            ->getResult();

        $correctMatches = array_values(array_filter(
            $finishedMatches,
            static fn (TennisMatch $match): bool => $match->getPrediction()?->getFavoritePlayer() === $match->getWinner(),
        ));

        usort(
            $correctMatches,
            static fn (TennisMatch $a, TennisMatch $b): int => $b->getPrediction()->getProbabilityFavorite() <=> $a->getPrediction()->getProbabilityFavorite(),
        );

        return array_map(
            static fn (TennisMatch $match): int => $match->getId(),
            array_slice($correctMatches, 0, 3),
        );
    }
}

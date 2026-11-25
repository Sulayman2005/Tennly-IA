<?php

declare(strict_types=1);

namespace App\Seo;

use App\Entity\Enum\MatchStatus;
use App\Entity\Player;
use App\Entity\SeoPage;
use App\Entity\TennisMatch;
use App\Entity\TournamentCalendarEvent;
use App\Repository\PlayerRepository;
use App\Repository\SeoPageRepository;
use App\Repository\TennisMatchRepository;
use App\Repository\TournamentCalendarEventRepository;

/**
 * Choisit les sujets du jour parmi les VRAIES données en base :
 *  1. matchs à venir (avant-match : profil des deux joueurs, confrontations) ;
 *  2. tournois en cours ou qui commencent ;
 *  3. joueurs classés qui n'ont pas encore de page.
 *
 * Seules des données publiques entrent dans les faits : jamais le favori ni
 * la probabilité du modèle, réservés aux abonnés depuis le 02/09/2026 (voir
 * TennisMatch::$prediction). La page renvoie vers la fiche match pour ça.
 *
 * Un sujet déjà traité (publié OU rejeté) n'est jamais repris.
 */
final class SeoTopicPlanner
{
    private const MATCH_HORIZON_DAYS = 4;
    private const MATCH_SHARE = 8;
    private const TOURNAMENT_SHARE = 2;
    private const RECENT_RESULTS = 5;
    /** Un joueur avec moins de résultats connus donnerait une page trop maigre. */
    private const MIN_PLAYER_RESULTS = 3;

    public function __construct(
        private readonly TennisMatchRepository $matches,
        private readonly PlayerRepository $players,
        private readonly TournamentCalendarEventRepository $tournaments,
        private readonly SeoPageRepository $seoPages,
        private readonly string $siteUrl = 'https://tennly.fr',
    ) {
    }

    /**
     * @return list<SeoTopic>
     */
    public function plan(int $limit, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $known = $this->seoPages->findKnownSubjectKeys();
        $usedSlugs = $this->seoPages->findKnownSlugs();

        $matchTopics = $this->matchTopics($now, $known, $limit);
        $tournamentTopics = $this->tournamentTopics($now, $known, $limit);
        $playerTopics = $this->playerTopics($known, $limit);

        // Quotas d'abord, puis on complète avec ce qui reste dans n'importe
        // quelle catégorie pour atteindre $limit quand une source est vide.
        $ordered = array_merge(
            array_slice($matchTopics, 0, self::MATCH_SHARE),
            array_slice($tournamentTopics, 0, self::TOURNAMENT_SHARE),
            $playerTopics,
            array_slice($matchTopics, self::MATCH_SHARE),
            array_slice($tournamentTopics, self::TOURNAMENT_SHARE),
        );

        $selected = [];
        foreach ($ordered as $topic) {
            if (count($selected) >= $limit) {
                break;
            }
            if (isset($usedSlugs[$topic->slug]) || isset($selected[$topic->subjectKey])) {
                continue;
            }
            $usedSlugs[$topic->slug] = true;
            $selected[$topic->subjectKey] = $topic;
        }

        return array_values($selected);
    }

    /** @return list<SeoTopic> */
    private function matchTopics(\DateTimeImmutable $now, array $known, int $limit): array
    {
        /** @var list<TennisMatch> $upcoming */
        $upcoming = $this->matches->createQueryBuilder('m')
            ->andWhere('m.status = :status')
            ->andWhere('m.scheduledAt BETWEEN :from AND :to')
            ->setParameter('status', MatchStatus::SCHEDULED)
            ->setParameter('from', $now)
            ->setParameter('to', $now->modify(sprintf('+%d days', self::MATCH_HORIZON_DAYS)))
            ->orderBy('m.scheduledAt', 'ASC')
            ->setMaxResults($limit * 4)
            ->getQuery()
            ->getResult();

        $topics = [];
        foreach ($upcoming as $match) {
            $key = 'match:'.$match->getId();
            if (isset($known[$key])) {
                continue;
            }
            $topics[] = $this->buildMatchTopic($match, $key);
        }

        return $topics;
    }

    private function buildMatchTopic(TennisMatch $match, string $key): SeoTopic
    {
        $a = $match->getPlayerA();
        $b = $match->getPlayerB();
        $surface = FrenchFormat::surface($match->getSurface());

        $facts = [
            'match' => [
                'tournoi' => $match->getTournamentName(),
                'tour' => $match->getRound(),
                'surface' => $surface,
                'date' => FrenchFormat::date($match->getScheduledAt()),
                'circuit' => strtoupper($a->getTour()),
            ],
            'joueur_1' => $this->playerFacts($a),
            'joueur_2' => $this->playerFacts($b),
            'confrontations_connues' => $this->headToHead($a, $b),
            'probabilites_du_modele' => 'réservées aux abonnés : ne pas les citer, renvoyer vers la fiche match',
        ];

        return new SeoTopic(
            SeoPage::TYPE_MATCH,
            $key,
            FrenchFormat::slug($a->getFullName(), $b->getFullName(), $match->getTournamentName(), $match->getRound(), $match->getScheduledAt()->format('Y')),
            sprintf('Avant-match %s – %s (%s, %s, %s).', $a->getFullName(), $b->getFullName(), $match->getTournamentName(), $match->getRound(), $surface),
            $facts,
            [
                ['label' => 'Voir les chances de victoire calculées par Tennly', 'url' => $this->siteUrl.'/matchs/'.$match->getId()],
                ['label' => 'Profil de '.$a->getFullName(), 'url' => $this->siteUrl.'/joueurs/'.$a->getId()],
                ['label' => 'Profil de '.$b->getFullName(), 'url' => $this->siteUrl.'/joueurs/'.$b->getId()],
            ],
        );
    }

    /** @return list<SeoTopic> */
    private function tournamentTopics(\DateTimeImmutable $now, array $known, int $limit): array
    {
        /** @var list<TournamentCalendarEvent> $events */
        $events = $this->tournaments->createQueryBuilder('t')
            ->andWhere('t.startDate <= :soon')
            ->andWhere('t.endDate >= :today')
            ->setParameter('soon', $now->modify('+3 days'))
            ->setParameter('today', $now->setTime(0, 0))
            ->orderBy('t.startDate', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $topics = [];
        foreach ($events as $event) {
            $key = 'tournament:'.$event->getSlug();
            if (isset($known[$key])) {
                continue;
            }
            $matches = $this->tournamentMatches($event);
            if ([] === $matches) {
                continue; // aucune donnée réelle à raconter : pas de page creuse
            }
            $topics[] = new SeoTopic(
                SeoPage::TYPE_TOURNAMENT,
                $key,
                FrenchFormat::slug($event->getName(), (string) $event->getSeasonYear()),
                sprintf('Guide du tournoi %s %d (%s).', $event->getName(), $event->getSeasonYear(), $event->getPlace()),
                [
                    'tournoi' => [
                        'nom' => $event->getName(),
                        'saison' => $event->getSeasonYear(),
                        'lieu' => $event->getPlace(),
                        'surface' => FrenchFormat::surface($event->getSurface()),
                        'categorie' => str_replace('_', ' ', $event->getCategory()),
                        'debut' => FrenchFormat::date($event->getStartDate()),
                        'fin' => FrenchFormat::date($event->getEndDate()),
                    ],
                    'matchs_suivis_par_tennly' => $matches,
                ],
                [
                    ['label' => 'Tous les matchs analysés par Tennly', 'url' => $this->siteUrl.'/matchs'],
                    ['label' => 'Page du tournoi', 'url' => $this->siteUrl.'/tournois/'.rawurlencode($event->getName())],
                ],
            );
        }

        return $topics;
    }

    /** @return list<array<string, string>> */
    private function tournamentMatches(TournamentCalendarEvent $event): array
    {
        /** @var list<TennisMatch> $rows */
        $rows = $this->matches->createQueryBuilder('m')
            ->andWhere('m.tournamentName LIKE :name')
            ->andWhere('m.scheduledAt BETWEEN :from AND :to')
            ->setParameter('name', '%'.addcslashes($event->getName(), '%_').'%')
            ->setParameter('from', $event->getStartDate()->setTime(0, 0))
            ->setParameter('to', $event->getEndDate()->setTime(23, 59, 59))
            ->orderBy('m.scheduledAt', 'DESC')
            ->setMaxResults(12)
            ->getQuery()
            ->getResult();

        return array_map(static fn (TennisMatch $m) => array_filter([
            'joueurs' => $m->getPlayerA()->getFullName().' – '.$m->getPlayerB()->getFullName(),
            'tour' => $m->getRound(),
            'date' => FrenchFormat::date($m->getScheduledAt()),
            'vainqueur' => $m->getWinner()?->getFullName(),
            'score' => $m->getScoreText(),
        ], static fn ($v) => null !== $v && '' !== $v), $rows);
    }

    /** @return list<SeoTopic> */
    private function playerTopics(array $known, int $limit): array
    {
        /** @var list<Player> $ranked */
        $ranked = $this->players->createQueryBuilder('p')
            ->andWhere('p.atpWtaRank IS NOT NULL')
            ->orderBy('p.atpWtaRank', 'ASC')
            ->setMaxResults(400)
            ->getQuery()
            ->getResult();

        $topics = [];
        foreach ($ranked as $player) {
            if (count($topics) >= $limit) {
                break;
            }
            $key = 'player:'.$player->getId();
            if (isset($known[$key])) {
                continue;
            }
            $facts = $this->playerFacts($player);
            if (count($facts['derniers_resultats']) < self::MIN_PLAYER_RESULTS) {
                continue;
            }
            $topics[] = new SeoTopic(
                SeoPage::TYPE_PLAYER,
                $key,
                FrenchFormat::slug($player->getFullName(), 'elo', 'surface', 'forme'),
                sprintf('Fiche %s : niveau par surface (Elo), classement et derniers résultats.', FrenchFormat::of($player->getFullName())),
                ['joueur' => $facts],
                [
                    ['label' => 'Profil complet '.FrenchFormat::of($player->getFullName()), 'url' => $this->siteUrl.'/joueurs/'.$player->getId()],
                    ['label' => 'Ses prochains matchs analysés', 'url' => $this->siteUrl.'/matchs'],
                ],
            );
        }

        return $topics;
    }

    /** @return array<string, mixed> */
    private function playerFacts(Player $player): array
    {
        return array_filter([
            'nom' => $player->getFullName(),
            'circuit' => strtoupper($player->getTour()),
            'pays' => $player->getCountryCode(),
            'classement' => $player->getAtpWtaRank(),
            'main' => FrenchFormat::hand($player->getDominantHand()),
            'date_de_naissance' => $player->getBirthDate() ? FrenchFormat::date($player->getBirthDate()) : null,
            'elo_global' => (int) round($player->getEloOverall()),
            'elo_dur' => (int) round($player->getEloHard()),
            'elo_terre_battue' => (int) round($player->getEloClay()),
            'elo_gazon' => (int) round($player->getEloGrass()),
            'derniers_resultats' => $this->recentResults($player),
        ], static fn ($v) => null !== $v);
    }

    /** @return list<array<string, string>> */
    private function recentResults(Player $player): array
    {
        /** @var list<TennisMatch> $rows */
        $rows = $this->matches->createQueryBuilder('m')
            ->andWhere('m.playerA = :p OR m.playerB = :p')
            ->andWhere('m.status = :finished')
            ->andWhere('m.winner IS NOT NULL')
            ->setParameter('p', $player)
            ->setParameter('finished', MatchStatus::FINISHED)
            ->orderBy('m.scheduledAt', 'DESC')
            ->setMaxResults(self::RECENT_RESULTS)
            ->getQuery()
            ->getResult();

        return array_map(static function (TennisMatch $m) use ($player): array {
            $opponent = $m->getPlayerA()->getId() === $player->getId() ? $m->getPlayerB() : $m->getPlayerA();

            return array_filter([
                'adversaire' => $opponent->getFullName(),
                'resultat' => $m->getWinner()?->getId() === $player->getId() ? 'victoire' : 'défaite',
                'score' => $m->getScoreText(),
                'tournoi' => $m->getTournamentName(),
                'surface' => FrenchFormat::surface($m->getSurface()),
                'date' => FrenchFormat::date($m->getScheduledAt()),
            ], static fn ($v) => null !== $v && '' !== $v);
        }, $rows);
    }

    /** @return list<array<string, string>> */
    private function headToHead(Player $a, Player $b): array
    {
        /** @var list<TennisMatch> $rows */
        $rows = $this->matches->createQueryBuilder('m')
            ->andWhere('(m.playerA = :a AND m.playerB = :b) OR (m.playerA = :b AND m.playerB = :a)')
            ->andWhere('m.winner IS NOT NULL')
            ->setParameter('a', $a)
            ->setParameter('b', $b)
            ->orderBy('m.scheduledAt', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();

        return array_map(static fn (TennisMatch $m) => array_filter([
            'vainqueur' => $m->getWinner()?->getFullName(),
            'score' => $m->getScoreText(),
            'tournoi' => $m->getTournamentName(),
            'surface' => FrenchFormat::surface($m->getSurface()),
            'date' => FrenchFormat::date($m->getScheduledAt()),
        ], static fn ($v) => null !== $v && '' !== $v), $rows);
    }
}

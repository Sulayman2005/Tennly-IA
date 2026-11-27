<?php

namespace App\Controller;

use App\Entity\Player;
use App\Entity\TennisMatch;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * GET /api/players/{id}/matches — historique + calendrier d'un joueur donné
 * (fiche joueur, demande CEO du 05/10/2026 relayée par Meshach : "Carrière,
 * cup tournois" sur la fiche joueur + liste cliquable des joueurs).
 *
 * Volontairement PUBLIC (pas de #[IsGranted], contrairement à
 * PlayerCareerStatsController/PlayerSnapshotController/PlayerHeadToHeadController) :
 * la liste des matchs d'un joueur est la même donnée que celle déjà
 * librement consultable sur /matchs (GET /api/tennis_matches, groupe
 * 'match:read') — rien de premium n'est exposé ici, juste filtré par joueur
 * plutôt que par date. Le pronostic détaillé de chaque match reste, lui,
 * couvert par la sécurité de Prediction::class.
 *
 * Construit à la main (plutôt que via le serializer API Platform + Groups)
 * pour garder un contrôle simple du format de sortie, sur le même principe
 * que PlayerHeadToHeadController ci-dessus.
 */
#[Route('/api/players/{id}/matches', name: 'player_matches', methods: ['GET'])]
final class PlayerMatchesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(int $id): JsonResponse
    {
        $player = $this->entityManager->getRepository(Player::class)->find($id);
        if (null === $player) {
            return $this->json(['detail' => 'Joueur introuvable.'], Response::HTTP_NOT_FOUND);
        }

        /** @var TennisMatch[] $matches */
        $matches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('playerA', 'playerB', 'winner')
            ->join('m.playerA', 'playerA')
            ->join('m.playerB', 'playerB')
            ->leftJoin('m.winner', 'winner')
            ->andWhere('m.playerA = :player OR m.playerB = :player')
            ->setParameter('player', $player)
            ->orderBy('m.scheduledAt', 'DESC')
            ->setMaxResults(25)
            ->getQuery()
            ->getResult();

        $playerPov = static function (TennisMatch $match) use ($player): array {
            $opponent = $match->getPlayerA()->getId() === $player->getId() ? $match->getPlayerB() : $match->getPlayerA();
            $winner = $match->getWinner();

            return [
                'id' => $match->getId(),
                'tournamentName' => $match->getTournamentName(),
                'round' => $match->getRound(),
                'surface' => $match->getSurface()->value,
                'scheduledAt' => $match->getScheduledAt()->format(\DATE_ATOM),
                'status' => $match->getStatus()->value,
                'scoreText' => $match->getScoreText(),
                'opponent' => [
                    'id' => $opponent->getId(),
                    'fullName' => $opponent->getFullName(),
                    'countryCode' => $opponent->getCountryCode(),
                    'photoUrl' => $opponent->getPhotoUrl(),
                ],
                // null tant que le match n'est pas terminé (MatchStatus::SCHEDULED/LIVE)
                // — jamais déduit, voir la même convention sur TennisMatch::$winner.
                'won' => $winner === null ? null : $winner->getId() === $player->getId(),
            ];
        };

        return $this->json([
            'playerId' => $player->getId(),
            'matches' => array_map($playerPov, $matches),
        ]);
    }
}

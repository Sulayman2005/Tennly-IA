<?php

namespace App\Controller;

use App\Repository\TennisMatchRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * GET /api/free-sample-match — public, AUCUNE authentification requise
 * (contrairement à SetFreeSampleMatchController/ClearFreeSampleMatchController,
 * réservés à l'admin).
 *
 * Essai gratuit (28/10/2026) : utilisé par la page d'accueil
 * (HomeView.vue, bandeau final) pour construire un lien direct vers le
 * match désigné, sans passer par la liste publique des matchs
 * (MatchesView.vue) — celle-ci filtre par date/statut (à venir / terminé),
 * et un match gratuit resterait invisible si son statut n'est pas à jour
 * dans ces filtres. Un lien direct garantit que le bouton "essai gratuit"
 * fonctionne quel que soit l'état du match dans la liste.
 *
 * Renvoie 404 (silencieux côté frontend) si aucun match n'est désigné —
 * état normal tant qu'un admin n'a rien activé.
 */
#[Route('/api/free-sample-match', name: 'get_free_sample_match', methods: ['GET'])]
final class GetFreeSampleMatchController extends AbstractController
{
    public function __construct(
        private readonly TennisMatchRepository $tennisMatchRepository,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $match = $this->tennisMatchRepository->findOneBy(['freeSample' => true]);
        if (null === $match) {
            return $this->json(['detail' => "Aucun match d'essai gratuit désigné."], Response::HTTP_NOT_FOUND);
        }

        return $this->json([
            'id' => $match->getId(),
            'tournamentName' => $match->getTournamentName(),
            'round' => $match->getRound(),
            'playerA' => $match->getPlayerA()->getFullName(),
            'playerB' => $match->getPlayerB()->getFullName(),
        ]);
    }
}

<?php

namespace App\Controller;

use App\Repository\TennisMatchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/admin/matches/{id}/set-free-sample — back-office, page "Modèle
 * IA" (AdminMatchAnalysisView.vue).
 *
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026,
 * décision produit) : jusqu'ici ce drapeau désignait LE SEUL match
 * accessible à tout visiteur (et on retirait systématiquement celui du
 * match précédent dans la même transaction). Désormais il marque CE match
 * comme éligible au tirage au sort (voir GetFreeSampleMatchController) —
 * plusieurs matchs peuvent l'être en même temps, un admin construit ainsi
 * le "pool" dans lequel chaque visiteur se voit assigner un match au hasard,
 * une seule fois. Idempotent : rappeler cette route sur un match déjà
 * éligible ne fait rien de plus.
 */
#[Route('/api/admin/matches/{id}/set-free-sample', name: 'admin_set_free_sample_match', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
final class SetFreeSampleMatchController extends AbstractController
{
    public function __construct(
        private readonly TennisMatchRepository $tennisMatchRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(int $id): JsonResponse
    {
        $match = $this->tennisMatchRepository->find($id);
        if (null === $match) {
            return $this->json(['detail' => 'Match introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $match->setFreeSample(true);
        $this->entityManager->flush();

        return $this->json([
            'id' => $match->getId(),
            'freeSample' => true,
        ]);
    }
}

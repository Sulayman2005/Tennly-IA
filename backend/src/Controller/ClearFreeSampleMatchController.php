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
 * POST /api/admin/matches/{id}/clear-free-sample — back-office, page
 * "Modèle IA" (AdminMatchAnalysisView.vue).
 *
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
 * jusqu'ici cette route désactivait GLOBALEMENT l'essai gratuit, sans id
 * (un seul match pouvait être désigné à la fois). Désormais chaque match du
 * pool se retire individuellement — voir SetFreeSampleMatchController, le
 * pendant "activation". Les visiteurs déjà assignés à ce match
 * (FreeTrialAssignment) gardent leur accès : on ne retire jamais un essai
 * déjà obtenu, seul le tirage pour les PROCHAINS visiteurs change (voir
 * FreeTrialVoter, qui ne relit jamais ce booléen — seulement l'assignation
 * déjà enregistrée).
 */
#[Route('/api/admin/matches/{id}/clear-free-sample', name: 'admin_clear_free_sample_match', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
final class ClearFreeSampleMatchController extends AbstractController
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

        $match->setFreeSample(false);
        $this->entityManager->flush();

        return $this->json([
            'id' => $match->getId(),
            'freeSample' => false,
        ]);
    }
}

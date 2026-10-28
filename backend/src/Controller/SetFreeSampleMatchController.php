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
 * Essai gratuit (28/10/2026, décision produit) : désigne CE match comme le
 * match dont l'analyse complète reste accessible à tout visiteur, abonné ou
 * non (voir Prediction::class, sécurité de son opération Get). Un seul match
 * à la fois dans toute l'application — jamais un tirage différent par
 * visiteur, l'essai doit être comparable d'une personne à l'autre — donc on
 * retire systématiquement le drapeau de l'éventuel match qui le portait
 * avant, dans la même transaction que la pose du nouveau. Idempotent :
 * rappeler cette route sur le match déjà désigné ne fait rien de plus.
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

        $previous = $this->tennisMatchRepository->findOneBy(['isFreeSample' => true]);
        if (null !== $previous && $previous->getId() !== $match->getId()) {
            $previous->setIsFreeSample(false);
        }

        $match->setIsFreeSample(true);
        $this->entityManager->flush();

        return $this->json([
            'id' => $match->getId(),
            'isFreeSample' => true,
            'previousFreeSampleMatchId' => $previous?->getId(),
        ]);
    }
}

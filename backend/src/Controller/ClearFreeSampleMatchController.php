<?php

namespace App\Controller;

use App\Repository\TennisMatchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/admin/matches/clear-free-sample — back-office, page "Modèle IA"
 * (AdminMatchAnalysisView.vue) : désactive complètement l'essai gratuit
 * (aucun match n'est plus accessible sans abonnement), sans avoir besoin de
 * désigner un autre match à la place — voir SetFreeSampleMatchController,
 * le pendant "activation", pour le contexte.
 */
#[Route('/api/admin/matches/clear-free-sample', name: 'admin_clear_free_sample_match', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
final class ClearFreeSampleMatchController extends AbstractController
{
    public function __construct(
        private readonly TennisMatchRepository $tennisMatchRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $previous = $this->tennisMatchRepository->findOneBy(['isFreeSample' => true]);
        if (null !== $previous) {
            $previous->setIsFreeSample(false);
            $this->entityManager->flush();
        }

        return $this->json(['previousFreeSampleMatchId' => $previous?->getId()]);
    }
}

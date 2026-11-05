<?php

namespace App\Controller;

use App\Entity\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/admin/reviews/{id}/reject — back-office, page "Avis"
 * (AdminReviewsView.vue). L'avis reste en base (statut REJECTED, pour
 * garder une trace) mais ne sort jamais sur GET /api/reviews pour un
 * non-admin (voir PublishedReviewExtension) — ni sur la page d'accueil.
 * Un avis déjà approuvé peut aussi être rejeté a posteriori (retrait d'un
 * avis publié par erreur, signalement, etc.) — pas de garde idempotence
 * ici contrairement à ApproveReviewController, un rejet peut toujours
 * s'appliquer quel que soit le statut courant.
 */
#[Route('/api/admin/reviews/{id}/reject', name: 'admin_reject_review', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
final class RejectReviewController extends AbstractController
{
    public function __construct(
        private readonly ReviewRepository $reviewRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(int $id): JsonResponse
    {
        $review = $this->reviewRepository->find($id);
        if (null === $review) {
            return $this->json(['detail' => 'Avis introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $review->setStatus(ReviewStatus::REJECTED);
        $this->entityManager->flush();

        return $this->json(['id' => $review->getId(), 'status' => $review->getStatus()->value]);
    }
}

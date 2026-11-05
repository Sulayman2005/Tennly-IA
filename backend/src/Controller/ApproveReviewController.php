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
 * POST /api/admin/reviews/{id}/approve — back-office, page "Avis"
 * (AdminReviewsView.vue). Rend l'avis visible publiquement sur la page
 * d'accueil (voir PublishedReviewExtension, qui filtre GET /api/reviews
 * aux avis APPROVED pour tout le monde sauf ROLE_ADMIN). Idempotent :
 * rappeler cette route sur un avis déjà approuvé ne fait rien de plus,
 * même convention que SetFreeSampleMatchController.
 */
#[Route('/api/admin/reviews/{id}/approve', name: 'admin_approve_review', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
final class ApproveReviewController extends AbstractController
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

        $review->setStatus(ReviewStatus::APPROVED);
        $this->entityManager->flush();

        return $this->json(['id' => $review->getId(), 'status' => $review->getStatus()->value]);
    }
}

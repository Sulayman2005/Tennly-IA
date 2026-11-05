<?php

namespace App\Controller;

use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * DELETE /api/admin/reviews/{id} — back-office, page "Avis"
 * (AdminReviewsView.vue). Suppression définitive (contrairement au rejet,
 * voir RejectReviewController, qui garde une trace) : réservé aux avis
 * clairement indésirables (spam, contenu problématique) qu'on ne veut même
 * pas garder en base.
 */
#[Route('/api/admin/reviews/{id}', name: 'admin_delete_review', methods: ['DELETE'])]
#[IsGranted('ROLE_ADMIN')]
final class DeleteReviewController extends AbstractController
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

        $this->entityManager->remove($review);
        $this->entityManager->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}

<?php

namespace App\Controller;

use App\Repository\SubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/account/cancel-subscription — page "Mon compte" (AccountView.vue).
 *
 * Résilie "à la fin de la période en cours" : l'abonné garde l'accès jusqu'à
 * `currentPeriodEnd`. Aucun prestataire de paiement branché depuis le retrait
 * de Whop (27/11/2026) : l'état est enregistré uniquement en base.
 */
#[Route('/api/account/cancel-subscription', name: 'account_cancel_subscription', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class CancelSubscriptionController extends AbstractController
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $user = $this->getUser();
        \assert($user instanceof \App\Entity\User);

        $subscription = $this->subscriptionRepository->findActiveForUser($user);

        if (null === $subscription) {
            return $this->json(['detail' => 'Aucun abonnement actif à résilier.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($subscription->isCancelAtPeriodEnd()) {
            return $this->json(['detail' => 'Cet abonnement est déjà en cours de résiliation.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Whop retiré le 27/11/2026 : plus de prestataire à prévenir, la
        // résiliation en fin de période est enregistrée localement.
        $subscription->setCancelAtPeriodEnd(true);
        $this->entityManager->flush();

        return $this->json([
            'cancelAtPeriodEnd' => true,
            'currentPeriodEnd' => $subscription->getCurrentPeriodEnd()?->format(DATE_ATOM),
        ]);
    }
}

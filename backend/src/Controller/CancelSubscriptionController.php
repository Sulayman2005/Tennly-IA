<?php

namespace App\Controller;

use App\Repository\SubscriptionRepository;
use App\Service\WhopCheckoutService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/account/cancel-subscription — page "Mon compte" (AccountView.vue).
 *
 * Résilie "à la fin de la période en cours" : l'abonné a déjà payé cette
 * période, il garde donc l'accès jusqu'à son terme (`currentPeriodEnd`) au
 * lieu d'être coupé immédiatement — voir
 * WhopCheckoutService::cancelSubscriptionAtPeriodEnd(). Le statut local ne
 * passe à CANCELED que plus tard, quand Whop confirme via le webhook
 * `membership.deactivated` que la période s'est réellement terminée (voir
 * WhopWebhookController) : on ne fait jamais confiance à cette seule requête
 * pour décider que l'abonnement est terminé.
 */
#[Route('/api/account/cancel-subscription', name: 'account_cancel_subscription', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class CancelSubscriptionController extends AbstractController
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly WhopCheckoutService $whopCheckoutService,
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

        $whopMembershipId = $subscription->getWhopMembershipId();
        if (null === $whopMembershipId) {
            // Ne devrait pas arriver pour un abonnement actif (créé via le
            // webhook membership.activated, qui renseigne toujours cet id) —
            // filet de sécurité pour ne jamais planter sur un appel Whop
            // avec un id manquant.
            return $this->json(['detail' => 'Abonnement invalide, contacte le support.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $this->whopCheckoutService->cancelSubscriptionAtPeriodEnd($whopMembershipId);
        } catch (\Throwable) {
            return $this->json(['detail' => 'Impossible de résilier pour le moment, réessaie plus tard.'], Response::HTTP_BAD_GATEWAY);
        }

        // Mise à jour optimiste immédiate (pour un retour instantané dans
        // l'UI) : le webhook membership.cancel_at_period_end_changed
        // confirmera/resynchronisera de toute façon cet état juste après,
        // voir WhopWebhookController.
        $subscription->setCancelAtPeriodEnd(true);
        $this->entityManager->flush();

        return $this->json([
            'cancelAtPeriodEnd' => true,
            'currentPeriodEnd' => $subscription->getCurrentPeriodEnd()?->format(DATE_ATOM),
        ]);
    }
}

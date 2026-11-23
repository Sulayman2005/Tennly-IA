<?php

namespace App\Controller;

use App\Entity\Enum\SubscriptionStatus;
use App\Entity\Subscription;
use App\Repository\PlanRepository;
use App\Repository\SubscriptionRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Reçoit les événements Stripe (cahier des charges section 3.6). Concrétise
 * l'abonnement (statut "active") une fois le paiement confirmé côté Stripe —
 * c'est la toute dernière étape du parcours paywall -> inscription -> paiement
 * décrit en section 3.9.
 */
final class StripeWebhookController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly PlanRepository $planRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly string $stripeWebhookSecret,
    ) {
    }

    #[Route('/api/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        // Audit sécurité (23/11/2026) : ancien circuit de paiement Stripe,
        // remplacé par Whop. Désactivé pour réduire la surface d'attaque.
        return new \Symfony\Component\HttpFoundation\JsonResponse(['detail' => 'Paiement Stripe désactivé.'], 410);

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->headers->get('Stripe-Signature'),
                $this->stripeWebhookSecret,
            );
        } catch (\Exception) {
            return new JsonResponse(['error' => 'Signature invalide'], Response::HTTP_BAD_REQUEST);
        }

        if ('checkout.session.completed' === $event->type) {
            $session = $event->data->object;
            $user = null !== $session->client_reference_id
                ? $this->userRepository->find($session->client_reference_id)
                : null;

            if (null !== $user) {
                $subscription = new Subscription();
                $subscription->setUser($user);
                // Le code de la formule voyage dans les métadonnées de la session
                // Stripe (voir StripeCheckoutService::createCheckoutSessionUrl) —
                // ce webhook ne voit que le payload de l'événement Stripe, jamais
                // la requête HTTP d'origine, donc un paramètre de requête ?plan=
                // n'existerait de toute façon jamais ici.
                $planCode = $session->metadata->plan_code ?? 'classique';
                $plan = $this->planRepository->findOneByCode($planCode);
                if (null !== $plan) {
                    $subscription->setPlan($plan);
                }
                $subscription->setStatus(SubscriptionStatus::ACTIVE);
                $subscription->setStripeCustomerId($session->customer);
                $subscription->setStripeSubscriptionId($session->subscription);

                $this->entityManager->persist($subscription);
                $this->entityManager->flush();
            }
        }

        // Suit les changements faits côté Stripe après coup (résiliation
        // demandée depuis /profil via CancelSubscriptionController — voir
        // StripeCheckoutService::cancelSubscriptionAtPeriodEnd — mais aussi un
        // renouvellement, un échec de paiement, ou une action manuelle depuis
        // le dashboard Stripe) : on ne fait jamais confiance à un état écrit
        // uniquement au moment de la demande de résiliation, seulement à ce
        // que Stripe confirme ici, server-side.
        if ('customer.subscription.updated' === $event->type) {
            $stripeSubscription = $event->data->object;
            $subscription = $this->subscriptionRepository->findOneBy(['stripeSubscriptionId' => $stripeSubscription->id]);

            if (null !== $subscription) {
                $subscription->setCancelAtPeriodEnd((bool) $stripeSubscription->cancel_at_period_end);
                if (null !== $stripeSubscription->current_period_end) {
                    $subscription->setCurrentPeriodEnd(
                        (new \DateTimeImmutable())->setTimestamp($stripeSubscription->current_period_end),
                    );
                }
                // 'incomplete_expired'/'unpaid' n'ont pas d'équivalent direct
                // dans SubscriptionStatus (cahier des charges section 3.6) :
                // on ne bascule que sur les statuts qu'on sait déjà représenter,
                // 'canceled' étant de toute façon confirmé séparément par
                // l'événement customer.subscription.deleted ci-dessous.
                $matchingStatus = match ($stripeSubscription->status) {
                    'active' => SubscriptionStatus::ACTIVE,
                    'trialing' => SubscriptionStatus::TRIALING,
                    'past_due' => SubscriptionStatus::PAST_DUE,
                    default => null,
                };
                if (null !== $matchingStatus) {
                    $subscription->setStatus($matchingStatus);
                }

                $this->entityManager->flush();
            }
        }

        // La période payée est réellement terminée côté Stripe (résiliation
        // arrivée à échéance, ou échec de paiement définitif) : c'est le seul
        // moment où l'accès doit vraiment s'arrêter, jamais au moment de la
        // simple demande de résiliation (voir CancelSubscriptionController).
        if ('customer.subscription.deleted' === $event->type) {
            $stripeSubscription = $event->data->object;
            $subscription = $this->subscriptionRepository->findOneBy(['stripeSubscriptionId' => $stripeSubscription->id]);

            if (null !== $subscription) {
                $subscription->setStatus(SubscriptionStatus::CANCELED);
                $subscription->setCanceledAt(new \DateTimeImmutable());
                $subscription->setCancelAtPeriodEnd(false);

                $this->entityManager->flush();
            }
        }

        return new JsonResponse(['received' => true]);
    }
}

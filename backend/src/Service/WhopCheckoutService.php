<?php

namespace App\Service;

use App\Entity\Plan;
use App\Entity\User;

/**
 * Encapsule la création d'une session de paiement Whop pour une formule, et
 * la résiliation "à la fin de la période" d'un abonnement — remplace
 * StripeCheckoutService (migration Stripe -> Whop, fin septembre 2026).
 *
 * Différence importante avec l'ancien parcours Stripe : le paiement exige
 * désormais d'être déjà connecté (voir CheckoutSessionController, qui impose
 * `#[IsGranted('ROLE_USER')]` à nouveau). Chaque achat Whop est rattaché à un
 * compte Whop propre à l'acheteur — impossible donc de reproduire fidèlement
 * le parcours "paiement avant inscription" mis en place le 03/09/2026 avec
 * Stripe ; décision produit prise au moment de cette migration : revenir à
 * "se connecter/s'inscrire d'abord, payer ensuite" plutôt que de dépendre
 * d'un compte Whop comme identité (voir PaywallModal.vue côté frontend).
 */
class WhopCheckoutService
{
    public function __construct(
        private readonly WhopClient $whopClient,
        private readonly string $frontendBaseUrl,
    ) {
    }

    public function createCheckoutSessionUrl(
        User $user,
        Plan $plan,
        string $returnPath,
        \DateTimeImmutable $withdrawalWaiverAcceptedAt,
    ): string {
        $base = rtrim($this->frontendBaseUrl, '/').$returnPath;
        $separator = str_contains($returnPath, '?') ? '&' : '?';

        // `metadata` voyage jusqu'au Membership Whop créé après paiement (et
        // dans le payload du webhook, voir WhopWebhookController) — c'est
        // notre seul moyen de retrouver l'utilisateur et la formule au
        // moment du webhook, Whop n'a pas d'équivalent du
        // client_reference_id de Stripe Checkout.
        $session = $this->whopClient->createCheckoutSession([
            // API v1 : le plan Whop existant se passe dans `variant_id`.
            'variant_id' => $plan->getWhopPlanId(),
            'metadata' => [
                'user_id' => (string) $user->getId(),
                'plan_code' => $plan->getCode(),
                'withdrawal_waiver_accepted' => 'true',
                'withdrawal_waiver_accepted_at' => $withdrawalWaiverAcceptedAt->format(DATE_ATOM),
            ],
            // Whop renvoie l'utilisateur ici une fois le paiement terminé
            // (voir docs "one-click checkout button" : ?status=success&
            // payment_id=...&state_id=...) — même principe que
            // success_url côté Stripe.
            'redirect_url' => $base.$separator.'paiement=reussi',
        ]);

        // À vérifier avec un vrai paiement de test (voir WHOP_MIGRATION.md) :
        // 'purchase_url' est le nom de champ documenté par Whop pour l'URL
        // vers laquelle rediriger l'utilisateur pour payer.
        return $session['purchase_url'];
    }

    /**
     * Résiliation "à la fin de la période" (voir CancelSubscriptionController) :
     * l'abonné a déjà payé la période en cours, il n'est donc jamais coupé
     * immédiatement. Le webhook `membership.cancel_at_period_end_changed`
     * (voir WhopWebhookController) confirmera la bascule côté Tennly ; la
     * fin réelle de l'accès est confirmée séparément par `membership.deactivated`.
     */
    public function cancelSubscriptionAtPeriodEnd(string $whopMembershipId): void
    {
        $this->whopClient->cancelMembershipAtPeriodEnd($whopMembershipId);
    }
}

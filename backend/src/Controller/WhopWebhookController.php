<?php

namespace App\Controller;

use App\Entity\Enum\SubscriptionStatus;
use App\Entity\Subscription;
use App\Repository\PlanRepository;
use App\Repository\SubscriptionRepository;
use App\Repository\UserRepository;
use App\Service\AnalyticsRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Reçoit les événements Whop — remplace StripeWebhookController (migration
 * Stripe -> Whop, fin septembre 2026). Concrétise l'abonnement (statut
 * "active") une fois le paiement confirmé côté Whop, exactement comme le
 * faisait le webhook Stripe pour `checkout.session.completed`.
 *
 * IMPORTANT — à vérifier avant mise en prod (voir WHOP_MIGRATION.md) : la
 * vérification de signature suit la convention Svix documentée par Whop
 * (docs.whop.com/developer/guides/webhooks), et la forme de l'enveloppe
 * (`type` + `data`) et les noms des 3 événements ci-dessous viennent de la
 * documentation officielle — mais je n'ai pas pu observer un vrai payload de
 * webhook Whop pendant cette migration (pas de compte Whop actif au moment
 * d'écrire ce fichier). Dès le premier webhook de test reçu, comparer sa
 * vraie forme à ce qui est lu ici avant de faire confiance à ce contrôleur en
 * production.
 */
final class WhopWebhookController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly PlanRepository $planRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly string $whopWebhookSecret,
        private readonly AnalyticsRecorder $analytics,
    ) {
    }

    #[Route('/api/webhooks/whop', name: 'whop_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        if (!$this->hasValidSignature($request)) {
            return new JsonResponse(['error' => 'Signature invalide'], Response::HTTP_BAD_REQUEST);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload invalide'], Response::HTTP_BAD_REQUEST);
        }

        $eventType = $payload['type'] ?? null;
        $data = $payload['data'] ?? null;
        if (!is_string($eventType) || !is_array($data)) {
            return new JsonResponse(['received' => true]);
        }

        if ('membership.activated' === $eventType) {
            $this->handleMembershipActivated($data);
        }

        // Suit un changement de statut/de date de renouvellement fait côté
        // Whop après coup (ex. la résiliation demandée depuis /profil via
        // CancelSubscriptionController, mais aussi un renouvellement ou une
        // action manuelle depuis le dashboard Whop) : on ne fait jamais
        // confiance à un état écrit uniquement au moment de la demande de
        // résiliation, seulement à ce que Whop confirme ici, server-side.
        if ('membership.cancel_at_period_end_changed' === $eventType) {
            $this->syncFromMembershipPayload($data);
        }

        // La période payée est réellement terminée côté Whop (résiliation
        // arrivée à échéance, ou échec de paiement définitif) : c'est le seul
        // moment où l'accès doit vraiment s'arrêter, jamais au moment de la
        // simple demande de résiliation (voir CancelSubscriptionController).
        if ('membership.deactivated' === $eventType) {
            $membershipId = $data['id'] ?? null;
            $subscription = is_string($membershipId)
                ? $this->subscriptionRepository->findOneBy(['whopMembershipId' => $membershipId])
                : null;

            if (null !== $subscription) {
                $subscription->setStatus(SubscriptionStatus::CANCELED);
                $subscription->setCanceledAt(new \DateTimeImmutable());
                $subscription->setCancelAtPeriodEnd(false);

                $this->entityManager->flush();
            }
        }

        return new JsonResponse(['received' => true]);
    }

    /**
     * @param array<string, mixed> $membership Le Membership Whop créé (voir
     *   docs.whop.com/api-reference/memberships/membership pour la forme
     *   complète — les métadonnées passées à la création de la session de
     *   paiement, voir WhopCheckoutService, se retrouvent sur ce membership).
     */
    private function handleMembershipActivated(array $membership): void
    {
        $metadata = is_array($membership['metadata'] ?? null) ? $membership['metadata'] : [];
        $userId = $metadata['user_id'] ?? null;
        $user = is_string($userId) || is_int($userId) ? $this->userRepository->find($userId) : null;

        if (null === $user) {
            return;
        }

        // Idempotence : Whop peut renvoyer le même événement plusieurs fois
        // (pratique standard des webhooks) — on ne crée jamais deux
        // abonnements pour le même membership.
        $membershipId = $membership['id'] ?? null;
        if (is_string($membershipId)) {
            $existing = $this->subscriptionRepository->findOneBy(['whopMembershipId' => $membershipId]);
            if (null !== $existing) {
                return;
            }
        }

        $subscription = new Subscription();
        $subscription->setUser($user);

        // Audit sécurité (23/11/2026) : la formule vient d'abord du plan
        // Whop réellement payé (plan_id du membership), comparé à
        // plan.whop_plan_id en base ; la metadata ne sert que de repli et
        // seulement vers une formule active. Formule introuvable = on ne
        // crée rien (plus de repli sur l'ancienne formule « classique »).
        $plan = null;
        $whopPlanId = $membership['plan']['id'] ?? $membership['plan_id'] ?? null;
        if (is_string($whopPlanId) && '' !== $whopPlanId) {
            $plan = $this->planRepository->findOneBy(['whopPlanId' => $whopPlanId, 'active' => true]);
        }
        $planCode = $metadata['plan_code'] ?? null;
        if (null === $plan && is_string($planCode) && null === $whopPlanId) {
            $plan = $this->planRepository->findOneByCode($planCode);
        }
        if (null === $plan) {
            return;
        }
        $subscription->setPlan($plan);

        $subscription->setStatus(SubscriptionStatus::ACTIVE);
        if (is_string($membershipId)) {
            $subscription->setWhopMembershipId($membershipId);
        }
        $this->applyRenewalPeriodEnd($subscription, $membership);

        $this->entityManager->persist($subscription);
        $this->entityManager->flush();

        // Statistiques admin (28/11/2026) : ce paiement n'est plus un panier abandonné.
        $this->analytics->markCheckoutCompleted($user);
    }

    /**
     * @param array<string, mixed> $membership
     */
    private function syncFromMembershipPayload(array $membership): void
    {
        $membershipId = $membership['id'] ?? null;
        $subscription = is_string($membershipId)
            ? $this->subscriptionRepository->findOneBy(['whopMembershipId' => $membershipId])
            : null;

        if (null === $subscription) {
            return;
        }

        if (isset($membership['cancel_at_period_end'])) {
            $subscription->setCancelAtPeriodEnd((bool) $membership['cancel_at_period_end']);
        }
        $this->applyRenewalPeriodEnd($subscription, $membership);

        // 'completed'/'unresolved'/'drafted' n'ont pas d'équivalent direct
        // dans SubscriptionStatus : on ne bascule que sur les statuts qu'on
        // sait déjà représenter, 'canceled' étant de toute façon confirmé
        // séparément par membership.deactivated ci-dessus.
        $matchingStatus = match ($membership['status'] ?? null) {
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

    /**
     * @param array<string, mixed> $membership
     */
    private function applyRenewalPeriodEnd(Subscription $subscription, array $membership): void
    {
        $renewalPeriodEnd = $membership['renewal_period_end'] ?? null;
        if (is_string($renewalPeriodEnd) && '' !== $renewalPeriodEnd) {
            try {
                $subscription->setCurrentPeriodEnd(new \DateTimeImmutable($renewalPeriodEnd));
            } catch (\Exception) {
                // Format de date inattendu : on laisse currentPeriodEnd tel
                // quel plutôt que de faire échouer tout le webhook pour ce
                // seul champ.
            }
        }
    }

    /**
     * Vérifie la signature du webhook selon la convention Svix utilisée par
     * Whop (docs.whop.com/developer/guides/webhooks) : en-têtes
     * `webhook-id` / `webhook-timestamp` / `webhook-signature`, HMAC-SHA256
     * calculé sur "{id}.{timestamp}.{corps brut}" avec la clé encodée en
     * base64 après le préfixe du secret.
     */
    private function hasValidSignature(Request $request): bool
    {
        $id = $request->headers->get('webhook-id');
        $timestamp = $request->headers->get('webhook-timestamp');
        $signatureHeader = $request->headers->get('webhook-signature');

        if (null === $id || null === $timestamp || null === $signatureHeader) {
            return false;
        }

        // Tolérance de 5 minutes dans les deux sens (recommandation Svix)
        // contre le rejeu d'un webhook intercepté et renvoyé plus tard.
        if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        // Audit sécurité (23/11/2026) : Whop signe avec le secret « ws_… »
        // utilisé TEL QUEL comme clé HMAC (doc Whop : ne pas retirer le
        // préfixe, ne pas décoder en base64). Secret absent = refus, sinon
        // n'importe qui pourrait signer avec une clé vide.
        $key = trim($this->whopWebhookSecret);
        if ('' === $key) {
            return false;
        }

        $expectedSignature = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$request->getContent(), $key, true));

        // webhook-signature peut contenir plusieurs signatures séparées par
        // un espace (rotation de clé côté Whop) — chacune au format
        // "v1,<signature base64>" ; une seule doit correspondre.
        foreach (explode(' ', $signatureHeader) as $candidate) {
            $parts = explode(',', $candidate, 2);
            if (2 === count($parts) && 'v1' === $parts[0] && hash_equals($expectedSignature, $parts[1])) {
                return true;
            }
        }

        return false;
    }
}

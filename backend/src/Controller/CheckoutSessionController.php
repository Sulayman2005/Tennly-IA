<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\PlanRepository;
use App\Service\AnalyticsRecorder;
use App\Service\WhopCheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/checkout-sessions — démarre un paiement Whop pour la formule
 * choisie depuis la popup paywall d'un match (voir PaywallModal.vue).
 *
 * Migration Stripe -> Whop (fin septembre 2026) : `#[IsGranted('ROLE_USER')]`
 * est de retour ici — le paiement "avant connexion" mis en place le
 * 03/09/2026 dépendait de ce que Stripe Checkout collecte lui-même l'email
 * du payeur, ce que Whop ne permet pas de la même façon (chaque achat est
 * rattaché à un compte Whop propre, voir WhopCheckoutService). Un visiteur
 * non connecté qui clique sur une formule est donc renvoyé vers /connexion
 * par PaywallModal.vue avant même d'arriver jusqu'ici.
 */
#[Route('/api/checkout-sessions', name: 'checkout_session_create', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class CheckoutSessionController extends AbstractController
{
    public function __construct(
        private readonly PlanRepository $planRepository,
        private readonly WhopCheckoutService $whopCheckoutService,
        private readonly AnalyticsRecorder $analytics,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true) ?? [];
        $planCode = is_string($payload['planCode'] ?? null) ? $payload['planCode'] : null;
        $redirectPath = $payload['redirectPath'] ?? null;

        $plan = $planCode ? $this->planRepository->findOneByCode($planCode) : null;
        if (null === $plan) {
            return $this->json(['detail' => 'Formule inconnue.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        // CGV article 4 : renonciation obligatoire au droit de rétractation pour
        // un accès immédiat (art. L221-28 13° du Code de la consommation). On
        // revalide ici même si le frontend a déjà la case à cocher : un appel
        // direct à cette API ne doit jamais pouvoir la contourner.
        // Formule pas encore reliée à un plan Whop (VIP / Ultra VIP tant que
        // leurs produits ne sont pas créés côté Whop, voir
        // Version20261117100000) : refus clair plutôt qu'une erreur Whop.
        if (null === $plan->getWhopPlanId()) {
            return $this->json([
                'detail' => 'Cette formule arrive très bientôt. En attendant, tu peux choisir la formule Classique.',
            ], Response::HTTP_CONFLICT);
        }
        if (true !== ($payload['withdrawalWaiverAccepted'] ?? null)) {
            return $this->json([
                'detail' => 'Tu dois confirmer renoncer à ton droit de rétractation pour un accès immédiat avant de continuer.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // `redirectPath` vient du client (chemin du match affiché au moment du
        // clic, voir MatchDetailView.vue/PaywallModal.vue) : on n'accepte
        // qu'un chemin interne commençant par "/" — jamais une URL absolue —
        // pour ne jamais construire un redirect_url Whop pointant vers un
        // domaine arbitraire à partir d'une valeur envoyée par le client.
        $safeRedirectPath = (is_string($redirectPath) && str_starts_with($redirectPath, '/') && !str_starts_with($redirectPath, '//'))
            ? $redirectPath
            : '/matchs';

        /** @var User $user */
        $user = $this->getUser();

        try {
            $checkoutUrl = $this->whopCheckoutService->createCheckoutSessionUrl(
                $user,
                $plan,
                $safeRedirectPath,
                withdrawalWaiverAcceptedAt: new \DateTimeImmutable(),
            );
        } catch (\Throwable) {
            return $this->json(['detail' => 'Impossible de démarrer le paiement pour le moment.'], Response::HTTP_BAD_GATEWAY);
        }

        // Statistiques admin (28/11/2026) : paiement démarré, clos par le webhook Whop.
        $this->analytics->recordCheckoutStarted($user, $plan->getCode());

        return $this->json(['checkoutUrl' => $checkoutUrl]);
    }
}

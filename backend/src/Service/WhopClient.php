<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client REST minimal pour l'API Whop — remplace stripe/stripe-php (migration
 * Stripe -> Whop, fin septembre 2026). Il n'existe pas de SDK PHP officiel
 * (voir docs.whop.com/developer/api/getting-started, qui ne liste que
 * TypeScript/Python/Ruby), donc un petit client maison plutôt qu'une
 * dépendance tierce non vérifiée.
 *
 * N'encapsule que les 2 appels dont Tennly a besoin (créer une session de
 * paiement, résilier un abonnement) — volontairement pas un client Whop
 * générique complet.
 *
 * IMPORTANT (à vérifier avec un vrai compte Whop avant mise en prod, voir
 * WHOP_MIGRATION.md) : les noms de champs ci-dessous viennent de la
 * documentation officielle docs.whop.com, pas d'un appel réel observé. Une
 * fois le premier paiement de test fait, comparer la réponse réelle de
 * createCheckoutSession() à ce qui est lu ici (notamment 'purchase_url').
 */
class WhopClient
{
    // Deux préfixes de version différents côté API Whop selon la ressource
    // (v2 pour les sessions de paiement, v1 pour les abonnements) — confirmé
    // dans leur documentation, pas une erreur de copier-coller.
    private const BASE_V1 = 'https://api.whop.com/api/v1';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
    ) {
    }

    /**
     * POST /v2/checkout_sessions — voir WhopCheckoutService::createCheckoutSessionUrl().
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createCheckoutSession(array $payload): array
    {
        // API v2 retirée par Whop le 13/11/2026 : création via v1 /checkout_configurations.
        return $this->request('POST', self::BASE_V1.'/checkout_configurations', $payload);
    }

    /**
     * POST /v1/memberships/{id}/cancel — résiliation "à la fin de la période
     * en cours" (cancellation_mode: at_period_end, qui est aussi le
     * comportement par défaut de Whop si on omettait ce paramètre — on le
     * précise quand même explicitement pour ne jamais dépendre d'une valeur
     * par défaut qui pourrait changer côté Whop).
     *
     * @return array<string, mixed>
     */
    public function cancelMembershipAtPeriodEnd(string $membershipId): array
    {
        return $this->request('POST', self::BASE_V1.'/memberships/'.$membershipId.'/cancel', [
            'cancellation_mode' => 'at_period_end',
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, array $payload): array
    {
        $response = $this->httpClient->request($method, $url, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->apiKey,
                'Accept' => 'application/json',
            ],
            'json' => $payload,
        ]);

        // toArray(false) : ne lève pas d'exception sur un statut 4xx/5xx, pour
        // qu'on puisse lire le corps de l'erreur Whop avant de la relancer
        // nous-mêmes avec un message clair plutôt que l'exception générique
        // (et peu explicite) de Symfony HttpClient.
        $data = $response->toArray(false);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException(sprintf(
                'Erreur API Whop (%d) sur %s : %s',
                $response->getStatusCode(),
                $url,
                is_string($data['message'] ?? null) ? $data['message'] : json_encode($data),
            ));
        }

        return $data;
    }
}

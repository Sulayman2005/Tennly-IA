<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/checkout-sessions — aucun prestataire de paiement branché
 * (Whop retiré le 27/11/2026). Répond 409 avec un message clair, que la
 * fenêtre des formules (PaywallModal.vue) affiche tel quel.
 */
#[Route('/api/checkout-sessions', name: 'checkout_session_create', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class CheckoutSessionController extends AbstractController
{
    public function __invoke(): JsonResponse
    {
        return $this->json(
            ['detail' => 'Les abonnements ne sont pas disponibles pour le moment.'],
            Response::HTTP_CONFLICT,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\AnalyticsRecorder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/track { "path": "/matchs", "referrer": "https://www.google.com/" }
 *
 * Compte une page vue du site public (28/11/2026), envoyé par le routeur du
 * frontend à chaque changement de page. Public, sans compte ni cookie : voir
 * AnalyticsRecorder pour ce qui est (et n'est pas) enregistré. Répond
 * toujours 204, même si la page vue est ignorée (robot, page admin).
 */
#[Route('/api/track', name: 'track_page_view', methods: ['POST'])]
final class TrackPageViewController
{
    public function __construct(
        private readonly AnalyticsRecorder $recorder,
        private readonly Security $security,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);
        $path = is_array($payload) && is_string($payload['path'] ?? null) ? $payload['path'] : '';
        $referrer = is_array($payload) && is_string($payload['referrer'] ?? null) ? $payload['referrer'] : null;

        if (str_starts_with($path, '/')) {
            $this->recorder->recordPageView($request, $path, $referrer);
            // Compte connecté : suivi d'activité par compte (créateurs, 28/11/2026).
            $user = $this->security->getUser();
            if ($user instanceof User) {
                $this->recorder->recordUserActivity($user, $path);
            }
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}

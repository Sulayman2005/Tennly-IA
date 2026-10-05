<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\PasswordResetService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/forgot-password — page "Mot de passe oublié" (ForgotPasswordView.vue).
 *
 * Public (voir security.yaml) : c'est justement l'endpoint qu'on appelle
 * sans être connecté. Renvoie TOUJOURS le même message générique, que
 * l'email corresponde à un compte ou non — sinon la réponse elle-même
 * révélerait quels emails ont un compte Tennly (énumération de comptes).
 */
#[Route('/api/forgot-password', name: 'forgot_password', methods: ['POST'])]
final class ForgotPasswordController extends AbstractController
{
    private const GENERIC_MESSAGE = "Si un compte existe avec cette adresse, un email de réinitialisation vient d'être envoyé.";

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly PasswordResetService $passwordResetService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true) ?? [];
        $email = is_string($payload['email'] ?? null) ? trim($payload['email']) : '';

        if ('' !== $email) {
            $user = $this->userRepository->findOneByEmail($email);

            if (null !== $user) {
                try {
                    $this->passwordResetService->requestReset($user);
                } catch (\Throwable $e) {
                    // On ne renvoie jamais l'erreur au client (voir message
                    // générique ci-dessous) — sans ce log, un vrai problème
                    // d'envoi (clé API Brevo invalide, etc.) passerait
                    // totalement inaperçu.
                    $this->logger->error('Échec envoi email de réinitialisation de mot de passe.', [
                        'exception' => $e,
                    ]);
                }
            }
        }

        return $this->json(['detail' => self::GENERIC_MESSAGE]);
    }
}

<?php

namespace App\Controller;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/reset-password — page "Réinitialiser mon mot de passe"
 * (ResetPasswordView.vue), atteinte via le lien reçu par email.
 *
 * Public (voir security.yaml) : l'utilisateur qui l'appelle a justement
 * oublié son mot de passe, donc pas de session. La seule preuve d'identité
 * acceptée est le token à usage unique du lien — jamais un mot de passe
 * actuel (voir ChangePasswordController pour ce cas-là, différent).
 */
#[Route('/api/reset-password', name: 'reset_password', methods: ['POST'])]
final class ResetPasswordController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true) ?? [];
        $token = is_string($payload['token'] ?? null) ? $payload['token'] : '';
        $newPassword = is_string($payload['newPassword'] ?? null) ? $payload['newPassword'] : '';

        if ('' === $token) {
            return $this->json(['detail' => 'Lien invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (\strlen($newPassword) < 8) {
            return $this->json(['detail' => 'Le mot de passe doit faire au moins 8 caractères.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // On hache le token PRÉSENTÉ de la même façon (SHA-256) et on
        // compare des empreintes, jamais une valeur en clair — voir
        // PasswordResetService pour pourquoi seule l'empreinte est stockée.
        $hash = hash('sha256', $token);
        $user = $this->userRepository->findOneBy(['resetPasswordTokenHash' => $hash]);

        if (null === $user || !$user->hasValidResetToken()) {
            return $this->json([
                'detail' => 'Ce lien est invalide ou a expiré, redemande un email de réinitialisation.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
        // Le token est à usage unique : le consommer immédiatement empêche
        // quiconque intercepterait le lien plus tard (email transféré,
        // historique navigateur partagé, etc.) de s'en resservir.
        $user->setResetPasswordToken(null, null);
        $this->entityManager->flush();

        return $this->json(['detail' => 'Mot de passe mis à jour, tu peux te connecter.']);
    }
}

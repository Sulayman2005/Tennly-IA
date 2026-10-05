<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/account/change-password — page "Mon compte" (AccountView.vue).
 *
 * Distinct de ResetPasswordController : celui-ci exige de connaître le mot
 * de passe ACTUEL (utilisateur déjà connecté qui veut le changer), l'autre
 * ne s'appuie que sur un lien à usage unique reçu par email (utilisateur qui
 * l'a oublié, donc justement incapable de fournir l'ancien).
 */
#[Route('/api/account/change-password', name: 'account_change_password', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class ChangePasswordController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $payload = json_decode($request->getContent(), true) ?? [];
        $currentPassword = is_string($payload['currentPassword'] ?? null) ? $payload['currentPassword'] : '';
        $newPassword = is_string($payload['newPassword'] ?? null) ? $payload['newPassword'] : '';

        if (!$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            return $this->json(['detail' => 'Mot de passe actuel incorrect.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (\strlen($newPassword) < 8) {
            return $this->json(['detail' => 'Le nouveau mot de passe doit faire au moins 8 caractères.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
        $this->entityManager->flush();

        return $this->json(['detail' => 'Mot de passe mis à jour.']);
    }
}

<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * PATCH /api/account/profile — page "Mon compte" (AccountView.vue).
 *
 * Volontairement un contrôleur dédié plutôt qu'une opération Patch sur la
 * ressource User elle-même (User::class) : ça évite de rouvrir les groupes
 * de sérialisation "user:write:register" (mot de passe en clair, formule
 * choisie) à une route de mise à jour de profil qui n'a besoin que du prénom
 * et du nom — même logique que CheckoutSessionController et les autres
 * contrôleurs "action" déjà présents dans ce dossier.
 */
#[Route('/api/account/profile', name: 'account_update_profile', methods: ['PATCH'])]
#[IsGranted('ROLE_USER')]
final class UpdateAccountProfileController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $payload = json_decode($request->getContent(), true) ?? [];
        $firstName = is_string($payload['firstName'] ?? null) ? trim($payload['firstName']) : null;
        $lastName = is_string($payload['lastName'] ?? null) ? trim($payload['lastName']) : null;

        if (null === $firstName || '' === $firstName || null === $lastName || '' === $lastName) {
            return $this->json(['detail' => 'Prénom et nom sont obligatoires.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        $this->entityManager->flush();

        return $this->json([
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
        ]);
    }
}

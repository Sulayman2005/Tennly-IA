<?php

namespace App\Controller;

use App\Entity\AnalysisUnlock;
use App\Entity\TennisMatch;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * POST /api/matches/{id}/unlock-analysis — formule Starter (21/11/2026) :
 * utilise « l'analyse du jour » sur ce match.
 *  - déjà débloqué (ou accès illimité) : 200, rien ne change ;
 *  - déjà une analyse utilisée aujourd'hui (heure de Paris) : 409 + le match
 *    concerné, pour que le front propose de passer en Pro ;
 *  - sinon : 201, le match est débloqué (et le reste ensuite).
 */
#[Route('/api/matches/{id}/unlock-analysis', name: 'unlock_analysis', methods: ['POST'], requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_USER')]
final class UnlockAnalysisController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(int $id): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $match = $this->em->getRepository(TennisMatch::class)->find($id);
        if (null === $match) {
            return $this->json(['detail' => 'Match introuvable.'], Response::HTTP_NOT_FOUND);
        }
        if ($user->hasUnlimitedAccess() || $user->hasUnlockedMatch($id)) {
            return $this->json(['unlocked' => true, 'matchId' => $id]);
        }
        if (!$user->isStarter()) {
            return $this->json(['detail' => 'Abonnement requis pour débloquer une analyse.'], Response::HTTP_FORBIDDEN);
        }

        $todayId = $user->getTodayUnlockMatchId();
        if (null !== $todayId) {
            return $this->json([
                'detail' => "Tu as déjà utilisé ton analyse du jour. La prochaine se débloque demain — ou passe en Pro pour l'illimité.",
                'usedMatchId' => $todayId,
            ], Response::HTTP_CONFLICT);
        }

        $unlock = new AnalysisUnlock($user, $match);
        $user->addAnalysisUnlock($unlock);
        $this->em->persist($unlock);
        $this->em->flush();

        return $this->json(['unlocked' => true, 'matchId' => $id], Response::HTTP_CREATED);
    }
}

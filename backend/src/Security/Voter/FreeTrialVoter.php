<?php

namespace App\Security\Voter;

use App\Controller\GetFreeSampleMatchController;
use App\Entity\Prediction;
use App\Repository\FreeTrialAssignmentRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
 * lève le paywall sur Prediction::class (voir sa sécurité,
 * `is_granted('FREE_TRIAL_UNLOCK', object)`) UNIQUEMENT quand le match
 * concerné est celui assigné à CE visiteur (cookie anonyme, voir
 * GetFreeSampleMatchController::COOKIE_NAME / FreeTrialAssignment), jamais
 * pour n'importe quel match du pool (TennisMatch::$freeSample) — chaque
 * visiteur n'a droit qu'à SON tirage personnel, mémorisé une fois pour
 * toutes côté serveur.
 *
 * Autowiré/autotaggué automatiquement comme security.voter via
 * _defaults.autoconfigure (voir config/services.yaml) : implémenter Voter
 * suffit, rien à déclarer explicitement.
 */
final class FreeTrialVoter extends Voter
{
    public const FREE_TRIAL_UNLOCK = 'FREE_TRIAL_UNLOCK';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly FreeTrialAssignmentRepository $freeTrialAssignmentRepository,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::FREE_TRIAL_UNLOCK === $attribute && $subject instanceof Prediction;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        /** @var Prediction $prediction */
        $prediction = $subject;

        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return false;
        }

        $visitorToken = $request->cookies->get(GetFreeSampleMatchController::COOKIE_NAME);
        if (null === $visitorToken || '' === $visitorToken) {
            return false;
        }

        $assignment = $this->freeTrialAssignmentRepository->findByVisitorToken($visitorToken);
        if (null === $assignment) {
            return false;
        }

        return $assignment->getMatch()->getId() === $prediction->getMatch()->getId();
    }
}

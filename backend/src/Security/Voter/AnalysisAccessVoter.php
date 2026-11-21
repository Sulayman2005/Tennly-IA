<?php

namespace App\Security\Voter;

use App\Entity\Prediction;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès à l'analyse complète d'un match (21/11/2026, 3 formules) :
 *  - admin : toujours ;
 *  - Pro / Pro Annuel (et anciennes formules) : tous les matchs ;
 *  - Starter : uniquement les matchs qu'il a débloqués (1 nouveau par jour,
 *    voir UnlockAnalysisController).
 * L'essai gratuit des visiteurs reste géré à part (FreeTrialVoter).
 */
final class AnalysisAccessVoter extends Voter
{
    public const ANALYSIS_ACCESS = 'ANALYSIS_ACCESS';

    public function __construct(private readonly Security $security)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ANALYSIS_ACCESS === $attribute && $subject instanceof Prediction;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        if ($this->security->isGranted('ROLE_ADMIN')) {
            return true;
        }
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        if ($user->hasUnlimitedAccess()) {
            return true;
        }

        /** @var Prediction $subject */
        return $user->isStarter() && $user->hasUnlockedMatch($subject->getMatch()->getId());
    }
}

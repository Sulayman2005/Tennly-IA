<?php

namespace App\Entity;

use App\Repository\AnalysisUnlockRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Formule Starter (21/11/2026) : 1 analyse complète par jour. Chaque ligne =
 * un match débloqué par un abonné Starter. Un match débloqué le reste ensuite
 * (l'abonné peut revenir le consulter) ; la limite porte sur le nombre de
 * NOUVEAUX déblocages par jour (heure de Paris), voir UnlockAnalysisController.
 */
#[ORM\Entity(repositoryClass: AnalysisUnlockRepository::class)]
#[ORM\Table(name: 'analysis_unlock')]
#[ORM\UniqueConstraint(name: 'uniq_analysis_unlock_user_match', columns: ['user_id', 'match_id'])]
class AnalysisUnlock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'analysisUnlocks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: TennisMatch::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TennisMatch $match;

    #[ORM\Column]
    private \DateTimeImmutable $unlockedAt;

    public function __construct(User $user, TennisMatch $match)
    {
        $this->user = $user;
        $this->match = $match;
        $this->unlockedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getMatch(): TennisMatch
    {
        return $this->match;
    }

    public function getUnlockedAt(): \DateTimeImmutable
    {
        return $this->unlockedAt;
    }
}

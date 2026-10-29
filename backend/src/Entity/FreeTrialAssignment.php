<?php

namespace App\Entity;

use App\Repository\FreeTrialAssignmentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
 * associe un visiteur (identifié par un cookie anonyme, voir
 * GetFreeSampleMatchController::COOKIE_NAME) au match gratuit qui lui a été
 * tiré au hasard, une seule fois, parmi les matchs éligibles
 * (TennisMatch::$freeSample — un POOL désormais, voir
 * AdminMatchAnalysisView.vue côté frontend). Consultée par FreeTrialVoter
 * pour lever le paywall sur Prediction::class UNIQUEMENT sur ce match précis
 * pour CE visiteur — les autres matchs du pool restent payants pour lui tant
 * qu'ils ne lui ont pas été personnellement assignés.
 *
 * Volontairement pas d'ApiResource : jamais exposée directement au frontend,
 * lue uniquement côté serveur (GetFreeSampleMatchController, FreeTrialVoter).
 */
#[ORM\Entity(repositoryClass: FreeTrialAssignmentRepository::class)]
#[ORM\Table(name: 'free_trial_assignment')]
#[ORM\UniqueConstraint(name: 'uniq_free_trial_visitor_token', columns: ['visitor_token'])]
class FreeTrialAssignment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $visitorToken;

    #[ORM\ManyToOne(targetEntity: TennisMatch::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TennisMatch $match;

    #[ORM\Column]
    private \DateTimeImmutable $assignedAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVisitorToken(): string
    {
        return $this->visitorToken;
    }

    public function setVisitorToken(string $visitorToken): static
    {
        $this->visitorToken = $visitorToken;

        return $this;
    }

    public function getMatch(): TennisMatch
    {
        return $this->match;
    }

    public function setMatch(TennisMatch $match): static
    {
        $this->match = $match;

        return $this;
    }

    public function getAssignedAt(): \DateTimeImmutable
    {
        return $this->assignedAt;
    }

    public function setAssignedAt(\DateTimeImmutable $assignedAt): static
    {
        $this->assignedAt = $assignedAt;

        return $this;
    }
}

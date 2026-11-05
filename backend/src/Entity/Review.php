<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Entity\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Avis client déposé sur la page d'accueil (section "Communauté").
 *
 * Mis en place le 04/11/2026 à la demande explicite du client, en
 * remplacement du placeholder honnête "les vrais avis arriveront ici
 * bientôt" (voir HomeView.vue) — surtout PAS de faux avis inventés pour
 * remplir la section (ça présenterait de faux témoignages comme réels à
 * des visiteurs, ce qui est à la fois trompeur et encadré légalement en
 * France pour les avis consommateurs).
 *
 * N'importe quel visiteur peut déposer un avis (voir SubmitReviewController,
 * POST /api/reviews, public) : pas de compte requis. Chaque avis arrive en
 * statut PENDING et reste invisible du public tant qu'un admin ne l'a pas
 * approuvé (voir ApproveReviewController/RejectReviewController,
 * back-office "Avis") — GetCollection ci-dessous est filtrée aux avis
 * APPROVED pour tout le monde sauf ROLE_ADMIN, voir
 * PublishedReviewExtension.
 *
 * Volontairement pas d'IP ni d'identifiant visiteur stocké sur l'entité :
 * la seule protection anti-spam est le rate-limiting par IP côté
 * RateLimitSubscriber (fenêtre temporelle, rien de persisté) + un
 * honeypot côté SubmitReviewController — on évite ainsi de garder une
 * donnée personnelle supplémentaire sans besoin réel (cohérent avec le
 * bandeau RGPD déjà affiché sur la page).
 */
#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\Table(name: 'review')]
#[ApiResource(
    operations: [
        // GET /api/reviews : collection filtrée par PublishedReviewExtension
        // (approved uniquement pour un non-admin ; tout pour ROLE_ADMIN, y
        // compris pending/rejected — sert au back-office de modération,
        // AdminReviewsView.vue). Écriture volontairement PAS une opération
        // API Platform : voir SubmitReviewController/ApproveReviewController/
        // RejectReviewController/DeleteReviewController, même convention que
        // CheckoutSessionController et les autres contrôleurs "action" du
        // projet pour toute mutation un peu spécifique.
        new GetCollection(),
    ],
    normalizationContext: ['groups' => ['review:read']],
)]
class Review
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['review:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    #[Groups(['review:read'])]
    private string $authorName;

    #[ORM\Column]
    #[Groups(['review:read'])]
    private int $rating;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['review:read'])]
    private string $comment;

    #[ORM\Column(enumType: ReviewStatus::class)]
    #[Groups(['review:read'])]
    private ReviewStatus $status;

    #[ORM\Column]
    #[Groups(['review:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $moderatedAt = null;

    public function __construct()
    {
        $this->status = ReviewStatus::PENDING;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }

    public function setAuthorName(string $authorName): static
    {
        $this->authorName = $authorName;

        return $this;
    }

    public function getRating(): int
    {
        return $this->rating;
    }

    public function setRating(int $rating): static
    {
        $this->rating = $rating;

        return $this;
    }

    public function getComment(): string
    {
        return $this->comment;
    }

    public function setComment(string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getStatus(): ReviewStatus
    {
        return $this->status;
    }

    public function setStatus(ReviewStatus $status): static
    {
        $this->status = $status;
        $this->moderatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getModeratedAt(): ?\DateTimeImmutable
    {
        return $this->moderatedAt;
    }
}

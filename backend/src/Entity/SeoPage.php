<?php

namespace App\Entity;

use App\Repository\SeoPageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Page de référencement générée automatiquement par l'agent IA (25/11/2026,
 * demande : « un agent IA qui crée 15 pages par jour pour le référencement
 * naturel et GPT »). Voir App\Command\GenerateSeoPagesCommand.
 *
 * Chaque page est rédigée par Claude à partir d'un relevé de faits réels
 * ($facts, conservé tel quel pour pouvoir auditer la page plus tard) et
 * rejetée si elle cite un chiffre absent de ces faits (voir
 * App\Seo\SeoPageValidator) : même principe que le reste du site,
 * « aucune donnée inventée ».
 *
 * Servie en HTML rendu côté serveur (App\Controller\SeoPageController) et
 * non par la SPA Vue : les robots des moteurs IA (GPTBot, ClaudeBot,
 * PerplexityBot…) n'exécutent pas le JavaScript et ne verraient sinon
 * qu'une page vide.
 *
 * Relecture : quand l'option de validation est active
 * (SEO_AGENT_REQUIRE_APPROVAL, activée par défaut), une page publiée reste en
 * « noindex », hors du sitemap, de /llms.txt et de la liste /analyses tant
 * que $approvedAt est vide. On la valide ou on la retire avec
 * app:seo-pages:review.
 *
 * Les sujets rejetés sont aussi conservés (status = rejected) : sans ça,
 * l'agent retenterait chaque jour le même sujet et repayerait la génération.
 */
#[ORM\Entity(repositoryClass: SeoPageRepository::class)]
#[ORM\Table(name: 'seo_page')]
#[ORM\Index(name: 'idx_seo_page_status_published', columns: ['status', 'published_at'])]
#[ORM\Index(name: 'idx_seo_page_approved', columns: ['approved_at'])]
class SeoPage
{
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REJECTED = 'rejected';

    public const TYPE_MATCH = 'match';
    public const TYPE_PLAYER = 'player';
    public const TYPE_TOURNAMENT = 'tournament';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 190, unique: true)]
    private string $slug;

    /** Ex. « match:123 », « player:45 » : un sujet n'est jamais traité deux fois. */
    #[ORM\Column(length: 120, unique: true)]
    private string $subjectKey;

    #[ORM\Column(length: 20)]
    private string $pageType;

    #[ORM\Column(length: 20)]
    private string $status;

    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\Column(length: 255)]
    private string $metaDescription = '';

    #[ORM\Column(length: 255)]
    private string $h1 = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $intro = '';

    /** @var list<array{heading: string, paragraphs: list<string>}> */
    #[ORM\Column(type: Types::JSON)]
    private array $sections = [];

    /** @var list<array{question: string, answer: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $faq = [];

    /** Faits fournis au modèle, conservés pour audit. */
    #[ORM\Column(type: Types::JSON)]
    private array $facts = [];

    /** @var list<array{label: string, url: string}> Liens internes vers l'app. */
    #[ORM\Column(type: Types::JSON)]
    private array $links = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rejectionReason = null;

    #[ORM\Column(length: 60)]
    private string $model = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    /** Null = pas encore relue : la page est servie en noindex. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $approvedAt = null;

    public function __construct(string $subjectKey, string $slug, string $pageType)
    {
        $this->subjectKey = $subjectKey;
        $this->slug = $slug;
        $this->pageType = $pageType;
        $this->status = self::STATUS_REJECTED;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getSlug(): string { return $this->slug; }
    public function getSubjectKey(): string { return $this->subjectKey; }
    public function getPageType(): string { return $this->pageType; }
    public function getStatus(): string { return $this->status; }
    public function getTitle(): string { return $this->title; }
    public function getMetaDescription(): string { return $this->metaDescription; }
    public function getH1(): string { return $this->h1; }
    public function getIntro(): string { return $this->intro; }
    public function getSections(): array { return $this->sections; }
    public function getFaq(): array { return $this->faq; }
    public function getFacts(): array { return $this->facts; }
    public function getLinks(): array { return $this->links; }
    public function getRejectionReason(): ?string { return $this->rejectionReason; }
    public function getModel(): string { return $this->model; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getPublishedAt(): ?\DateTimeImmutable { return $this->publishedAt; }
    public function getApprovedAt(): ?\DateTimeImmutable { return $this->approvedAt; }

    public function isPublished(): bool
    {
        return self::STATUS_PUBLISHED === $this->status;
    }

    /** Publiée et validée : seule une telle page est indexable et listée. */
    public function isIndexable(): bool
    {
        return $this->isPublished() && null !== $this->approvedAt;
    }

    /**
     * @param array{title: string, metaDescription: string, h1: string, intro: string, sections: list<array{heading: string, paragraphs: list<string>}>, faq: list<array{question: string, answer: string}>} $content
     * @param list<array{label: string, url: string}> $links
     * @param bool $approved false = en attente de relecture (noindex)
     */
    public function publish(array $content, array $facts, array $links, string $model, bool $approved): static
    {
        $this->title = $content['title'];
        $this->metaDescription = $content['metaDescription'];
        $this->h1 = $content['h1'];
        $this->intro = $content['intro'];
        $this->sections = $content['sections'];
        $this->faq = $content['faq'];
        $this->facts = $facts;
        $this->links = $links;
        $this->model = $model;
        $this->status = self::STATUS_PUBLISHED;
        $this->rejectionReason = null;
        $this->publishedAt = new \DateTimeImmutable();
        $this->approvedAt = $approved ? $this->publishedAt : null;

        return $this;
    }

    /** Validation après relecture : la page devient indexable. */
    public function approve(): static
    {
        if ($this->isPublished() && null === $this->approvedAt) {
            $this->approvedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    /** Retrait après relecture : la page n'est plus servie (404) et le sujet n'est pas repris. */
    public function withdraw(string $reason): static
    {
        $this->status = self::STATUS_REJECTED;
        $this->rejectionReason = $reason;
        $this->approvedAt = null;

        return $this;
    }

    public function reject(string $reason, array $facts, string $model): static
    {
        $this->status = self::STATUS_REJECTED;
        $this->rejectionReason = $reason;
        $this->facts = $facts;
        $this->model = $model;

        return $this;
    }

    /** Date affichée et utilisée par le sitemap. */
    public function getLastModified(): \DateTimeImmutable
    {
        return $this->publishedAt ?? $this->createdAt;
    }
}

<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\NewsArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Un article d'actualité tennis (page "Actualités", 06/11/2026, demande
 * explicite : lien dans le header à côté d'Analyse/Fiabilité, "l'actualité
 * en général sur le tennis", design premium).
 *
 * JAMAIS d'article inventé, et JAMAIS un article entier recopié depuis un
 * autre site (droit d'auteur) — ces lignes ne contiennent que ce que les
 * médias eux-mêmes publient dans leur flux RSS pour être repris ailleurs
 * (titre + résumé + image + date), exactement comme le fait n'importe quel
 * agrégateur d'actualités légitime. $sourceUrl pointe toujours vers
 * l'article original pour le lire en entier — jamais le texte complet n'est
 * stocké ici. Voir App\Command\ImportTennisNewsCommand pour l'import
 * automatique (cron, voir scripts/import_news_cron.sh) depuis les flux RSS
 * de médias reconnus (L'Équipe, Le Figaro, RFI, France Info).
 *
 * $sourceUrl est UNIQUE en base : sert à la fois de clé de dédoublonnage
 * (un article déjà importé n'est jamais recréé, voir
 * ImportTennisNewsCommand::execute()) et de lien "lire l'article complet"
 * côté frontend.
 */
// Pas de #[ORM\UniqueConstraint] ici sur source_url : l'unicité réelle en
// base est un index PRÉFIXÉ (source_url(255), voir la migration
// Version20261106000000) pour rester compatible avec la limite de
// longueur de clé InnoDB malgré la colonne VARCHAR(1000) en utf8mb4 —
// Doctrine ne sait pas générer un index préfixé via les attributs
// d'entité, donc le déclarer ici créerait un écart entre le mapping et le
// vrai schéma (un futur doctrine:migrations:diff tenterait de le
// "corriger" en recréant un index non préfixé, qui peut échouer selon la
// config MySQL). Le dédoublonnage applicatif (voir
// ImportTennisNewsCommand::execute(), findOneBy(['sourceUrl' => ...]))
// suffit en pratique ; l'index en base reste un filet de sécurité.
#[ORM\Entity(repositoryClass: NewsArticleRepository::class)]
#[ORM\Table(name: 'news_article')]
#[ApiResource(
    operations: [new GetCollection()],
    normalizationContext: ['groups' => ['news:read']],
    // Le plus récent d'abord, comme n'importe quelle page d'actualité.
    order: ['publishedAt' => 'DESC'],
    paginationItemsPerPage: 24,
    paginationMaximumItemsPerPage: 96,
)]
class NewsArticle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['news:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 500)]
    #[Groups(['news:read'])]
    private string $title;

    /**
     * Résumé tel que fourni par le flux RSS de l'éditeur (nettoyé des
     * balises HTML, tronqué à ~220 caractères côté import) — jamais
     * l'article complet. Peut être vide si l'éditeur ne fournit aucun
     * résumé dans son flux.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['news:read'])]
    private ?string $excerpt = null;

    #[ORM\Column(length: 100)]
    #[Groups(['news:read'])]
    private string $sourceName;

    /**
     * URL de l'article original — toujours celle vers laquelle le frontend
     * renvoie pour "lire l'article complet", jamais une copie du contenu.
     */
    #[ORM\Column(length: 1000)]
    #[Groups(['news:read'])]
    private string $sourceUrl;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Groups(['news:read'])]
    private ?string $imageUrl = null;

    #[ORM\Column]
    #[Groups(['news:read'])]
    private \DateTimeImmutable $publishedAt;

    /**
     * Horodatage du dernier import ayant vu/rafraîchi cet article — jamais
     * exposé côté API (pas de Groups), sert uniquement au debug/suivi des
     * imports automatiques.
     */
    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getExcerpt(): ?string
    {
        return $this->excerpt;
    }

    public function setExcerpt(?string $excerpt): static
    {
        $this->excerpt = $excerpt;

        return $this;
    }

    public function getSourceName(): string
    {
        return $this->sourceName;
    }

    public function setSourceName(string $sourceName): static
    {
        $this->sourceName = $sourceName;

        return $this;
    }

    public function getSourceUrl(): string
    {
        return $this->sourceUrl;
    }

    public function setSourceUrl(string $sourceUrl): static
    {
        $this->sourceUrl = $sourceUrl;

        return $this;
    }

    public function getImageUrl(): ?string
    {
        return $this->imageUrl;
    }

    public function setImageUrl(?string $imageUrl): static
    {
        $this->imageUrl = $imageUrl;

        return $this;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(\DateTimeImmutable $publishedAt): static
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }

    public function getFetchedAt(): \DateTimeImmutable
    {
        return $this->fetchedAt;
    }

    public function setFetchedAt(\DateTimeImmutable $fetchedAt): static
    {
        $this->fetchedAt = $fetchedAt;

        return $this;
    }
}

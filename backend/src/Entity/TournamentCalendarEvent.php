<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\TournamentCalendarEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Une grande compétition du calendrier (Grand Chelem, Masters 1000, ATP
 * Finals) affichée dans « Prochaines compétitions » de la page « Joueurs et
 * compétitions » (12/11/2026, demande explicite : liste alimentée par une
 * vraie source plutôt qu'écrite à la main dans le frontend).
 *
 * Alimentée automatiquement par App\Command\ImportTournamentCalendarCommand
 * (calendrier ATP de l'année sur Wikipédia, voir
 * App\Service\TournamentCalendarParser). Jamais de date inventée : une ligne
 * n'existe que si elle a été réellement lue dans la source. Le frontend garde
 * une liste de secours tant que cette table est vide.
 *
 * Les dates sont celles de la SEMAINE du tournoi (lundi de la première
 * semaine → dimanche de la dernière), la source ne donnant pas de jour de
 * finale précis.
 */
#[ORM\Entity(repositoryClass: TournamentCalendarEventRepository::class)]
#[ORM\Table(name: 'tournament_calendar_event')]
#[ORM\UniqueConstraint(name: 'uniq_tournament_calendar_slug_year', columns: ['slug', 'season_year'])]
#[ORM\Index(name: 'idx_tournament_calendar_end_date', columns: ['end_date'])]
#[ApiResource(
    operations: [new GetCollection()],
    normalizationContext: ['groups' => ['calendar:read']],
    order: ['startDate' => 'ASC'],
    paginationEnabled: false,
)]
class TournamentCalendarEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['calendar:read'])]
    private ?int $id = null;

    /** Identifiant stable du tournoi (ex. « roland-garros »), le même d'une année à l'autre. */
    #[ORM\Column(length: 60)]
    #[Groups(['calendar:read'])]
    private string $slug;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Groups(['calendar:read'])]
    private int $seasonYear;

    #[ORM\Column(length: 120)]
    #[Groups(['calendar:read'])]
    private string $name;

    #[ORM\Column(length: 120)]
    #[Groups(['calendar:read'])]
    private string $place;

    /** dur | terre_battue | gazon | indoor (mêmes valeurs que TennisMatch::$surface). */
    #[ORM\Column(length: 20)]
    #[Groups(['calendar:read'])]
    private string $surface;

    /** grand_slam | masters_1000 | atp_finals */
    #[ORM\Column(length: 30)]
    #[Groups(['calendar:read'])]
    private string $category;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Groups(['calendar:read'])]
    private \DateTimeImmutable $startDate;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Groups(['calendar:read'])]
    private \DateTimeImmutable $endDate;

    /** Dernier import ayant vu cette ligne — jamais exposé côté API. */
    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getSeasonYear(): int
    {
        return $this->seasonYear;
    }

    public function setSeasonYear(int $seasonYear): static
    {
        $this->seasonYear = $seasonYear;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getPlace(): string
    {
        return $this->place;
    }

    public function setPlace(string $place): static
    {
        $this->place = $place;

        return $this;
    }

    public function getSurface(): string
    {
        return $this->surface;
    }

    public function setSurface(string $surface): static
    {
        $this->surface = $surface;

        return $this;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function setCategory(string $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeImmutable $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): \DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(\DateTimeImmutable $endDate): static
    {
        $this->endDate = $endDate;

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

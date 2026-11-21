<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Entity\Enum\ConfidenceLevel;
use App\Repository\PredictionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Pronostic du modèle pour un match donné.
 *
 * Le découpage des groupes de sérialisation est ce qui implémente le paywall
 * décrit en section 3.2.1 du cahier des charges — trois niveaux, du plus au
 * moins ouvert :
 *  - "match:read" (uniquement $id) : toujours visible dès que la prédiction
 *    est embarquée dans GET /api/tennis_matches, y compris pour un visiteur
 *    non connecté — sert uniquement à ce que le frontend sache qu'une
 *    prédiction existe et puisse tenter GET /api/predictions/{id} (voir
 *    MatchDetailView.vue, loadMatch()), pour afficher la carte paywall en
 *    cas de 401/403 ;
 *  - "match:read:prediction" ($favoritePlayer, $probabilityFavorite,
 *    $confidenceLevel) : l'aperçu gratuit proprement dit (favori + niveau de
 *    confiance), réservé aux comptes ROLE_ADMIN et aux abonnés actifs
 *    (décision produit du 02/09/2026) — voir
 *    Serializer/TennisMatchContextBuilder.php, qui ajoute ce groupe
 *    uniquement pour ces utilisateurs quand TennisMatch est sérialisé ;
 *  - "prediction:read:detail" : l'analyse complète (radar, facteurs
 *    d'explication, cote de marché), qui ne sort que sur
 *    GET /api/predictions/{id} ci-dessous, une opération dont la sécurité
 *    exige déjà un abonnement actif (fiche "player vs player", section 3.3)
 *    — d'où l'ajout de 'match:read:prediction' dans son normalizationContext :
 *    quiconque atteint cet endpoint a de toute façon déjà les droits.
 *
 * Écrite uniquement par le service data/ML (voir section 4.2.1 / 4.3),
 * jamais depuis l'application Symfony elle-même.
 */
#[ORM\Entity(repositoryClass: PredictionRepository::class)]
#[ORM\Table(name: 'prediction')]
#[ApiResource(
    operations: [
        new Get(
            // "is_granted('FREE_TRIAL_UNLOCK', object)" (29/10/2026, passe "un
            // match différent par visiteur") : jusqu'ici
            // "object.getMatch().isFreeSample()" suffisait (un seul match
            // global, le même pour tout le monde). Désormais un admin désigne
            // un POOL de matchs éligibles (TennisMatch::$freeSample), et
            // chaque visiteur se voit assigner, une seule fois, UN SEUL match
            // au hasard dans ce pool (voir GetFreeSampleMatchController,
            // FreeTrialAssignment) — l'expression de sécurité doit donc savoir
            // QUEL visiteur demande, pas seulement QUEL match ; FreeTrialVoter
            // lit le cookie anonyme du visiteur courant pour trancher.
            // 21/11/2026 : ANALYSIS_ACCESS (AnalysisAccessVoter) gère admin,
            // formules illimitées (Pro, Pro Annuel) et Starter (matchs débloqués).
            security: "is_granted('ANALYSIS_ACCESS', object) or is_granted('FREE_TRIAL_UNLOCK', object)",
            securityMessage: "Analyse complète réservée aux abonnés — voir la popup paywall (section 3.2.1).",
            normalizationContext: ['groups' => ['match:read', 'match:read:prediction', 'prediction:read:detail']],
        ),
    ],
)]
class Prediction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['match:read'])]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: TennisMatch::class, inversedBy: 'prediction')]
    #[ORM\JoinColumn(nullable: false)]
    private TennisMatch $match;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['match:read:prediction'])]
    private Player $favoritePlayer;

    /** Probabilité de victoire du favori, entre 0 et 1. */
    #[ORM\Column]
    #[Groups(['match:read:prediction'])]
    private float $probabilityFavorite;

    #[ORM\Column(enumType: ConfidenceLevel::class)]
    #[Groups(['match:read:prediction'])]
    private ConfidenceLevel $confidenceLevel;

    #[ORM\Column(length: 30)]
    #[Groups(['prediction:read:detail'])]
    private string $modelVersion;

    #[ORM\Column]
    #[Groups(['prediction:read:detail'])]
    private \DateTimeImmutable $computedAt;

    /**
     * Facteurs expliquant le pronostic, dans l'ordre d'impact (cahier des
     * charges section 3.3.4 "Pourquoi ce pronostic ?" et section 4.4.2).
     * Structure : liste de { label, favors: 'A'|'B', impactPoints: float, tone: 'ok'|'warn' }.
     */
    #[ORM\Column(type: Types::JSON)]
    #[Groups(['prediction:read:detail'])]
    private array $explanationFactors = [];

    /**
     * Profil comparatif à 6 axes pour le radar (section 3.3.2), normalisé sur 100.
     * Structure : { eloSurface: [a,b], forme: [a,b], service: [a,b], retour: [a,b], repos: [a,b], h2h: [a,b] }.
     */
    #[ORM\Column(type: Types::JSON)]
    #[Groups(['prediction:read:detail'])]
    private array $radarProfile = [];

    /**
     * Cote implicite du marché pour le favori, si disponible (section 4.2.1 :
     * agrégation des cotes de marché via API, pas de scraping de pronostiqueurs).
     */
    #[ORM\Column(nullable: true)]
    #[Groups(['prediction:read:detail'])]
    private ?float $marketOddsFavorite = null;

    /**
     * Écart entre la probabilité du modèle et la probabilité implicite de la
     * cote — sert d'indicateur de "value bet" (section 4.2.1 / 4.4.2).
     */
    #[ORM\Column(nullable: true)]
    #[Groups(['prediction:read:detail'])]
    private ?float $valueEdge = null;

    /**
     * Horodatage de la DERNIÈRE capture de $marketOddsFavorite/$valueEdge
     * par enrich_market_odds_livetennisapi.py (29/10/2026). Jamais exposé à
     * l'API (pas de Groups ici) : usage interne/diagnostic uniquement, voir
     * ml-service/analyze_market_odds_experiment.py. Ajouté après avoir
     * constaté qu'on ne pouvait pas distinguer, dans un premier lot de
     * cotes collectées, celles capturées proprement (avant le coup d'envoi)
     * de celles potentiellement polluées par le bug corrigé le 26/10/2026
     * (rafraîchissement possible après le début du match tant que
     * tennis_match.status restait 'scheduled') — sans cet horodatage,
     * impossible de filtrer rétroactivement les cotes fiables des cotes
     * suspectes.
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $oddsCapturedAt = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getFavoritePlayer(): Player
    {
        return $this->favoritePlayer;
    }

    public function setFavoritePlayer(Player $favoritePlayer): static
    {
        $this->favoritePlayer = $favoritePlayer;

        return $this;
    }

    public function getProbabilityFavorite(): float
    {
        return $this->probabilityFavorite;
    }

    public function setProbabilityFavorite(float $probabilityFavorite): static
    {
        $this->probabilityFavorite = $probabilityFavorite;

        return $this;
    }

    public function getConfidenceLevel(): ConfidenceLevel
    {
        return $this->confidenceLevel;
    }

    public function setConfidenceLevel(ConfidenceLevel $confidenceLevel): static
    {
        $this->confidenceLevel = $confidenceLevel;

        return $this;
    }

    public function getModelVersion(): string
    {
        return $this->modelVersion;
    }

    public function setModelVersion(string $modelVersion): static
    {
        $this->modelVersion = $modelVersion;

        return $this;
    }

    public function getComputedAt(): \DateTimeImmutable
    {
        return $this->computedAt;
    }

    public function setComputedAt(\DateTimeImmutable $computedAt): static
    {
        $this->computedAt = $computedAt;

        return $this;
    }

    public function getExplanationFactors(): array
    {
        return $this->explanationFactors;
    }

    public function setExplanationFactors(array $explanationFactors): static
    {
        $this->explanationFactors = $explanationFactors;

        return $this;
    }

    public function getRadarProfile(): array
    {
        return $this->radarProfile;
    }

    public function setRadarProfile(array $radarProfile): static
    {
        $this->radarProfile = $radarProfile;

        return $this;
    }

    public function getMarketOddsFavorite(): ?float
    {
        return $this->marketOddsFavorite;
    }

    public function setMarketOddsFavorite(?float $marketOddsFavorite): static
    {
        $this->marketOddsFavorite = $marketOddsFavorite;

        return $this;
    }

    public function getValueEdge(): ?float
    {
        return $this->valueEdge;
    }

    public function setValueEdge(?float $valueEdge): static
    {
        $this->valueEdge = $valueEdge;

        return $this;
    }

    public function getOddsCapturedAt(): ?\DateTimeImmutable
    {
        return $this->oddsCapturedAt;
    }

    public function setOddsCapturedAt(?\DateTimeImmutable $oddsCapturedAt): static
    {
        $this->oddsCapturedAt = $oddsCapturedAt;

        return $this;
    }
}
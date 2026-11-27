<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\TournamentDetail;
use App\Entity\Player;
use App\Entity\TennisMatch;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Calcule GET /api/tournaments/{name}. Voir Dto/TournamentDetail.php pour le
 * contexte produit.
 *
 * @implements ProviderInterface<TournamentDetail>
 */
final class TournamentDetailProvider implements ProviderInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): TournamentDetail
    {
        $requestedName = (string) ($uriVariables['name'] ?? '');
        $needle = self::normalize($requestedName);

        // Perf (13/10/2026) : avant, cette méthode chargeait TOUS les
        // TennisMatch de TOUTE la base (avec jointures playerA/playerB/
        // winner) à chaque appel, puis filtrait en PHP — un scan complet sur
        // CHAQUE visite de CHAQUE fiche tournoi, dont le coût grandissait
        // avec le volume total de matchs (toutes compétitions confondues),
        // pas avec la taille du tournoi consulté. Toujours pas de LIKE SQL
        // ici : les noms de tournoi viennent de sources externes
        // (LiveTennisAPI, cf. ml-service/import_upcoming_matches.py) et
        // varient légèrement en forme ("Roland-Garros" sur le badge d'accueil
        // vs "Roland Garros" éventuellement en base) — un WHERE SQL direct
        // devinerait un motif, risquant de rater des variantes. À la place :
        // une requête ultra légère ne ramène QUE les noms de tournoi
        // distincts (aucune jointure, aucune donnée de match), pour trouver
        // en PHP le ou les noms réels qui correspondent au nom demandé une
        // fois normalisés (comparaison identique à avant, donc aucun
        // changement de comportement) — puis UNE SEULE requête, filtrée en
        // SQL sur ce(s) nom(s) exact(s), ramène les matchs de ce tournoi
        // précis. Le coût ne dépend plus que du nombre de tournois distincts
        // (quelques dizaines) et de la taille du tournoi demandé.
        $distinctNames = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->select('DISTINCT m.tournamentName')
            ->getQuery()
            ->getSingleColumnResult();

        $matchingNames = array_values(array_filter(
            $distinctNames,
            static fn (string $name): bool => self::normalize($name) === $needle,
        ));

        if ([] === $matchingNames) {
            return new TournamentDetail(
                name: $requestedName,
                dateStart: null,
                dateEnd: null,
                surfaces: [],
                matchCount: 0,
                players: [],
                matches: [],
            );
        }

        /** @var TennisMatch[] $matches */
        $matches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('playerA', 'playerB', 'winner')
            ->join('m.playerA', 'playerA')
            ->join('m.playerB', 'playerB')
            ->leftJoin('m.winner', 'winner')
            ->andWhere('m.tournamentName IN (:names)')
            ->setParameter('names', $matchingNames)
            ->getQuery()
            ->getResult();

        usort($matches, static fn (TennisMatch $a, TennisMatch $b): int => $a->getScheduledAt() <=> $b->getScheduledAt());

        $surfaces = [];
        $playersById = [];
        $matchRows = [];

        foreach ($matches as $match) {
            $surfaceValue = $match->getSurface()->value;
            if (!in_array($surfaceValue, $surfaces, true)) {
                $surfaces[] = $surfaceValue;
            }

            foreach ([$match->getPlayerA(), $match->getPlayerB()] as $player) {
                $playersById[$player->getId()] ??= self::playerSummary($player);
            }

            $matchRows[] = [
                'id' => $match->getId(),
                'round' => $match->getRound(),
                'surface' => $surfaceValue,
                'scheduledAt' => $match->getScheduledAt()->format(\DATE_ATOM),
                'status' => $match->getStatus()->value,
                'scoreText' => $match->getScoreText(),
                'playerA' => self::playerSummary($match->getPlayerA()),
                'playerB' => self::playerSummary($match->getPlayerB()),
                'winnerId' => $match->getWinner()?->getId(),
            ];
        }

        // Nom affiché : la vraie valeur telle qu'importée (premier match
        // trouvé), pas le libellé générique du badge cliqué — toujours
        // disponible si matchCount > 0.
        $displayName = $matches !== [] ? $matches[0]->getTournamentName() : $requestedName;

        // Tri par classement (07/10/2026, refonte "plus premium" de la fiche
        // tournoi) : les joueurs les mieux classés d'abord plutôt que l'ordre
        // d'apparition dans les matchs (qui ne voulait rien dire). Un joueur
        // sans classement connu (atpWtaRank null) passe en dernier, jamais
        // mélangé au hasard parmi des classements réels.
        $players = array_values($playersById);
        usort(
            $players,
            static fn (array $a, array $b): int => ($a['atpWtaRank'] ?? \PHP_INT_MAX) <=> ($b['atpWtaRank'] ?? \PHP_INT_MAX),
        );

        return new TournamentDetail(
            name: $displayName,
            dateStart: $matches !== [] ? $matches[0]->getScheduledAt()->format(\DATE_ATOM) : null,
            dateEnd: $matches !== [] ? $matches[count($matches) - 1]->getScheduledAt()->format(\DATE_ATOM) : null,
            surfaces: $surfaces,
            matchCount: count($matches),
            players: $players,
            matches: $matchRows,
        );
    }

    // atpWtaRank/tour ajoutés (07/10/2026, refonte "plus premium") : la fiche
    // tournoi n'affichait jusqu'ici que nom/pays/photo pour chaque joueur
    // présent, alors que ces deux données existent déjà en base et sont
    // déjà publiques ailleurs (GET /api/players) — aucune donnée nouvelle
    // inventée, juste exposée ici aussi pour permettre un tri par
    // classement et un badge ATP/WTA sur chaque vignette joueur.
    private static function playerSummary(Player $player): array
    {
        return [
            'id' => $player->getId(),
            'fullName' => $player->getFullName(),
            'countryCode' => $player->getCountryCode(),
            'photoUrl' => $player->getPhotoUrl(),
            'atpWtaRank' => $player->getAtpWtaRank(),
            'tour' => $player->getTour(),
        ];
    }

    /** Minuscules, accents et ponctuation retirés — pour comparer "Roland-Garros" et "roland garros". */
    private static function normalize(string $value): string
    {
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT', $value) ?: $value;
        $lower = mb_strtolower($transliterated);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $lower) ?? $lower);
    }
}

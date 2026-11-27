<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\TournamentDetailProvider;

/**
 * GET /api/tournaments/{name} — fiche tournoi (demande CEO du 05/10/2026,
 * relayée par Meshach : "chaque tournois, détaillé sur tournois — date de
 * tournois, joueur qui s'y participe". Exemple donné : Roland-Garros).
 *
 * Il n'existe pas d'entité Tournament en base (TennisMatch::$tournamentName
 * est une simple chaîne, remplie telle quelle par ml-service/import_*.py à
 * partir du nom donné par la source externe) — cette ressource reconstruit
 * donc une "fiche tournoi" en agrégeant, à la volée, tous les TennisMatch
 * dont le nom de tournoi correspond (comparaison insensible à la casse et
 * aux accents/tirets, voir TournamentDetailProvider::normalize()) : dates,
 * surface, joueurs présents, liste des matchs. Volontairement PUBLIC (pas de
 * sécurité) : même donnée que celle déjà librement consultable sur /matchs.
 *
 * {name} peut ne correspondre à aucun match connu (ex. lien généré depuis un
 * badge de la page d'accueil pour un tournoi pas encore importé) : la
 * ressource renvoie alors un résultat avec matchCount=0 plutôt qu'une 404,
 * pour que le frontend affiche un état "pas encore de données" plutôt
 * qu'une page d'erreur.
 */
#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/tournaments/{name}',
            provider: TournamentDetailProvider::class,
        ),
    ],
)]
final class TournamentDetail
{
    /**
     * @param list<string> $surfaces
     * @param list<array{id: int, fullName: string, countryCode: ?string, photoUrl: ?string}> $players
     * @param list<array{id: int, round: string, surface: string, scheduledAt: string, status: string, scoreText: ?string, playerA: array, playerB: array, winnerId: ?int}> $matches
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $dateStart,
        public readonly ?string $dateEnd,
        public readonly array $surfaces,
        public readonly int $matchCount,
        public readonly array $players,
        public readonly array $matches,
    ) {
    }
}

<?php

namespace App\Dto;

/**
 * Un pronostic correct parmi les matchs terminés des 7 derniers jours
 * (cahier des charges : aucune donnée inventée, voir le docstring de
 * HomeStatsSummary). Simple objet imbriqué dans HomeStatsSummary::$recentWins
 * — pas une ApiResource à part entière, jamais exposé seul.
 *
 * Volontairement AUCUN champ issu de Prediction::$probabilityFavorite ici :
 * cette donnée reste réservée aux abonnés (voir la sécurité sur
 * Prediction::class) et ne doit jamais fuiter sur un endpoint public comme
 * /api/stats. $confidenceLevel (faible/moyen/élevé) est la seule information
 * de pronostic qu'on affiche librement ailleurs sur le site (aperçu gratuit
 * d'un match, voir Prediction.php) — même règle ici.
 */
final class WeeklyWin
{
    public function __construct(
        public readonly int $matchId,
        public readonly string $tournamentName,
        public readonly string $surface,
        public readonly string $winnerName,
        public readonly ?string $winnerPhotoUrl,
        public readonly ?string $winnerCountryCode,
        public readonly string $opponentName,
        public readonly ?string $scoreText,
        public readonly string $confidenceLevel,
    ) {
    }
}

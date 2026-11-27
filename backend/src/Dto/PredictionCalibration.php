<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\PredictionCalibrationProvider;

/**
 * GET /api/predictions/{id}/calibration — "historique du modèle" pour LE
 * bucket de probabilité correspondant à cette prédiction précise. Demande
 * CEO du 05/10/2026 (relayée par Meshach) : "Sur 1 284 matchs ayant reçu une
 * probabilité de 60-65 %, le joueur désigné favori a gagné X % des fois."
 *
 * Reprend volontairement le même calcul de bucket que
 * ModelReliabilityProvider (voir ce fichier, GET /api/model-reliability)
 * plutôt que de le factoriser dans un service partagé — même raisonnement
 * que pour AdminDashboardProvider::computeModelAccuracy() : dupliquer ce
 * calcul simple évite de risquer une régression sur /api/model-reliability
 * en le modifiant pour ce nouvel endpoint.
 *
 * Sécurité alignée sur Prediction::class (Get, analyse complète) : ce
 * chiffre n'a de sens qu'affiché à côté du reste de l'explication (radar,
 * facteurs), déjà réservée aux abonnés/admin — voir MatchDetailView.vue.
 */
#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/predictions/{id}/calibration',
            provider: PredictionCalibrationProvider::class,
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_USER') and user.hasActiveSubscription())",
            securityMessage: "Analyse complète réservée aux abonnés — voir la popup paywall (section 3.2.1).",
        ),
    ],
)]
final class PredictionCalibration
{
    public function __construct(
        public readonly string $rangeLabel,
        public readonly float $rangeMin,
        public readonly float $rangeMax,
        public readonly int $sampleSize,
        public readonly ?float $actualWinRate,
        public readonly ?float $predictedAvg,
    ) {
    }
}

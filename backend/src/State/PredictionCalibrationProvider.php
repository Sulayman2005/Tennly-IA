<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\PredictionCalibration;
use App\Entity\Enum\MatchStatus;
use App\Entity\Prediction;
use App\Entity\TennisMatch;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Calcule GET /api/predictions/{id}/calibration. Voir Dto/PredictionCalibration.php
 * pour le contexte produit et pourquoi ce calcul est dupliqué depuis
 * ModelReliabilityProvider plutôt que partagé dans un service commun.
 *
 * @implements ProviderInterface<PredictionCalibration>
 */
final class PredictionCalibrationProvider implements ProviderInterface
{
    // Mêmes bornes que ModelReliabilityProvider::CALIBRATION_BUCKETS — garder
    // les deux synchronisées si les tranches changent un jour.
    private const CALIBRATION_BUCKETS = [
        ['min' => 0.5, 'max' => 0.6, 'label' => '50-60 %'],
        ['min' => 0.6, 'max' => 0.7, 'label' => '60-70 %'],
        ['min' => 0.7, 'max' => 0.8, 'label' => '70-80 %'],
        ['min' => 0.8, 'max' => 0.9, 'label' => '80-90 %'],
        ['min' => 0.9, 'max' => 1.01, 'label' => '90-100 %'],
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PredictionCalibration
    {
        $prediction = $this->entityManager->getRepository(Prediction::class)->find($uriVariables['id'] ?? null);
        if (null === $prediction) {
            throw new NotFoundHttpException('Prédiction introuvable.');
        }

        $probability = $prediction->getProbabilityFavorite();
        $bucket = null;
        foreach (self::CALIBRATION_BUCKETS as $candidate) {
            if ($probability >= $candidate['min'] && $probability < $candidate['max']) {
                $bucket = $candidate;
                break;
            }
        }
        // Filet de sécurité : une probabilité valide (0-1) tombe toujours dans
        // une tranche ci-dessus (90-100 % couvre jusqu'à 1.01) — mais si une
        // donnée aberrante y échappait, on retombe sur la dernière tranche
        // plutôt que de planter la page avec une calibration introuvable.
        $bucket ??= self::CALIBRATION_BUCKETS[array_key_last(self::CALIBRATION_BUCKETS)];

        /** @var TennisMatch[] $finishedMatches */
        $finishedMatches = $this->entityManager
            ->getRepository(TennisMatch::class)
            ->createQueryBuilder('m')
            ->addSelect('prediction', 'favoritePlayer')
            ->join('m.prediction', 'prediction')
            ->join('prediction.favoritePlayer', 'favoritePlayer')
            ->andWhere('m.status = :finished')
            ->andWhere('m.winner IS NOT NULL')
            ->andWhere('prediction.probabilityFavorite >= :min')
            ->andWhere('prediction.probabilityFavorite < :max')
            ->setParameter('finished', MatchStatus::FINISHED)
            ->setParameter('min', $bucket['min'])
            ->setParameter('max', $bucket['max'])
            ->getQuery()
            ->getResult();

        $total = count($finishedMatches);
        $correct = 0;
        $probaSum = 0.0;
        foreach ($finishedMatches as $match) {
            $probaSum += $match->getPrediction()->getProbabilityFavorite();
            if ($match->getPrediction()->getFavoritePlayer() === $match->getWinner()) {
                ++$correct;
            }
        }

        return new PredictionCalibration(
            rangeLabel: $bucket['label'],
            rangeMin: $bucket['min'],
            rangeMax: min($bucket['max'], 1.0),
            sampleSize: $total,
            actualWinRate: $total > 0 ? round(($correct / $total) * 100, 1) : null,
            predictedAvg: $total > 0 ? round(($probaSum / $total) * 100, 1) : null,
        );
    }
}

<?php

namespace App\Controller;

use App\Entity\FreeTrialAssignment;
use App\Repository\FreeTrialAssignmentRepository;
use App\Repository\TennisMatchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * GET /api/free-sample-match — public, AUCUNE authentification requise
 * (contrairement à SetFreeSampleMatchController/ClearFreeSampleMatchController,
 * réservés à l'admin).
 *
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026,
 * demande explicite) : jusqu'ici UN SEUL match, désigné par un admin,
 * restait le même pour tout le monde. Désormais un admin construit un POOL
 * de matchs éligibles (TennisMatch::$freeSample, voir
 * AdminMatchAnalysisView.vue), et CHAQUE visiteur (même anonyme) se voit
 * tirer au sort, une seule fois, UN match dans ce pool — mémorisé côté
 * serveur via FreeTrialAssignment, identifié par le cookie anonyme
 * COOKIE_NAME ci-dessous (posé ici au tout premier appel, valable 1 an,
 * HttpOnly — jamais lu/écrit en JS). Rappeler cette route renvoie toujours
 * LE MÊME match pour ce visiteur, jamais un nouveau tirage : voir
 * FreeTrialVoter, qui lève le paywall sur Prediction::class uniquement pour
 * CE match précis et CE visiteur précis.
 *
 * Utilisé par la page d'accueil (HomeView.vue, lien discret du hero) et
 * indirectement par MatchCard.vue/MatchDetailView.vue (voir
 * stores/freeSample.js) pour savoir quel match afficher comme "Gratuit"
 * pour le visiteur courant — jamais tout le pool.
 *
 * Renvoie 404 (silencieux côté frontend) si le pool est vide — état normal
 * tant qu'un admin n'a désigné aucun match éligible.
 */
#[Route('/api/free-sample-match', name: 'get_free_sample_match', methods: ['GET'])]
final class GetFreeSampleMatchController extends AbstractController
{
    /**
     * Nom du cookie anonyme qui identifie un visiteur d'une visite à
     * l'autre — lu aussi par FreeTrialVoter pour savoir quel match débloquer
     * sur Prediction::class pour ce visiteur.
     */
    public const COOKIE_NAME = 'tennly_ft';

    private const COOKIE_LIFETIME_SECONDS = 60 * 60 * 24 * 365; // 1 an

    public function __construct(
        private readonly TennisMatchRepository $tennisMatchRepository,
        private readonly FreeTrialAssignmentRepository $freeTrialAssignmentRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $visitorToken = $request->cookies->get(self::COOKIE_NAME);
        $assignment = null;

        if (null !== $visitorToken && '' !== $visitorToken) {
            $assignment = $this->freeTrialAssignmentRepository->findByVisitorToken($visitorToken);
        }

        if (null === $assignment) {
            $eligibleMatches = $this->tennisMatchRepository->findBy(['freeSample' => true]);
            if ([] === $eligibleMatches) {
                return $this->json(['detail' => "Aucun match d'essai gratuit désigné."], Response::HTTP_NOT_FOUND);
            }

            // Nouveau visiteur (ou cookie dont l'assignation a disparu, ex.
            // suppression en cascade du match assigné — voir
            // FreeTrialAssignment::$match, onDelete CASCADE) : on réutilise
            // le token existant s'il y en avait un, sinon on en génère un,
            // puis on tire un match au hasard dans le pool — une seule fois
            // pour ce visiteur, jamais réassigné ensuite.
            if (null === $visitorToken || '' === $visitorToken) {
                $visitorToken = bin2hex(random_bytes(16));
            }

            $match = $eligibleMatches[array_rand($eligibleMatches)];

            $assignment = new FreeTrialAssignment();
            $assignment->setVisitorToken($visitorToken);
            $assignment->setMatch($match);
            $assignment->setAssignedAt(new \DateTimeImmutable());
            $this->entityManager->persist($assignment);
            $this->entityManager->flush();
        }

        $match = $assignment->getMatch();

        $response = $this->json([
            'id' => $match->getId(),
            'tournamentName' => $match->getTournamentName(),
            'round' => $match->getRound(),
            'playerA' => $match->getPlayerA()->getFullName(),
            'playerB' => $match->getPlayerB()->getFullName(),
        ]);

        $response->headers->setCookie(
            Cookie::create(self::COOKIE_NAME)
                ->withValue($assignment->getVisitorToken())
                ->withExpires(time() + self::COOKIE_LIFETIME_SECONDS)
                ->withPath('/')
                ->withSecure(true)
                ->withHttpOnly(true)
                ->withSameSite(Cookie::SAMESITE_LAX)
        );

        return $response;
    }
}

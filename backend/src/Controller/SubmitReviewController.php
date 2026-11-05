<?php

namespace App\Controller;

use App\Entity\Review;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/reviews — dépôt d'un avis public (section "Communauté",
 * HomeView.vue). Public (voir security.yaml, catch-all PUBLIC_ACCESS sur
 * /api) : n'importe quel visiteur peut déposer un avis, pas de compte
 * requis (décision produit du 04/11/2026). L'avis créé est TOUJOURS en
 * statut PENDING (voir Review::__construct) — impossible de le publier
 * directement depuis cet endpoint, même en essayant de forcer un champ
 * "status" dans le corps de la requête (ignoré ici, jamais lu).
 *
 * Anti-spam à deux niveaux :
 *  - rate-limiting par IP (voir RateLimitSubscriber, '/api/reviews' dans
 *    LIMITS) ;
 *  - honeypot ("website", voir $honeypot ci-dessous) : un champ caché côté
 *    formulaire que seul un bot remplit généralement. On renvoie le même
 *    succès générique sans rien enregistrer, pour ne pas révéler au bot
 *    qu'il a été détecté.
 */
#[Route('/api/reviews', name: 'submit_review', methods: ['POST'])]
final class SubmitReviewController extends AbstractController
{
    private const MIN_COMMENT_LENGTH = 10;
    private const MAX_COMMENT_LENGTH = 800;
    private const MAX_NAME_LENGTH = 80;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true) ?? [];

        // Honeypot : champ caché côté formulaire (voir HomeView.vue,
        // input "website" masqué hors écran) — un visiteur humain ne le
        // remplit jamais, un bot générique qui remplit tous les champs si.
        $honeypot = is_string($payload['website'] ?? null) ? trim($payload['website']) : '';
        if ('' !== $honeypot) {
            return $this->json(['detail' => 'Merci, ton avis a bien été envoyé. Il sera visible après validation.']);
        }

        $authorName = is_string($payload['authorName'] ?? null) ? trim($payload['authorName']) : '';
        $comment = is_string($payload['comment'] ?? null) ? trim($payload['comment']) : '';
        $rating = filter_var($payload['rating'] ?? null, FILTER_VALIDATE_INT);

        $errors = [];
        if ('' === $authorName) {
            $errors[] = 'Indique ton nom ou ton pseudo.';
        } elseif (mb_strlen($authorName) > self::MAX_NAME_LENGTH) {
            $errors[] = sprintf('Le nom ne peut pas dépasser %d caractères.', self::MAX_NAME_LENGTH);
        }
        if (false === $rating || $rating < 1 || $rating > 5) {
            $errors[] = 'La note doit être comprise entre 1 et 5 étoiles.';
        }
        if (mb_strlen($comment) < self::MIN_COMMENT_LENGTH) {
            $errors[] = sprintf('Ton avis doit faire au moins %d caractères.', self::MIN_COMMENT_LENGTH);
        } elseif (mb_strlen($comment) > self::MAX_COMMENT_LENGTH) {
            $errors[] = sprintf('Ton avis ne peut pas dépasser %d caractères.', self::MAX_COMMENT_LENGTH);
        }

        if ([] !== $errors) {
            return $this->json(['detail' => implode(' ', $errors)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $review = new Review();
        $review->setAuthorName($authorName);
        $review->setRating((int) $rating);
        $review->setComment($comment);

        $this->entityManager->persist($review);
        $this->entityManager->flush();

        return $this->json(
            ['detail' => 'Merci, ton avis a bien été envoyé. Il sera visible après validation.'],
            Response::HTTP_CREATED,
        );
    }
}

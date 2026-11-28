<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Enregistre les événements du tableau de bord admin (28/11/2026) : pages
 * vues, connexions et paiements démarrés / terminés. Voir la migration
 * Version20261128160000.
 *
 * Une statistique ne doit jamais casser le site : chaque écriture est
 * protégée, et une erreur est seulement journalisée.
 *
 * Vie privée : aucun cookie, aucune IP stockée. Un visiteur n'est compté
 * que par un hachage SHA-256 de son IP et de son navigateur, salé avec le
 * secret de l'application et la date du jour : on peut compter les
 * visiteurs uniques d'une journée, jamais suivre quelqu'un d'un jour à
 * l'autre.
 */
final class AnalyticsRecorder
{
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|preview|monitor|headless|lighthouse|curl|wget|python|httpclient/i';

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    public function recordPageView(Request $request, string $path, ?string $referrer): void
    {
        $userAgent = (string) $request->headers->get('User-Agent', '');
        if ('' === $userAgent || preg_match(self::BOT_PATTERN, $userAgent)) {
            return;
        }

        $path = '/'.ltrim(mb_substr(strtok($path, '?#') ?: '/', 0, 250), '/');
        if (str_starts_with($path, '/admin')) {
            return;
        }

        $referrerHost = null;
        if (is_string($referrer) && '' !== $referrer) {
            $host = parse_url($referrer, PHP_URL_HOST);
            if (is_string($host) && '' !== $host && !str_ends_with($host, 'tennly.fr')) {
                $referrerHost = mb_substr(preg_replace('/^www\./', '', strtolower($host)) ?? $host, 0, 250);
            }
        }

        $now = new \DateTimeImmutable();
        $day = $now->format('Y-m-d');
        $visitor = hash('sha256', $this->secret.'|'.$day.'|'.$request->getClientIp().'|'.$userAgent);

        $this->safely(fn () => $this->connection->insert('page_view', [
            'day' => $day,
            'path' => $path,
            'referrer_host' => $referrerHost,
            'visitor_hash' => $visitor,
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * Activité d'un compte connecté (28/11/2026) : une ligne par jour, avec
     * le nombre de pages vues et l'heure de la dernière. Sert au suivi des
     * comptes créateurs dans la page Statistiques.
     */
    public function recordUserActivity(User $user, string $path): void
    {
        if (str_starts_with($path, '/admin')) {
            return;
        }
        $now = new \DateTimeImmutable();
        $this->safely(fn () => $this->connection->executeStatement(
            'INSERT INTO user_activity (user_id, day, page_views, last_seen_at) VALUES (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE page_views = page_views + 1, last_seen_at = VALUES(last_seen_at)',
            [(string) $user->getId(), $now->format('Y-m-d'), $now->format('Y-m-d H:i:s')],
        ));
    }

    /** @param 'email'|'google'|'apple' $method */
    public function recordLogin(User $user, string $method): void
    {
        $this->safely(fn () => $this->connection->insert('login_event', [
            'user_id' => (string) $user->getId(),
            'method' => $method,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]));
    }

    public function recordCheckoutStarted(User $user, string $planCode): void
    {
        $this->safely(fn () => $this->connection->insert('checkout_attempt', [
            'user_id' => (string) $user->getId(),
            'plan_code' => mb_substr($planCode, 0, 50),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]));
    }

    /** Appelé quand Whop confirme l'abonnement : clôt les paiements en cours de cet utilisateur. */
    public function markCheckoutCompleted(User $user): void
    {
        $this->safely(fn () => $this->connection->executeStatement(
            'UPDATE checkout_attempt SET completed_at = ? WHERE user_id = ? AND completed_at IS NULL',
            [(new \DateTimeImmutable())->format('Y-m-d H:i:s'), (string) $user->getId()],
        ));
    }

    private function safely(callable $write): void
    {
        try {
            $write();
        } catch (\Throwable $e) {
            $this->logger->warning('Statistique non enregistrée : '.$e->getMessage());
        }
    }
}

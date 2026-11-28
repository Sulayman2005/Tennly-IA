<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * GET /api/admin/analytics — page « Statistiques » de l'admin
 * (AdminAnalyticsView.vue, 28/11/2026, demande du CEO) : visites, connexions,
 * inscriptions, paniers abandonnés et liste des e-mails inscrits, sur les
 * 30 derniers jours. Données enregistrées par App\Service\AnalyticsRecorder.
 */
#[Route('/api/admin/analytics', name: 'admin_analytics', methods: ['GET'])]
#[IsGranted('ROLE_ADMIN')]
final class AdminAnalyticsController extends AbstractController
{
    private const DAYS = 30;
    private const ACTIVE_STATUSES = "'active', 'trialing'";

    public function __construct(private readonly Connection $connection)
    {
    }

    public function __invoke(): JsonResponse
    {
        $today = new \DateTimeImmutable('today');
        $since = $today->modify('-'.(self::DAYS - 1).' days');
        $sinceDay = $since->format('Y-m-d');
        $sinceDateTime = $since->format('Y-m-d 00:00:00');

        // --- Une ligne par jour, jours vides compris (tracé continu).
        $daily = [];
        for ($d = $since; $d <= $today; $d = $d->modify('+1 day')) {
            $daily[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'views' => 0, 'visitors' => 0, 'logins' => 0, 'signups' => 0];
        }
        foreach ($this->rows('SELECT day AS d, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors FROM page_view WHERE day >= ? GROUP BY day', [$sinceDay]) as $r) {
            if (isset($daily[$r['d']])) {
                $daily[$r['d']]['views'] = (int) $r['views'];
                $daily[$r['d']]['visitors'] = (int) $r['visitors'];
            }
        }
        foreach ($this->rows('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM login_event WHERE created_at >= ? GROUP BY DATE(created_at)', [$sinceDateTime]) as $r) {
            if (isset($daily[$r['d']])) {
                $daily[$r['d']]['logins'] = (int) $r['n'];
            }
        }
        foreach ($this->rows('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM app_user WHERE created_at >= ? GROUP BY DATE(created_at)', [$sinceDateTime]) as $r) {
            if (isset($daily[$r['d']])) {
                $daily[$r['d']]['signups'] = (int) $r['n'];
            }
        }
        $daily = array_values($daily);

        // --- Pages les plus vues : /matchs/123 et /matchs/456 comptent ensemble.
        $pages = [];
        foreach ($this->rows('SELECT path, COUNT(*) AS n FROM page_view WHERE day >= ? GROUP BY path', [$sinceDay]) as $r) {
            $key = preg_replace('#/\d+(?=/|$)#', '/…', (string) $r['path']) ?? (string) $r['path'];
            $pages[$key] = ($pages[$key] ?? 0) + (int) $r['n'];
        }
        arsort($pages);
        $topPages = [];
        foreach (array_slice($pages, 0, 10, true) as $path => $n) {
            $topPages[] = ['path' => $path, 'views' => $n];
        }

        $topReferrers = array_map(
            static fn (array $r) => ['source' => $r['source'], 'views' => (int) $r['n']],
            $this->rows("SELECT COALESCE(referrer_host, 'Accès direct') AS source, COUNT(*) AS n FROM page_view WHERE day >= ? GROUP BY source ORDER BY n DESC LIMIT 10", [$sinceDay]),
        );

        $loginMethods = array_map(
            static fn (array $r) => ['method' => $r['method'], 'count' => (int) $r['n']],
            $this->rows('SELECT method, COUNT(*) AS n FROM login_event WHERE created_at >= ? GROUP BY method ORDER BY n DESC', [$sinceDateTime]),
        );

        // --- Paniers : démarrés, payés, abandonnés (pas payés après 1 h, et
        // toujours sans abonnement actif).
        $started = (int) $this->value('SELECT COUNT(*) FROM checkout_attempt WHERE created_at >= ?', [$sinceDateTime]);
        $completed = (int) $this->value('SELECT COUNT(*) FROM checkout_attempt WHERE created_at >= ? AND completed_at IS NOT NULL', [$sinceDateTime]);
        $abandoned = array_map(
            static fn (array $r) => [
                'email' => $r['email'],
                'firstName' => $r['first_name'],
                'lastName' => $r['last_name'],
                'planCode' => $r['plan_code'],
                'attempts' => (int) $r['attempts'],
                'lastAttemptAt' => $r['last_at'],
            ],
            $this->rows(
                'SELECT u.email, u.first_name, u.last_name, ca.plan_code, COUNT(*) AS attempts, MAX(ca.created_at) AS last_at
                 FROM checkout_attempt ca JOIN app_user u ON u.id = ca.user_id
                 WHERE ca.completed_at IS NULL AND ca.created_at >= ? AND ca.created_at < ?
                   AND NOT EXISTS (SELECT 1 FROM subscription s WHERE s.user_id = ca.user_id AND s.status IN ('.self::ACTIVE_STATUSES.'))
                 GROUP BY u.email, u.first_name, u.last_name, ca.plan_code
                 ORDER BY last_at DESC LIMIT 200',
                [$sinceDateTime, (new \DateTimeImmutable('-1 hour'))->format('Y-m-d H:i:s')],
            ),
        );

        // --- Tous les comptes, du plus récent au plus ancien.
        $users = array_map(
            static fn (array $r) => [
                'email' => $r['email'],
                'firstName' => $r['first_name'],
                'lastName' => $r['last_name'],
                'createdAt' => $r['created_at'],
                'plan' => $r['plan'],
            ],
            $this->rows(
                'SELECT u.email, u.first_name, u.last_name, u.created_at,
                   (SELECT p.name FROM subscription s JOIN plan p ON p.id = s.plan_id
                    WHERE s.user_id = u.id AND s.status IN ('.self::ACTIVE_STATUSES.')
                    ORDER BY s.created_at DESC LIMIT 1) AS plan
                 FROM app_user u ORDER BY u.created_at DESC LIMIT 5000',
            ),
        );

        // --- Comptes créateurs (28/11/2026) : accès offert = abonnement actif
        // sans paiement Whop. Connexions, jours actifs et pages vues sur 30 j.
        $creators = array_map(
            static fn (array $r) => [
                'email' => $r['email'],
                'firstName' => $r['first_name'],
                'lastName' => $r['last_name'],
                'plan' => $r['plan'],
                'accessUntil' => $r['access_until'],
                'logins' => (int) $r['logins'],
                'lastLogin' => $r['last_login'],
                'activeDays' => (int) $r['active_days'],
                'pageViews' => (int) $r['page_views'],
                'lastSeen' => $r['last_seen'],
            ],
            $this->rows(
                'SELECT u.email, u.first_name, u.last_name, p.name AS plan, s.current_period_end AS access_until,
                   (SELECT COUNT(*) FROM login_event le WHERE le.user_id = u.id AND le.created_at >= ?) AS logins,
                   (SELECT MAX(le.created_at) FROM login_event le WHERE le.user_id = u.id) AS last_login,
                   (SELECT COUNT(*) FROM user_activity ua WHERE ua.user_id = u.id AND ua.day >= ?) AS active_days,
                   (SELECT COALESCE(SUM(ua.page_views), 0) FROM user_activity ua WHERE ua.user_id = u.id AND ua.day >= ?) AS page_views,
                   (SELECT MAX(ua.last_seen_at) FROM user_activity ua WHERE ua.user_id = u.id) AS last_seen
                 FROM subscription s
                 JOIN app_user u ON u.id = s.user_id
                 JOIN plan p ON p.id = s.plan_id
                 WHERE s.whop_membership_id IS NULL AND s.status IN ('.self::ACTIVE_STATUSES.')
                   AND u.roles NOT LIKE \'%ROLE_ADMIN%\'
                 ORDER BY last_seen DESC',
                [$sinceDateTime, $sinceDay, $sinceDay],
            ),
        );

        $last7 = array_slice($daily, -7);
        $sum = static fn (array $rows, string $k) => array_sum(array_column($rows, $k));

        return $this->json([
            'days' => self::DAYS,
            'kpis' => [
                'views7' => $sum($last7, 'views'),
                'visitors7' => $sum($last7, 'visitors'),
                'logins7' => $sum($last7, 'logins'),
                'signups7' => $sum($last7, 'signups'),
                'usersTotal' => (int) $this->value('SELECT COUNT(*) FROM app_user'),
                'checkoutsStarted' => $started,
                'checkoutsCompleted' => $completed,
                'checkoutsAbandoned' => count($abandoned),
            ],
            'daily' => $daily,
            'topPages' => $topPages,
            'topReferrers' => $topReferrers,
            'loginMethods' => $loginMethods,
            'abandonedCheckouts' => $abandoned,
            'users' => $users,
            'creators' => $creators,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql, array $params = []): array
    {
        try {
            return $this->connection->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }
    }

    private function value(string $sql, array $params = []): mixed
    {
        try {
            return $this->connection->fetchOne($sql, $params) ?: 0;
        } catch (\Throwable) {
            return 0;
        }
    }
}

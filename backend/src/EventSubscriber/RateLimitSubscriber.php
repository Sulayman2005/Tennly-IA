<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Anti brute-force (13/10/2026, avant lancement) : limite le nombre de
 * tentatives par IP sur les quelques endpoints publics sensibles
 * (connexion, inscription, mot de passe oublié/réinitialisé). Avant ça,
 * rien ne limitait le nombre d'essais — un script pouvait tester des
 * milliers de mots de passe sur /api/login_check sans aucune limite.
 *
 * Implémentation volontairement simple (compteur dans cache.app, fenêtre
 * temporelle fixe) plutôt que le composant symfony/rate-limiter : ce
 * paquet n'est pas installé dans ce projet et l'ajouter demande de lancer
 * `composer require` sur le serveur (réseau + composer, indisponible
 * depuis l'environnement où ce fichier a été écrit) — à migrer vers
 * symfony/rate-limiter plus tard si besoin de règles plus fines, mais ceci
 * couvre déjà le risque principal sans dépendance supplémentaire.
 *
 * Important : l'IP retournée par Request::getClientIp() n'est fiable que
 * parce que `framework.trusted_proxies` est maintenant configuré (voir
 * framework.yaml) pour faire confiance à l'en-tête X-Forwarded-For envoyé
 * par Caddy — sans ça, toutes les requêtes semblent venir de la même IP
 * (celle du conteneur Caddy, voir les logs "172.18.0.2 - -" partout) et
 * cette limitation ne protégerait rien.
 */
final class RateLimitSubscriber implements EventSubscriberInterface
{
    /**
     * path => [tentatives max, fenêtre en secondes].
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const LIMITS = [
        '/api/login_check' => [10, 600],       // 10 essais / 10 min / IP
        '/api/register' => [5, 3600],          // 5 inscriptions / heure / IP
        '/api/auth/google' => [20, 600],       // connexion Google : 20 / 10 min / IP
        '/api/auth/apple' => [20, 600],        // connexion Apple : 20 / 10 min / IP
        '/api/forgot-password' => [5, 3600],   // 5 demandes / heure / IP
        '/api/reset-password' => [10, 3600],   // 10 essais / heure / IP
        // Avis clients (04/11/2026, voir SubmitReviewController) : public,
        // sans compte requis — complète le honeypot déjà en place côté
        // contrôleur contre un script qui enchaînerait les dépôts.
        '/api/reviews' => [5, 3600],           // 5 avis / heure / IP
    ];

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => 'onKernelRequest'];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        if (!isset(self::LIMITS[$path])) {
            return;
        }

        [$maxAttempts, $windowSeconds] = self::LIMITS[$path];

        // Une clé par fenêtre temporelle fixe (pas une vraie fenêtre
        // glissante) : simple et suffisant ici, l'imprécision aux bords de
        // fenêtre n'est pas un problème pour ce qu'on cherche à bloquer
        // (un script qui enchaîne des centaines de tentatives).
        $windowIndex = intdiv(time(), $windowSeconds);
        $ip = $request->getClientIp() ?? 'unknown';
        $cacheKey = sprintf('ratelimit_%s_%s_%d', md5($path), md5($ip), $windowIndex);

        $item = $this->cache->getItem($cacheKey);
        $attempts = $item->isHit() ? (int) $item->get() : 0;

        if ($attempts >= $maxAttempts) {
            $event->setResponse(new JsonResponse(
                ['detail' => 'Trop de tentatives, réessaie plus tard.'],
                Response::HTTP_TOO_MANY_REQUESTS,
            ));

            return;
        }

        // On incrémente à chaque passage ici (y compris les requêtes qui
        // échoueront ensuite pour d'autres raisons, ex. mauvais mot de
        // passe) : c'est justement le but, compter les TENTATIVES, pas
        // seulement les succès.
        $item->set($attempts + 1);
        $item->expiresAfter($windowSeconds);
        $this->cache->save($item);
    }
}

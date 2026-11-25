<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\SeoPageRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages de l'agent IA de référencement, rendues côté serveur (HTML complet
 * dès la première réponse) : Googlebot ET les robots IA (GPTBot,
 * OAI-SearchBot, ClaudeBot, PerplexityBot), qui n'exécutent pas le JS de la
 * SPA, lisent ainsi tout le contenu. Caddy route /analyses, /llms.txt et
 * /sitemap-analyses.xml vers le backend (voir Caddyfile).
 */
final class SeoPageController extends AbstractController
{
    private const PER_PAGE = 30;
    private const SITEMAP_MAX = 45000;
    private const LLMS_LATEST = 50;
    private const CACHE_SECONDS = 3600;

    public function __construct(private readonly SeoPageRepository $pages)
    {
    }

    #[Route('/analyses', name: 'seo_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $total = $this->pages->countIndexable();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        if ($page > $lastPage) {
            throw new NotFoundHttpException();
        }

        return $this->cached($this->render('seo/index.html.twig', [
            'pages' => $this->pages->findLatestIndexable(self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'page' => $page,
            'lastPage' => $lastPage,
        ]));
    }

    #[Route('/analyses/{slug}', name: 'seo_show', requirements: ['slug' => '[a-z0-9-]{1,190}'], methods: ['GET'])]
    public function show(string $slug): Response
    {
        $seoPage = $this->pages->findPublishedBySlug($slug) ?? throw new NotFoundHttpException();
        $response = $this->render('seo/show.html.twig', ['p' => $seoPage]);

        // Pas encore validée : visible pour la relecture, mais ni indexée ni
        // mise en cache (la validation doit prendre effet tout de suite).
        if (!$seoPage->isIndexable()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');

            return $response;
        }

        return $this->cached($response);
    }

    #[Route('/sitemap-analyses.xml', name: 'seo_sitemap', methods: ['GET'])]
    public function sitemap(): Response
    {
        $response = $this->render('seo/sitemap.xml.twig', [
            'pages' => $this->pages->findLatestIndexable(self::SITEMAP_MAX),
        ]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $this->cached($response);
    }

    /** Résumé du site pour les assistants IA (convention llms.txt). */
    #[Route('/llms.txt', name: 'seo_llms', methods: ['GET'])]
    public function llms(): Response
    {
        $response = $this->render('seo/llms.txt.twig', [
            'pages' => $this->pages->findLatestIndexable(self::LLMS_LATEST),
        ]);
        $response->headers->set('Content-Type', 'text/plain; charset=UTF-8');

        return $this->cached($response);
    }

    private function cached(Response $response): Response
    {
        $response->setPublic();
        $response->setMaxAge(self::CACHE_SECONDS);

        return $response;
    }
}

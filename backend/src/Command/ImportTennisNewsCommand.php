<?php

namespace App\Command;

use App\Entity\NewsArticle;
use App\Repository\NewsArticleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Page "Actualités" (06/11/2026, demande explicite : lien "Actualités" dans
 * le header à côté d'Analyse/Fiabilité, "l'actualité en général sur le
 * tennis", design premium) — JAMAIS d'article inventé, JAMAIS un article
 * recopié en entier (droit d'auteur) : on agrège titre + résumé + image +
 * date depuis de vrais flux RSS de médias reconnus, chaque carte renvoyant
 * ensuite vers l'article original (NewsArticle::$sourceUrl) pour le lire en
 * entier — exactement le même principe qu'un agrégateur d'actualités
 * légitime (Google Actualités, Flipboard...).
 *
 * Lancée chaque jour par cron (voir scripts/import_news_cron.sh), comme les
 * autres imports automatiques du projet (voir
 * scripts/import_matches_cron.sh) — un script shell appelle directement
 * cette commande dans le conteneur `app`, pas de tâche planifiée Symfony.
 *
 * Dédoublonnage par NewsArticle::$sourceUrl : un article déjà importé lors
 * d'une exécution précédente n'est jamais recréé, seul son contenu est
 * rafraîchi (titre/image/résumé peuvent légèrement bouger côté éditeur dans
 * les minutes qui suivent une publication).
 */
#[AsCommand(
    name: 'app:import-tennis-news',
    description: "Importe les dernières actualités tennis depuis des flux RSS publics (L'Équipe, Le Figaro, Le Monde, Le Parisien, 20 Minutes, RMC Sport, RFI, France Info). Option --check : teste chaque flux sans rien écrire en base.",
)]
final class ImportTennisNewsCommand extends Command
{
    /**
     * Un nom + une URL de flux par source. Chacune vérifiée manuellement
     * comme un vrai flux RSS actif avant d'être ajoutée ici (06/11/2026) —
     * jamais une URL de flux devinée au hasard. Un flux mort ou temporairement
     * inaccessible ne fait échouer l'import QUE pour cette source (voir
     * fetchFeed, appelée dans un try/catch par source dans execute()) : les
     * autres continuent de se mettre à jour normalement.
     */
    private const FEEDS = [
        ['name' => "L'Équipe", 'url' => 'https://dwh.lequipe.fr/api/edito/rss?path=/Tennis/'],
        ['name' => 'Le Figaro', 'url' => 'https://www.lefigaro.fr/rss/figaro_tennis.xml'],
        ['name' => 'RFI', 'url' => 'https://www.rfi.fr/fr/tag/tennis/rss'],
        ['name' => 'France Info', 'url' => 'https://www.franceinfo.fr/sports/tennis.rss'],
        // Sources ajoutées le 12/11/2026 (page "Actualités" plus à jour, demande
        // de Sulayman). Même principe : un flux qui ne répond pas (ou dont
        // l'adresse a changé) est simplement ignoré avec un avertissement, sans
        // bloquer les autres. Lancer `app:import-tennis-news --check` pour voir
        // en un coup d'œil quels flux répondent et leur article le plus récent.
        ['name' => 'Le Monde', 'url' => 'https://www.lemonde.fr/tennis/rss_full.xml'],
        ['name' => 'Le Parisien', 'url' => 'https://www.leparisien.fr/sports/tennis/rss.xml'],
        ['name' => '20 Minutes', 'url' => 'https://www.20minutes.fr/feeds/rss-tennis.xml'],
        ['name' => 'RMC Sport', 'url' => 'https://rmcsport.bfmtv.com/rss/tennis/'],
    ];

    /**
     * Au-delà de cette ancienneté (sur NewsArticle::$publishedAt), un
     * article est supprimé à chaque import — garde la page "actualités"
     * vraiment à l'actualité plutôt que de s'empiler indéfiniment, voir
     * purgeOldArticles() ci-dessous.
     */
    private const MAX_AGE_DAYS = 30;

    /**
     * Longueur maximale du résumé affiché (voir fetchFeed) — assez pour
     * donner un vrai aperçu sans jamais reproduire l'article complet.
     */
    private const EXCERPT_MAX_LENGTH = 220;

    /**
     * Nombre maximum d'articles par exécution pour lesquels on va chercher
     * l'image "aperçu" (balise Open Graph og:image, celle-là même que les
     * réseaux sociaux affichent quand on partage un lien) sur la page de
     * l'article, quand le flux RSS n'en fournit pas (Le Parisien, Le Figaro,
     * Le Monde — 12/11/2026). On ne garde que l'URL de l'image, jamais le
     * texte de l'article ; l'image reste hébergée chez l'éditeur. Le plafond
     * évite qu'un premier import de 100 articles ne dure trop longtemps :
     * le reste est complété aux exécutions suivantes (cron toutes les 2 h).
     */
    private const OG_IMAGE_MAX_PER_RUN = 60;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly EntityManagerInterface $entityManager,
        private readonly NewsArticleRepository $newsArticleRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('check', null, InputOption::VALUE_NONE, 'Teste chaque flux (réponse, nombre d\'articles, plus récent) sans rien écrire en base.');
    }

    /**
     * Diagnostic : pour chaque flux, indique s'il répond, combien d'articles
     * il contient et la date du plus récent. Aucune écriture en base.
     */
    private function checkFeeds(SymfonyStyle $io): int
    {
        $rows = [];
        foreach (self::FEEDS as $feed) {
            try {
                $items = $this->fetchFeed($feed['url']);
                if ([] === $items) {
                    $rows[] = [$feed['name'], 'VIDE / format inattendu', 0, '-'];
                    continue;
                }
                $newest = array_reduce(
                    $items,
                    static fn (?\DateTimeImmutable $c, array $i) => (null === $c || $i['publishedAt'] > $c) ? $i['publishedAt'] : $c,
                );
                $withImage = count(array_filter($items, static fn (array $i) => null !== $i['imageUrl']));
                $rows[] = [$feed['name'], 'OK', sprintf('%d (%d avec image)', count($items), $withImage), $newest->format('Y-m-d H:i')];
            } catch (\Throwable $e) {
                $rows[] = [$feed['name'], 'ERREUR : '.mb_substr($e->getMessage(), 0, 70), 0, '-'];
            }
        }
        $io->table(['Source', 'État', 'Articles', 'Plus récent'], $rows);

        return Command::SUCCESS;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('check')) {
            return $this->checkFeeds($io);
        }
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;

        // Constaté en production (06/11/2026, flux L'Équipe) : un flux RSS
        // peut lister deux fois la même URL dans la même exécution. Sans ce
        // suivi, les deux items créeraient chacun une NewsArticle avec le
        // même sourceUrl (ni l'un ni l'autre n'existe encore en base au
        // moment du findOneBy ci-dessous), et le flush() échouerait sur la
        // contrainte d'unicité — faisant perdre TOUT l'import, y compris les
        // autres flux déjà traités avec succès.
        $seenThisRun = [];
        $ogLookups = 0;

        foreach (self::FEEDS as $feed) {
            try {
                $items = $this->fetchFeed($feed['url']);
            } catch (\Throwable $e) {
                $io->warning(sprintf('Flux %s inaccessible (%s) — ignoré pour cet import.', $feed['name'], $e->getMessage()));
                continue;
            }

            foreach ($items as $item) {
                if (null === $item['sourceUrl'] || '' === $item['title']) {
                    ++$skipped;
                    continue;
                }

                if (isset($seenThisRun[$item['sourceUrl']])) {
                    ++$skipped;
                    continue;
                }
                $seenThisRun[$item['sourceUrl']] = true;

                $existing = $this->newsArticleRepository->findOneBy(['sourceUrl' => $item['sourceUrl']]);
                $article = $existing ?? new NewsArticle();

                $article->setTitle($item['title']);
                $article->setExcerpt($item['excerpt']);
                $article->setSourceName($feed['name']);
                $article->setSourceUrl($item['sourceUrl']);
                // Image du flux, sinon celle déjà connue, sinon (dans la limite du
                // plafond) l'image Open Graph de la page de l'article.
                $imageUrl = $item['imageUrl'] ?? $existing?->getImageUrl();
                if (null === $imageUrl && $ogLookups < self::OG_IMAGE_MAX_PER_RUN) {
                    ++$ogLookups;
                    $imageUrl = $this->fetchOgImage($item['sourceUrl']);
                }
                $article->setImageUrl($imageUrl);
                $article->setPublishedAt($item['publishedAt']);
                $article->setFetchedAt(new \DateTimeImmutable());

                if (null === $existing) {
                    $this->entityManager->persist($article);
                }

                // Flush PAR ARTICLE plutôt qu'un seul flush global à la fin :
                // si un article viole malgré tout la contrainte d'unicité
                // (ex. deux URLs complètes différentes mais identiques sur
                // leurs 255 premiers caractères — la longueur réellement
                // indexée en base, voir Version20261106000000), seul CET
                // article est ignoré ; les autres, de ce flux ou des
                // suivants, continuent d'être importés normalement.
                try {
                    $this->entityManager->flush();
                    if (null === $existing) {
                        ++$created;
                    } else {
                        ++$updated;
                    }
                } catch (\Throwable $e) {
                    // clear() détache tout pour repartir sur un EntityManager
                    // propre à l'item suivant plutôt que de risquer de
                    // continuer avec un UnitOfWork dans un état incertain
                    // après l'échec du flush.
                    $this->entityManager->clear();
                    ++$failed;
                    $io->warning(sprintf('Article ignoré (%s) : %s', $item['sourceUrl'], $e->getMessage()));
                }
            }
        }

        $removed = $this->purgeOldArticles();

        $io->success(sprintf(
            '%d nouvel(aux) article(s), %d mis à jour, %d ignoré(s), %d en échec, %d supprimé(s) (plus de %d jours).',
            $created,
            $updated,
            $skipped,
            $failed,
            $removed,
            self::MAX_AGE_DAYS,
        ));

        return Command::SUCCESS;
    }

    /**
     * @return array<int, array{title: string, excerpt: ?string, sourceUrl: ?string, imageUrl: ?string, publishedAt: \DateTimeImmutable}>
     */
    private function fetchFeed(string $url): array
    {
        $response = $this->httpClient->request('GET', $url, [
            'timeout' => 10,
            'headers' => ['User-Agent' => 'TennlyNewsBot/1.0 (+https://tennly.fr)'],
        ]);

        $xml = @simplexml_load_string($response->getContent());
        if (false === $xml || !isset($xml->channel->item)) {
            return [];
        }

        $items = [];
        foreach ($xml->channel->item as $entry) {
            // Espace de noms "media" (media:content / media:thumbnail,
            // utilisé par Le Figaro/RFI pour l'image) — 2e argument `true` :
            // 'media' est traité comme le PRÉFIXE déclaré dans le document
            // (xmlns:media="..."), pas comme une URI littérale.
            $media = $entry->children('media', true);
            $rawDescription = (string) $entry->description;

            $imageUrl = null;
            if (isset($entry->enclosure['url']) && '' !== (string) $entry->enclosure['url']) {
                $imageUrl = (string) $entry->enclosure['url'];
            } elseif (isset($media->content['url']) && '' !== (string) $media->content['url']) {
                $imageUrl = (string) $media->content['url'];
            } elseif (isset($media->thumbnail['url']) && '' !== (string) $media->thumbnail['url']) {
                $imageUrl = (string) $media->thumbnail['url'];
            } elseif (preg_match('/<img[^>]+src="([^"]+)"/i', $rawDescription, $m)) {
                // Repli (ex. L'Équipe) : la description CDATA contient elle-même
                // une balise <img> en tête — on récupère juste son URL, jamais
                // le HTML lui-même (strip_tags ci-dessous nettoie le texte).
                $imageUrl = $m[1];
            }

            $excerptText = trim(strip_tags($rawDescription));
            $excerptText = preg_replace('/\s+/', ' ', $excerptText) ?? $excerptText;
            if (mb_strlen($excerptText) > self::EXCERPT_MAX_LENGTH) {
                $excerptText = mb_substr($excerptText, 0, self::EXCERPT_MAX_LENGTH - 3).'...';
            }

            $pubDateRaw = trim((string) $entry->pubDate);
            try {
                $publishedAt = '' !== $pubDateRaw ? new \DateTimeImmutable($pubDateRaw) : new \DateTimeImmutable();
            } catch (\Throwable) {
                $publishedAt = new \DateTimeImmutable();
            }

            $items[] = [
                'title' => trim((string) $entry->title),
                'excerpt' => '' !== $excerptText ? $excerptText : null,
                'sourceUrl' => '' !== (string) $entry->link ? trim((string) $entry->link) : null,
                'imageUrl' => $imageUrl,
                'publishedAt' => $publishedAt,
            ];
        }

        return $items;
    }

    /**
     * Récupère l'URL de l'image d'aperçu (og:image, à défaut twitter:image)
     * d'une page d'article. Renvoie null au moindre souci (page inaccessible,
     * balise absente, URL invalide) : l'article garde alors son fond dégradé.
     */
    private function fetchOgImage(string $articleUrl): ?string
    {
        try {
            $response = $this->httpClient->request('GET', $articleUrl, [
                'timeout' => 6,
                'max_duration' => 10,
                'headers' => ['User-Agent' => 'TennlyNewsBot/1.0 (+https://tennly.fr)'],
            ]);
            $html = substr($response->getContent(), 0, 400000);
        } catch (\Throwable) {
            return null;
        }

        foreach (['og:image:secure_url', 'og:image', 'twitter:image'] as $property) {
            $quoted = preg_quote($property, '/');
            $patterns = [
                '/<meta[^>]+(?:property|name)=["\']'.$quoted.'["\'][^>]*content=["\']([^"\']+)["\']/i',
                '/<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']'.$quoted.'["\']/i',
            ];
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $html, $m)) {
                    $url = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
                    if (1 === preg_match('#^https?://#i', $url) && strlen($url) <= 1000) {
                        return $url;
                    }
                }
            }
        }

        return null;
    }

    private function purgeOldArticles(): int
    {
        $cutoff = (new \DateTimeImmutable())->modify(sprintf('-%d days', self::MAX_AGE_DAYS));

        $qb = $this->entityManager->createQueryBuilder();
        $qb->delete(NewsArticle::class, 'n')
            ->where('n.publishedAt < :cutoff')
            ->setParameter('cutoff', $cutoff);

        return (int) $qb->getQuery()->execute();
    }
}

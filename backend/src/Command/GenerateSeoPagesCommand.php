<?php

declare(strict_types=1);

namespace App\Command;

use Anthropic\Core\Exceptions\APIException;
use App\Entity\SeoPage;
use App\Seo\SeoGenerationException;
use App\Seo\SeoPageValidator;
use App\Seo\SeoPageWriter;
use App\Seo\SeoTopic;
use App\Seo\SeoTopicPlanner;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Agent IA de référencement (25/11/2026) : chaque jour, choisit des sujets
 * dans les vraies données (SeoTopicPlanner), les fait rédiger par Claude
 * (SeoPageWriter), vérifie chaque page (SeoPageValidator) et publie celles
 * qui passent sous /analyses/{slug}.
 *
 * Lancée par cron (scripts/generate_seo_pages_cron.sh). Sans danger à
 * relancer : un sujet déjà traité n'est jamais repris.
 *
 * Démarrage prudent : 3 pages par jour par défaut, et (si
 * SEO_AGENT_REQUIRE_APPROVAL est actif, ce qui est le cas par défaut) chaque
 * nouvelle page reste en noindex jusqu'à sa validation avec
 * app:seo-pages:review.
 *
 *   app:generate-seo-pages               3 pages (défaut)
 *   app:generate-seo-pages --limit=10
 *   app:generate-seo-pages --dry-run     liste les sujets, n'appelle pas l'IA
 */
#[AsCommand(
    name: 'app:generate-seo-pages',
    description: "Agent IA : rédige et publie les pages de référencement du jour à partir des données réelles.",
)]
final class GenerateSeoPagesCommand extends Command
{
    private const DEFAULT_LIMIT = 3;
    private const MAX_LIMIT = 50;
    private const ATTEMPTS_PER_TOPIC = 2;

    public function __construct(
        private readonly SeoTopicPlanner $planner,
        private readonly SeoPageWriter $writer,
        private readonly SeoPageValidator $validator,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly bool $requireApproval = true,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre de pages à créer', (string) self::DEFAULT_LIMIT)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, "Affiche les sujets choisis sans appeler l'IA ni rien écrire");
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $limit = filter_var($input->getOption('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_LIMIT]]);
        if (false === $limit) {
            $io->error(sprintf('--limit doit être un entier entre 1 et %d.', self::MAX_LIMIT));

            return Command::INVALID;
        }

        $topics = $this->planner->plan($limit);
        if ([] === $topics) {
            $io->success('Aucun nouveau sujet disponible aujourd\'hui.');

            return Command::SUCCESS;
        }

        if ($input->getOption('dry-run')) {
            $io->table(['Type', 'Sujet', 'Slug'], array_map(static fn (SeoTopic $t) => [$t->type, $t->brief, $t->slug], $topics));

            return Command::SUCCESS;
        }

        if (!$this->writer->isConfigured()) {
            $io->error('ANTHROPIC_API_KEY manquante : aucune page générée.');

            return Command::FAILURE;
        }

        $published = 0;
        $rejected = 0;
        $failed = 0;
        foreach ($topics as $topic) {
            $result = $this->processTopic($topic, $io);
            match ($result) {
                'published' => ++$published,
                'rejected' => ++$rejected,
                default => ++$failed,
            };
        }

        $io->success(sprintf('%d page(s) publiée(s), %d rejetée(s), %d en échec (seront retentées demain).', $published, $rejected, $failed));
        if ($this->requireApproval && $published > 0) {
            $io->note('Les nouvelles pages sont en noindex : relis-les puis valide-les avec app:seo-pages:review.');
        }

        return 0 === $published && $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /** @return 'published'|'rejected'|'failed' */
    private function processTopic(SeoTopic $topic, SymfonyStyle $io): string
    {
        $page = new SeoPage($topic->subjectKey, $topic->slug, $topic->type);
        $lastProblem = null;

        for ($attempt = 1; $attempt <= self::ATTEMPTS_PER_TOPIC; ++$attempt) {
            try {
                $content = $this->writer->write($topic, $lastProblem);
            } catch (APIException|SeoGenerationException $e) {
                // Erreur d'API (quota, surcharge…) : rien n'est enregistré,
                // le sujet sera repris au prochain passage.
                $this->logger->error('Agent SEO : génération impossible', ['subject' => $topic->subjectKey, 'error' => $e->getMessage()]);
                $io->warning(sprintf('%s : %s', $topic->subjectKey, $e->getMessage()));

                return 'failed';
            }

            $problems = $this->validator->validate($content, $topic->facts);
            if ([] === $problems) {
                $page->publish($content, $topic->facts, $topic->links, $this->writer->getModel(), !$this->requireApproval);
                $this->save($page);
                $io->writeln(sprintf('<info>✔</info> /analyses/%s%s', $topic->slug, $this->requireApproval ? ' (noindex, à valider)' : ''));

                return 'published';
            }
            $lastProblem = implode(' ; ', $problems);
        }

        $page->reject((string) $lastProblem, $topic->facts, $this->writer->getModel());
        $this->save($page);
        $io->writeln(sprintf('<comment>✘</comment> %s rejeté : %s', $topic->subjectKey, $lastProblem));

        return 'rejected';
    }

    private function save(SeoPage $page): void
    {
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }
}

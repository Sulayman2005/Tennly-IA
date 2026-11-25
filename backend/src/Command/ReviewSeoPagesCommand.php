<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\SeoPage;
use App\Repository\SeoPageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Relecture des pages de l'agent IA de référencement (25/11/2026).
 *
 * Tant qu'une page n'est pas validée, elle est servie en noindex et absente
 * de /analyses, du sitemap et de /llms.txt (voir SeoPage::isIndexable).
 *
 *   app:seo-pages:review                          liste les pages à relire
 *   app:seo-pages:review --approve slug-1 slug-2  valide ces pages
 *   app:seo-pages:review --approve --all          valide toutes les pages en attente
 *   app:seo-pages:review --withdraw slug-1        retire une page (404, sujet non repris)
 */
#[AsCommand(
    name: 'app:seo-pages:review',
    description: "Relecture des pages de l'agent IA : liste, valide (indexables) ou retire les pages en attente.",
)]
final class ReviewSeoPagesCommand extends Command
{
    private const BASE_URL = 'https://tennly.fr/analyses/';

    public function __construct(
        private readonly SeoPageRepository $pages,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slugs', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'Slugs des pages concernées')
            ->addOption('approve', null, InputOption::VALUE_NONE, 'Valide les pages : elles deviennent indexables')
            ->addOption('withdraw', null, InputOption::VALUE_NONE, 'Retire les pages du site (404)')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Avec --approve : toutes les pages en attente');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $approve = (bool) $input->getOption('approve');
        $withdraw = (bool) $input->getOption('withdraw');
        /** @var list<string> $slugs */
        $slugs = $input->getArgument('slugs');

        if ($approve && $withdraw) {
            $io->error('Choisis --approve ou --withdraw, pas les deux.');

            return Command::INVALID;
        }
        if (!$approve && !$withdraw) {
            return $this->listPending($io);
        }
        if ($input->getOption('all')) {
            if ($withdraw || [] !== $slugs) {
                $io->error('--all ne s\'utilise qu\'avec --approve, sans slug.');

                return Command::INVALID;
            }
            $slugs = array_map(static fn (SeoPage $p) => $p->getSlug(), $this->pages->findPendingReview());
        }
        if ([] === $slugs) {
            $io->warning('Aucune page indiquée.');

            return Command::INVALID;
        }

        return $this->apply($io, $slugs, $approve);
    }

    private function listPending(SymfonyStyle $io): int
    {
        $pending = $this->pages->findPendingReview();
        if ([] === $pending) {
            $io->success('Aucune page en attente de relecture.');

            return Command::SUCCESS;
        }

        $io->table(
            ['Publiée le', 'Titre', 'URL'],
            array_map(static fn (SeoPage $p) => [
                $p->getLastModified()->format('d/m/Y H:i'),
                $p->getTitle(),
                self::BASE_URL.$p->getSlug(),
            ], $pending),
        );
        $io->note('Pour valider : app:seo-pages:review --approve <slug>… ; pour retirer : --withdraw <slug>…');

        return Command::SUCCESS;
    }

    /** @param list<string> $slugs */
    private function apply(SymfonyStyle $io, array $slugs, bool $approve): int
    {
        $missing = [];
        foreach ($slugs as $slug) {
            $page = $this->pages->findOneBySlug($slug);
            if (null === $page || !$page->isPublished()) {
                $missing[] = $slug;
                continue;
            }
            $approve ? $page->approve() : $page->withdraw('Retirée après relecture.');
            $io->writeln(sprintf('%s %s', $approve ? '<info>✔ validée</info>' : '<comment>✘ retirée</comment>', self::BASE_URL.$slug));
        }
        $this->entityManager->flush();

        if ([] !== $missing) {
            $io->warning('Page(s) introuvable(s) ou déjà retirée(s) : '.implode(', ', $missing));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}

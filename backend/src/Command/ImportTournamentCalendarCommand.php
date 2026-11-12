<?php

namespace App\Command;

use App\Entity\TournamentCalendarEvent;
use App\Repository\TournamentCalendarEventRepository;
use App\Service\TournamentCalendarParser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Page « Joueurs et compétitions » (12/11/2026) : importe le calendrier des
 * grandes compétitions (4 Grands Chelems, 9 Masters 1000, ATP Finals) depuis
 * la page Wikipédia « <année> ATP Tour » (API MediaWiki publique, même
 * principe que l'import des photos de joueurs), pour l'année en cours ET la
 * suivante (le calendrier de l'année N+1 est publié dès l'automne).
 *
 * Garde-fous (jamais de donnée inventée, jamais de calendrier vidé par
 * erreur) :
 *  - une page injoignable ou introuvable est simplement ignorée ;
 *  - si le parseur trouve moins de MIN_EVENTS compétitions, le résultat est
 *    jugé suspect (la mise en page de la page a probablement changé) : rien
 *    n'est écrit, l'ancien contenu reste en base ;
 *  - seules les lignes terminées depuis plus de PURGE_AFTER_DAYS jours sont
 *    supprimées ; jamais un DELETE global.
 *
 * Utilisation :
 *   php bin/console app:import-tournament-calendar --dry-run   (affiche, n'écrit rien)
 *   php bin/console app:import-tournament-calendar              (import réel)
 *   php bin/console app:import-tournament-calendar --html-file=page.html --year=2027 --dry-run
 *
 * Lancée par cron (voir scripts/import_calendar_cron.sh).
 */
#[AsCommand(
    name: 'app:import-tournament-calendar',
    description: 'Importe le calendrier des grandes compétitions (Grands Chelems, Masters 1000, ATP Finals) depuis Wikipédia.',
)]
final class ImportTournamentCalendarCommand extends Command
{
    private const MIN_EVENTS = 10;
    private const PURGE_AFTER_DAYS = 30;
    private const API_URL = 'https://en.wikipedia.org/w/api.php';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly EntityManagerInterface $entityManager,
        private readonly TournamentCalendarEventRepository $repository,
        private readonly TournamentCalendarParser $parser,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, "Affiche ce qui serait importé sans rien écrire en base.")
            ->addOption('year', null, InputOption::VALUE_REQUIRED, "Une seule année (par défaut : l'année en cours et la suivante).")
            ->addOption('html-file', null, InputOption::VALUE_REQUIRED, 'Lit ce fichier HTML au lieu de Wikipédia (test hors ligne, nécessite --year).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $htmlFile = $input->getOption('html-file');
        $yearOption = $input->getOption('year');

        $thisYear = (int) (new \DateTimeImmutable())->format('Y');
        $years = null !== $yearOption ? [(int) $yearOption] : [$thisYear, $thisYear + 1];

        $created = 0;
        $updated = 0;

        foreach ($years as $year) {
            try {
                $html = null !== $htmlFile ? (string) file_get_contents((string) $htmlFile) : $this->fetchPage($year);
            } catch (\Throwable $e) {
                $io->warning(sprintf('%d : page inaccessible (%s) — ignorée.', $year, $e->getMessage()));
                continue;
            }
            if (null === $html || '' === $html) {
                $io->warning(sprintf('%d : page « %d ATP Tour » introuvable — ignorée.', $year, $year));
                continue;
            }

            $events = $this->parser->parse($html, $year);
            $io->section(sprintf('%d : %d compétition(s) trouvée(s)', $year, count($events)));
            $io->table(
                ['Slug', 'Nom', 'Surface', 'Catégorie', 'Début', 'Fin'],
                array_map(static fn (array $e): array => [
                    $e['slug'], $e['name'], $e['surface'], $e['category'],
                    $e['startDate']->format('Y-m-d'), $e['endDate']->format('Y-m-d'),
                ], array_values($events)),
            );

            if (count($events) < self::MIN_EVENTS) {
                $io->warning(sprintf(
                    '%d : seulement %d compétition(s) (minimum attendu %d) — résultat suspect, la mise en page de la source a peut-être changé. Rien n\'est enregistré pour cette année.',
                    $year,
                    count($events),
                    self::MIN_EVENTS,
                ));
                continue;
            }
            if ($dryRun) {
                continue;
            }

            foreach ($events as $e) {
                $existing = $this->repository->findOneBy(['slug' => $e['slug'], 'seasonYear' => $year]);
                $row = $existing ?? new TournamentCalendarEvent();
                $row->setSlug($e['slug'])
                    ->setSeasonYear($year)
                    ->setName($e['name'])
                    ->setPlace($e['place'])
                    ->setSurface($e['surface'])
                    ->setCategory($e['category'])
                    ->setStartDate($e['startDate'])
                    ->setEndDate($e['endDate'])
                    ->setFetchedAt(new \DateTimeImmutable());
                if (null === $existing) {
                    $this->entityManager->persist($row);
                    ++$created;
                } else {
                    ++$updated;
                }
            }
            $this->entityManager->flush();
        }

        if ($dryRun) {
            $io->note('Mode --dry-run : rien n\'a été écrit en base.');

            return Command::SUCCESS;
        }

        $removed = $this->purgeFinished();
        $io->success(sprintf('%d créée(s), %d mise(s) à jour, %d supprimée(s) (terminées depuis plus de %d jours).', $created, $updated, $removed, self::PURGE_AFTER_DAYS));

        return Command::SUCCESS;
    }

    private function fetchPage(int $year): ?string
    {
        $response = $this->httpClient->request('GET', self::API_URL, [
            'timeout' => 20,
            'headers' => ['User-Agent' => 'TennlyCalendarBot/1.0 (+https://tennly.fr)'],
            'query' => [
                'action' => 'parse',
                'page' => sprintf('%d_ATP_Tour', $year),
                'prop' => 'text',
                'format' => 'json',
                'formatversion' => 2,
                'redirects' => 1,
            ],
        ]);
        $data = $response->toArray(false);

        $text = $data['parse']['text'] ?? null;

        return is_string($text) ? $text : null;
    }

    private function purgeFinished(): int
    {
        $cutoff = (new \DateTimeImmutable('today'))->modify(sprintf('-%d days', self::PURGE_AFTER_DAYS));

        $qb = $this->entityManager->createQueryBuilder();
        $qb->delete(TournamentCalendarEvent::class, 'c')
            ->where('c.endDate < :cutoff')
            ->setParameter('cutoff', $cutoff, \Doctrine\DBAL\Types\Types::DATE_IMMUTABLE);

        return (int) $qb->getQuery()->execute();
    }
}

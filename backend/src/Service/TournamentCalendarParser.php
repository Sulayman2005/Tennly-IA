<?php

namespace App\Service;

/**
 * Lit le tableau « Schedule » de la page Wikipédia « <année> ATP Tour »
 * (HTML rendu, obtenu via l'API MediaWiki — voir
 * App\Command\ImportTournamentCalendarCommand) et en extrait les grandes
 * compétitions : 4 Grands Chelems, 9 Masters 1000 et ATP Finals.
 *
 * Aucune donnée inventée : une compétition n'est retournée que si sa ligne
 * est réellement trouvée dans la page, avec une date de semaine lisible.
 * Sinon elle est simplement absente du résultat (jamais d'estimation).
 *
 * Format attendu de la page (constaté sur « 2026 ATP Tour ») : une table par
 * mois ; 1re colonne « Week » = lundi de la semaine de début (« 6 Apr ») ou
 * deux lundis pour un tournoi de deux semaines (« 19 Jan / 26 Jan »), avec
 * rowspan quand plusieurs tournois partagent la même semaine ; puis le nom du
 * tournoi, la catégorie (« Grand Slam », « ATP 1000 », « ATP Finals ») et la
 * surface (« Hard », « Clay (red) », « Grass », « Hard (i) »). Le parseur ne
 * dépend pas de l'index exact des colonnes : il hérite de la dernière semaine
 * vue quand une ligne n'a pas de cellule « Week ».
 *
 * La date de fin affichée = dernier lundi + 6 jours (dimanche de la dernière
 * semaine) : la page ne donne que des semaines, pas des jours de finale.
 */
final class TournamentCalendarParser
{
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /**
     * slug => [alias (regex sur la cellule « tournoi »), nom affiché, lieu,
     * surface par défaut, catégorie]. Le nom affiché est celui du site
     * (français), pas celui de Wikipédia (« French Open » → Roland-Garros).
     */
    public const TARGETS = [
        'australian-open' => ['/Australian Open/i', 'Australian Open', 'Melbourne · Australie', 'dur', 'grand_slam'],
        'indian-wells' => ['/Indian Wells|BNP Paribas/i', 'Indian Wells', 'Californie · États-Unis', 'dur', 'masters_1000'],
        'miami' => ['/Miami Open/i', 'Miami', 'Floride · États-Unis', 'dur', 'masters_1000'],
        'monte-carlo' => ['/Monte[\s\-]?Carlo/i', 'Monte-Carlo', 'Monaco', 'terre_battue', 'masters_1000'],
        'madrid' => ['/Madrid Open/i', 'Madrid', 'Espagne', 'terre_battue', 'masters_1000'],
        'rome' => ['/Italian Open|Internazionali/i', 'Rome', 'Italie', 'terre_battue', 'masters_1000'],
        'roland-garros' => ['/French Open|Roland[\s\-]?Garros/i', 'Roland-Garros', 'Paris · France', 'terre_battue', 'grand_slam'],
        'wimbledon' => ['/Wimbledon/i', 'Wimbledon', 'Londres · Angleterre', 'gazon', 'grand_slam'],
        'canada' => ['/Canada Open|Canadian Open|National Bank Open/i', 'Canada', 'Toronto / Montréal · Canada', 'dur', 'masters_1000'],
        'cincinnati' => ['/Cincinnati/i', 'Cincinnati', 'Ohio · États-Unis', 'dur', 'masters_1000'],
        'us-open' => ['/\bU\.?S\.? Open\b/i', 'US Open', 'New York · États-Unis', 'dur', 'grand_slam'],
        'shanghai' => ['/Shanghai/i', 'Shanghai', 'Chine', 'dur', 'masters_1000'],
        'paris' => ['/Paris Masters|Rolex Paris/i', 'Paris', 'France', 'indoor', 'masters_1000'],
        'atp-finals' => ['/(?<!Next Gen )(Nitto )?ATP Finals/i', 'Nitto ATP Finals', 'Turin · Italie', 'indoor', 'atp_finals'],
    ];

    private const CATEGORY_HINT = '/Grand Slam|1000|ATP Finals|Masters/i';

    /**
     * @return array<string, array{slug: string, name: string, place: string, surface: string, category: string, startDate: \DateTimeImmutable, endDate: \DateTimeImmutable}>
     */
    public function parse(string $html, int $year): array
    {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($doc);

        foreach (iterator_to_array($xpath->query('//br') ?: []) as $br) {
            $br->parentNode?->replaceChild($doc->createTextNode(' | '), $br);
        }

        $found = [];
        $tables = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " wikitable ")]');
        foreach ($tables ?: [] as $table) {
            $weekDates = [];
            foreach ($xpath->query('.//tr', $table) ?: [] as $tr) {
                $cells = [];
                $hasTd = false;
                foreach ($xpath->query('./td|./th', $tr) ?: [] as $cell) {
                    if ('td' === $cell->nodeName) {
                        $hasTd = true;
                    }
                    $cells[] = $this->clean($cell->textContent);
                }
                if (!$hasTd || [] === $cells) {
                    continue;
                }

                $rest = $cells;
                $firstDates = $this->extractDates($cells[0]);
                if ([] !== $firstDates && $this->isOnlyDates($cells[0])) {
                    $weekDates = $firstDates;
                    $rest = array_slice($cells, 1);
                }
                if ([] === $weekDates || [] === $rest) {
                    continue;
                }

                $tournamentCell = $rest[0];
                $head = implode(' ', array_slice($rest, 0, 2));
                if (1 !== preg_match(self::CATEGORY_HINT, $head)) {
                    continue;
                }

                foreach (self::TARGETS as $slug => [$alias, $name, $place, $defaultSurface, $category]) {
                    if (isset($found[$slug]) || 1 !== preg_match($alias, $tournamentCell)) {
                        continue;
                    }
                    $range = $this->toRange($weekDates, $year);
                    if (null === $range) {
                        continue;
                    }
                    $found[$slug] = [
                        'slug' => $slug,
                        'name' => $name,
                        'place' => $place,
                        'surface' => $this->detectSurface($head) ?? $defaultSurface,
                        'category' => $category,
                        'startDate' => $range[0],
                        'endDate' => $range[1],
                    ];
                    break;
                }
            }
        }

        uasort($found, static fn (array $a, array $b): int => $a['startDate'] <=> $b['startDate']);

        return $found;
    }

    private function clean(string $text): string
    {
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/\[[0-9a-z]{1,3}\]/i', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * @return list<array{0: int, 1: int}> [mois, jour]
     */
    private function extractDates(string $text): array
    {
        $months = 'Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec';
        $out = [];
        if (preg_match_all('/\b(\d{1,2})\s+('.$months.')[a-z]*\b/i', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $out[] = [self::MONTHS[strtolower(substr($hit[2], 0, 3))], (int) $hit[1]];
            }

            return $out;
        }
        if (preg_match_all('/\b('.$months.')[a-z]*\s+(\d{1,2})\b/i', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $out[] = [self::MONTHS[strtolower(substr($hit[1], 0, 3))], (int) $hit[2]];
            }
        }

        return $out;
    }

    private function isOnlyDates(string $text): bool
    {
        $months = 'Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec';
        $left = preg_replace('/\b\d{1,2}\s+(?:'.$months.')[a-z]*\b/i', '', $text) ?? $text;
        $left = preg_replace('/\b(?:'.$months.')[a-z]*\s+\d{1,2}\b/i', '', $left) ?? $left;

        return '' === trim(preg_replace('/[\s\/|–—\-&,]+/u', '', $left) ?? $left);
    }

    private function detectSurface(string $text): ?string
    {
        if (1 !== preg_match('/\b(Hard|Clay|Grass|Carpet)\b(\s*\(\s*(i|indoor)\s*\))?/i', $text, $m)) {
            return null;
        }

        return match (strtolower($m[1])) {
            'hard' => isset($m[2]) && '' !== $m[2] ? 'indoor' : 'dur',
            'clay' => 'terre_battue',
            'grass' => 'gazon',
            default => 'indoor',
        };
    }

    /**
     * @param list<array{0: int, 1: int}> $dates
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     */
    private function toRange(array $dates, int $year): ?array
    {
        $days = [];
        foreach ($dates as [$month, $day]) {
            if (!checkdate($month, $day, $year)) {
                return null;
            }
            $days[] = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
        }
        if ([] === $days) {
            return null;
        }
        sort($days);

        return [$days[0], end($days)->modify('+6 days')];
    }
}

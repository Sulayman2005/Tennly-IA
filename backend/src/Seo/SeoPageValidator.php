<?php

declare(strict_types=1);

namespace App\Seo;

/**
 * Garde-fou avant publication. Une page n'est publiée que si :
 *  - elle a la structure attendue (title/meta/sections/FAQ, longueur) ;
 *  - chaque nombre qu'elle cite figure dans les faits fournis (pas de
 *    chiffre inventé ni recalculé — principe « aucune donnée inventée ») ;
 *  - elle ne contient aucune formule d'incitation au pari (jeu responsable).
 */
final class SeoPageValidator
{
    private const MIN_WORDS = 350;
    private const MIN_SECTIONS = 3;
    private const MIN_FAQ = 3;
    private const TITLE_MAX = 70;
    private const META_MIN = 70;
    private const META_MAX = 170;

    /** Petits entiers (« 3 sets », « 5 derniers matchs ») toujours permis. */
    private const FREE_INTEGER_MAX = 10;
    /** Catégories de tournois (« Masters 1000 », « ATP 500 »). */
    private const ALWAYS_ALLOWED = ['250', '500', '1000'];

    private const FORBIDDEN = [
        '/\bparis?\s+s[ûu]rs?\b/iu',
        '/\bcoups?\s+s[ûu]rs?\b/iu',
        '/\bgains?\s+assur[ée]s?\b/iu',
        '/\bvictoires?\s+assur[ée]e?s?\b/iu',
        '/\bgaranti(e|es|s)?\b/iu',
        '/\bmiser\b/iu',
        '/\bbankroll\b/iu',
        '/\bargent\s+facile\b/iu',
    ];

    /**
     * @param array{title: string, metaDescription: string, h1: string, intro: string, sections: list<array{heading: string, paragraphs: list<string>}>, faq: list<array{question: string, answer: string}>} $page
     * @param array<string, mixed> $facts
     *
     * @return list<string> problèmes trouvés (vide = publiable)
     */
    public function validate(array $page, array $facts): array
    {
        $problems = [];

        if ('' === $page['title'] || mb_strlen($page['title']) > self::TITLE_MAX) {
            $problems[] = sprintf('title vide ou trop long (%d caractères, max %d)', mb_strlen($page['title']), self::TITLE_MAX);
        }
        $metaLength = mb_strlen($page['metaDescription']);
        if ($metaLength < self::META_MIN || $metaLength > self::META_MAX) {
            $problems[] = sprintf('metaDescription de %d caractères (attendu %d à %d)', $metaLength, self::META_MIN, self::META_MAX);
        }
        if ('' === $page['h1'] || '' === $page['intro']) {
            $problems[] = 'h1 ou intro vide';
        }
        $fullSections = array_filter($page['sections'], static fn (array $s) => '' !== $s['heading'] && [] !== $s['paragraphs']);
        if (count($fullSections) < self::MIN_SECTIONS) {
            $problems[] = sprintf('%d section(s) complète(s), minimum %d', count($fullSections), self::MIN_SECTIONS);
        }
        $fullFaq = array_filter($page['faq'], static fn (array $f) => '' !== $f['question'] && '' !== $f['answer']);
        if (count($fullFaq) < self::MIN_FAQ) {
            $problems[] = sprintf('%d question(s) de FAQ, minimum %d', count($fullFaq), self::MIN_FAQ);
        }

        $text = self::allText($page);
        $words = count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($words < self::MIN_WORDS) {
            $problems[] = sprintf('%d mots, minimum %d', $words, self::MIN_WORDS);
        }

        foreach (self::FORBIDDEN as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $problems[] = sprintf('formule interdite (jeu responsable) : « %s »', $m[0]);
            }
        }

        $unknown = $this->unknownNumbers($text, $facts);
        if ([] !== $unknown) {
            $problems[] = 'nombres absents des faits : '.implode(', ', array_slice($unknown, 0, 10));
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $facts
     *
     * @return list<string>
     */
    public function unknownNumbers(string $text, array $facts): array
    {
        $allowed = array_fill_keys(self::ALWAYS_ALLOWED, true);
        $factsText = json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        foreach (self::numbers($factsText) as $n) {
            $allowed[$n] = true;
        }

        $unknown = [];
        foreach (self::numbers($text) as $n) {
            $isSmallInteger = ctype_digit($n) && (int) $n <= self::FREE_INTEGER_MAX;
            if (!$isSmallInteger && !isset($allowed[$n])) {
                $unknown[$n] = $n;
            }
        }

        return array_values($unknown);
    }

    /** @return list<string> nombres normalisés (« 2 012 » → 2012, « 64,2 » → 64.2) */
    private static function numbers(string $text): array
    {
        // Espaces de milliers à la française (espace, insécable, fine insécable).
        $text = preg_replace('/(?<=\d)[ \x{00A0}\x{202F}](?=\d{3}\b)/u', '', $text) ?? $text;
        preg_match_all('/\d+(?:[.,]\d+)?/', $text, $matches);

        return array_map(static function (string $raw): string {
            $n = str_replace(',', '.', $raw);
            if (str_contains($n, '.')) {
                $n = rtrim(rtrim($n, '0'), '.');
            }

            return preg_replace('/^0+(?=\d)/', '', $n) ?? $n;
        }, $matches[0]);
    }

    private static function allText(array $page): string
    {
        $parts = [$page['title'], $page['metaDescription'], $page['h1'], $page['intro']];
        foreach ($page['sections'] as $section) {
            $parts[] = $section['heading'];
            array_push($parts, ...$section['paragraphs']);
        }
        foreach ($page['faq'] as $item) {
            $parts[] = $item['question'];
            $parts[] = $item['answer'];
        }

        return implode("\n", $parts);
    }
}

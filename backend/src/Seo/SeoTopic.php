<?php

declare(strict_types=1);

namespace App\Seo;

/**
 * Un sujet de page choisi par SeoTopicPlanner : tout ce dont l'agent a besoin
 * pour rédiger, et rien d'autre. $facts ne contient que des données réelles
 * (et publiques : jamais l'analyse détaillée réservée aux abonnés).
 */
final class SeoTopic
{
    /**
     * @param array<string, mixed>               $facts
     * @param list<array{label: string, url: string}> $links
     */
    public function __construct(
        public readonly string $type,
        public readonly string $subjectKey,
        public readonly string $slug,
        public readonly string $brief,
        public readonly array $facts,
        public readonly array $links,
    ) {
    }
}

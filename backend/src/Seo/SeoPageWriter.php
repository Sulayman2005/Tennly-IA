<?php

declare(strict_types=1);

namespace App\Seo;

use Anthropic\Client;

/**
 * Rédacteur de l'agent : envoie un sujet (et ses seuls faits réels) à Claude
 * et récupère une page structurée (JSON imposé par output_config.format).
 *
 * La page est demandée en texte brut découpé en sections/paragraphes, jamais
 * en HTML : le gabarit Twig échappe tout, donc rien de ce que renvoie le
 * modèle ne peut injecter de balise dans le site.
 */
final class SeoPageWriter
{
    private const MAX_TOKENS = 16000;

    private const SYSTEM_PROMPT = <<<'PROMPT'
        Tu es le rédacteur de Tennly (tennly.fr), un site français d'analyse des matchs ATP et WTA.
        Tu écris des pages destinées à la fois aux lecteurs, à Google et aux assistants IA (ChatGPT, Perplexity, Claude) qui citent des sources.

        Règles absolues :
        - N'utilise QUE les faits fournis en JSON. N'ajoute aucun fait extérieur (palmarès, blessures, déclarations, titres, âge calculé, etc.), même si tu crois le connaître.
        - Recopie les nombres exactement tels qu'ils figurent dans les faits. Ne fais aucun calcul (pas de différence d'Elo, pas de pourcentage, pas de bilan chiffré recalculé). Si tu veux comparer, utilise des mots (« plus élevé », « nettement au-dessus »).
        - Ne désigne jamais de vainqueur probable et ne donne aucune probabilité : elles sont réservées aux abonnés sur la fiche match.
        - Jeu responsable : aucune incitation à parier, aucune promesse de gain, aucun « pari sûr » ni « coup sûr », aucun conseil de mise.
        - Si une information manque dans les faits, n'en parle pas plutôt que de l'inventer.
        - L'Elo est une note de niveau calculée par Tennly sur l'historique réel des matchs, par surface ; tu peux l'expliquer en une phrase.

        Style :
        - Français naturel et précis, tutoiement quand tu t'adresses au lecteur, pas de superlatifs creux ni de remplissage.
        - Commence par répondre directement à la question que se pose le lecteur (format « réponse d'abord », facile à citer pour une IA).
        - title : 45 à 65 caractères, avec le nom du ou des joueurs / du tournoi. metaDescription : 120 à 155 caractères.
        - intro : 2 à 3 phrases qui résument l'essentiel.
        - sections : 3 à 5 sections, chacune avec un intitulé clair et 1 à 3 paragraphes ; 450 à 800 mots au total.
        - faq : 3 à 5 questions que les gens tapent réellement dans Google, avec des réponses courtes tirées des faits.
        PROMPT;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $effort = 'medium',
    ) {
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return '' !== trim((string) $this->apiKey);
    }

    /**
     * @return array{title: string, metaDescription: string, h1: string, intro: string, sections: list<array{heading: string, paragraphs: list<string>}>, faq: list<array{question: string, answer: string}>}
     *
     * @throws SeoGenerationException quand la réponse est inexploitable
     */
    public function write(SeoTopic $topic, ?string $previousRejection = null): array
    {
        $userPrompt = "Sujet : {$topic->brief}\n\nFaits (seule source autorisée) :\n"
            .json_encode($topic->facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (null !== $previousRejection) {
            $userPrompt .= "\n\nUne première version a été refusée pour cette raison : {$previousRejection}\nCorrige ce point.";
        }

        $client = new Client(apiKey: $this->apiKey);
        $message = $client->messages->create(
            model: $this->model,
            maxTokens: self::MAX_TOKENS,
            system: self::SYSTEM_PROMPT,
            messages: [['role' => 'user', 'content' => $userPrompt]],
            outputConfig: [
                'effort' => $this->effort,
                'format' => ['type' => 'json_schema', 'schema' => self::schema()],
            ],
        );

        if ('refusal' === $message->stopReason) {
            throw new SeoGenerationException('Le modèle a refusé de rédiger ce sujet.');
        }
        if ('max_tokens' === $message->stopReason) {
            throw new SeoGenerationException('Réponse tronquée (max_tokens atteint).');
        }

        foreach ($message->content as $block) {
            if ('text' !== $block->type) {
                continue;
            }
            $data = json_decode($block->text, true);
            if (!is_array($data)) {
                throw new SeoGenerationException('Réponse JSON illisible.');
            }

            return self::normalize($data);
        }

        throw new SeoGenerationException('Aucun texte dans la réponse.');
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $string = ['type' => 'string'];

        return [
            'type' => 'object',
            'properties' => [
                'title' => $string,
                'metaDescription' => $string,
                'h1' => $string,
                'intro' => $string,
                'sections' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'heading' => $string,
                            'paragraphs' => ['type' => 'array', 'items' => $string],
                        ],
                        'required' => ['heading', 'paragraphs'],
                        'additionalProperties' => false,
                    ],
                ],
                'faq' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['question' => $string, 'answer' => $string],
                        'required' => ['question', 'answer'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['title', 'metaDescription', 'h1', 'intro', 'sections', 'faq'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Ne fait confiance qu'aux champs attendus, réduits à du texte brut.
     *
     * @param array<mixed> $data
     */
    private static function normalize(array $data): array
    {
        $text = static fn (mixed $v): string => trim(strip_tags(is_string($v) ? $v : ''));

        $sections = [];
        foreach (is_array($data['sections'] ?? null) ? $data['sections'] : [] as $section) {
            $paragraphs = array_values(array_filter(array_map($text, (array) ($section['paragraphs'] ?? []))));
            $sections[] = ['heading' => $text($section['heading'] ?? ''), 'paragraphs' => $paragraphs];
        }

        $faq = [];
        foreach (is_array($data['faq'] ?? null) ? $data['faq'] : [] as $item) {
            $faq[] = ['question' => $text($item['question'] ?? ''), 'answer' => $text($item['answer'] ?? '')];
        }

        return [
            'title' => $text($data['title'] ?? ''),
            'metaDescription' => $text($data['metaDescription'] ?? ''),
            'h1' => $text($data['h1'] ?? ''),
            'intro' => $text($data['intro'] ?? ''),
            'sections' => $sections,
            'faq' => $faq,
        ];
    }
}

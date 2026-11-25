<?php

declare(strict_types=1);

namespace App\Tests\Seo;

use App\Seo\SeoPageValidator;
use PHPUnit\Framework\TestCase;

/**
 * Le validateur est le garde-fou qui empêche l'agent IA de publier un
 * chiffre inventé ou une incitation au pari : ces tests vérifient les deux.
 */
final class SeoPageValidatorTest extends TestCase
{
    private const FACTS = [
        'joueur' => [
            'nom' => 'Joueur Test',
            'classement' => 14,
            'elo_terre_battue' => 2012,
            'elo_dur' => 1987,
            'date_de_naissance' => '12 mai 2001',
            'derniers_resultats' => [['score' => '6-4 7-6(5)', 'date' => '20 novembre 2026']],
        ],
    ];

    private SeoPageValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new SeoPageValidator();
    }

    public function testPagePropreEtSourceeEstPubliable(): void
    {
        $this->assertSame([], $this->validator->validate($this->page(), self::FACTS));
    }

    public function testRefuseUnNombreAbsentDesFaits(): void
    {
        $page = $this->page(extra: 'Il compte 23 titres en carrière.');

        $problems = $this->validator->validate($page, self::FACTS);

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('23', $problems[0]);
    }

    public function testAccepteLesMilliersEcritsALaFrancaise(): void
    {
        $this->assertSame([], $this->validator->unknownNumbers('Son Elo sur terre battue atteint 2 012 points.', self::FACTS));
    }

    public function testAccepteLesPetitsEntiersEtLesCategoriesDeTournoi(): void
    {
        $this->assertSame([], $this->validator->unknownNumbers('En 5 sets, au Masters 1000.', self::FACTS));
    }

    public function testRefuseUnPourcentageCalcule(): void
    {
        $this->assertSame(['64.2'], $this->validator->unknownNumbers('Il gagne 64,2 % de ses matchs.', self::FACTS));
    }

    public function testRefuseUneIncitationAuPari(): void
    {
        $problems = $this->validator->validate($this->page(extra: "C'est un pari sûr pour ce soir."), self::FACTS);

        $this->assertNotEmpty(array_filter($problems, static fn (string $p) => str_contains($p, 'jeu responsable')));
    }

    public function testRefuseUnePageTropCourte(): void
    {
        $page = $this->page();
        $page['sections'] = array_slice($page['sections'], 0, 1);

        $problems = $this->validator->validate($page, self::FACTS);

        $this->assertNotEmpty(array_filter($problems, static fn (string $p) => str_contains($p, 'section')));
    }

    private function page(string $extra = ''): array
    {
        $filler = str_repeat('Le joueur construit son jeu autour du service et de la régularité depuis le fond du court. ', 8);

        return [
            'title' => 'Joueur Test : Elo par surface et forme du moment',
            'metaDescription' => 'Classement, Elo sur dur et sur terre battue, derniers résultats de Joueur Test : tout ce que disent les données réelles de Tennly.',
            'h1' => 'Joueur Test, profil et niveau par surface',
            'intro' => 'Joueur Test est classé 14e, avec un Elo de 2012 sur terre battue et de 1987 sur dur. '.$extra,
            'sections' => [
                ['heading' => 'Classement', 'paragraphs' => [$filler]],
                ['heading' => 'Niveau par surface', 'paragraphs' => [$filler]],
                ['heading' => 'Derniers résultats', 'paragraphs' => ['Dernière victoire 6-4 7-6(5) le 20 novembre 2026. '.$filler]],
            ],
            'faq' => [
                ['question' => 'Quel est son classement ?', 'answer' => 'Il est 14e.'],
                ['question' => 'Sur quelle surface est-il le plus fort ?', 'answer' => 'Sur terre battue, avec un Elo de 2012.'],
                ['question' => 'Quand est-il né ?', 'answer' => 'Le 12 mai 2001.'],
            ],
        ];
    }
}

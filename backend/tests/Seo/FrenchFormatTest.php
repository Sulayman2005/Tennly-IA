<?php

declare(strict_types=1);

namespace App\Tests\Seo;

use App\Seo\FrenchFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FrenchFormatTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'voyelle' => ['Elena Rybakina', "d'Elena Rybakina"];
        yield 'voyelle A' => ['Alexander Zverev', "d'Alexander Zverev"];
        yield 'voyelle accentuée' => ['Émile Dupont', "d'Émile Dupont"];
        yield 'voyelle minuscule' => ['iga Swiatek', "d'iga Swiatek"];
        yield 'consonne' => ['Carlos Alcaraz', 'de Carlos Alcaraz'];
        yield 'Y (semi-consonne)' => ['Yannick Sinner', 'de Yannick Sinner'];
        yield 'H (aspiré ou non, on ne devine pas)' => ['Holger Rune', 'de Holger Rune'];
        yield 'espaces autour' => ['  Ons Jabeur ', "d'Ons Jabeur"];
    }

    #[DataProvider('names')]
    public function testOfElidesBeforeAVowel(string $name, string $expected): void
    {
        self::assertSame($expected, FrenchFormat::of($name));
    }

    public function testOfEmptyNameKeepsDe(): void
    {
        self::assertSame('de ', FrenchFormat::of('   '));
    }
}

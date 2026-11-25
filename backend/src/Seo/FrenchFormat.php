<?php

declare(strict_types=1);

namespace App\Seo;

use App\Entity\Enum\Surface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Mise en forme française des faits fournis à l'agent : les nombres et les
 * dates lui sont donnés déjà écrits, pour qu'il les recopie au lieu de les
 * recalculer (et pour que SeoPageValidator puisse vérifier qu'il n'en
 * invente aucun).
 */
final class FrenchFormat
{
    private const MONTHS = [
        1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
    ];

    public static function date(\DateTimeInterface $date): string
    {
        return sprintf('%d %s %d', (int) $date->format('j'), self::MONTHS[(int) $date->format('n')], (int) $date->format('Y'));
    }

    public static function percent(float $ratio): string
    {
        return str_replace('.', ',', number_format($ratio * 100, 1, '.', '')).' %';
    }

    public static function surface(Surface|string $surface): string
    {
        $value = $surface instanceof Surface ? $surface->value : strtolower($surface);

        return match ($value) {
            'dur', 'hard' => 'dur',
            'terre_battue', 'clay', 'terre battue' => 'terre battue',
            'gazon', 'grass' => 'gazon',
            'indoor' => 'dur en salle',
            default => $value,
        };
    }

    public static function hand(?string $hand): ?string
    {
        return match (strtoupper((string) $hand)) {
            'R', 'RIGHT', 'DROITIER' => 'droitier',
            'L', 'LEFT', 'GAUCHER' => 'gaucher',
            default => null,
        };
    }

    public static function slug(string ...$parts): string
    {
        $slug = (new AsciiSlugger('fr'))->slug(implode(' ', $parts))->lower()->toString();

        return substr($slug, 0, 180);
    }
}

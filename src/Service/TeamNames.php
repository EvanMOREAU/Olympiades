<?php

namespace App\Service;

/** Les noms d'équipe proposés au vote, chacun avec son petit logo. */
final class TeamNames
{
    /** @var array<string, string> nom => emoji */
    public const EMOJIS = [
        'Les boules de neige déjantées' => '⛄',
        'Les flocons givrés' => '❄️',
        'Les Tout-Schuss… ou presque' => '🎿',
        'Les Freins Défaillants' => '🛷',
        'Les Chutes Libres' => '🪂',
        'Les Fondus du Ski' => '🧀',
        'Les Rois de la Glisse' => '👑',
        'Les Marmottes en Colère' => '🦫',
        'Les Skisophiles' => '🏔️',
        'Les Chasse-Neige' => '🚜',
    ];

    public const ALL = [
        'Les boules de neige déjantées',
        'Les flocons givrés',
        'Les Tout-Schuss… ou presque',
        'Les Freins Défaillants',
        'Les Chutes Libres',
        'Les Fondus du Ski',
        'Les Rois de la Glisse',
        'Les Marmottes en Colère',
        'Les Skisophiles',
        'Les Chasse-Neige',
    ];

    /** Nombre de votes dont dispose chaque joueur. */
    public const VOTES_PER_PLAYER = 2;

    public static function emojiFor(string $name): ?string
    {
        return self::EMOJIS[$name] ?? null;
    }

    private function __construct()
    {
    }
}

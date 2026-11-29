<?php

namespace App\Enum;

enum GameStatus: string
{
    /** Les joueurs rejoignent avec leur téléphone. */
    case Lobby = 'lobby';
    /** Les équipes sont préparées, l'admin peut rééquilibrer. */
    case Teams = 'teams';
    /** Chaque joueur vote pour le nom de son équipe. */
    case Naming = 'naming';
    /** Les Olympiades sont lancées. */
    case Playing = 'playing';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Lobby => 'Inscriptions ouvertes',
            self::Teams => 'Composition des équipes',
            self::Naming => 'Vote des noms d\'équipe',
            self::Playing => 'Olympiades en cours',
            self::Finished => 'Terminée',
        };
    }
}

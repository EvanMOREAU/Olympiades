<?php

namespace App\Enum;

enum GameStatus: string
{
    case Lobby = 'lobby';
    case Teams = 'teams';
    case Running = 'running';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Lobby => "Salle d'attente",
            self::Teams => 'Composition des équipes',
            self::Running => 'Partie en cours',
            self::Finished => 'Partie terminée',
        };
    }
}

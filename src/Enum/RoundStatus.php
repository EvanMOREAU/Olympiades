<?php

namespace App\Enum;

enum RoundStatus: string
{
    /** Règles affichées, joueurs tirés au sort, on attend le coup d'envoi. */
    case Briefing = 'briefing';
    case Playing = 'playing';
    /** Résultat affiché, points d'équipe déjà attribués. */
    case Finished = 'finished';
    /** Épreuve archivée : retour au classement. */
    case Closed = 'closed';
}

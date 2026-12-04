<?php

namespace App\Twig;

use App\Service\BlindTestManager;
use App\Service\BopItManager;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Données d'affichage des épreuves à déroulé propre : {{ blind_view(round) }}, {{ bopit_view(round) }}. */
final class MiniGameExtension extends AbstractExtension
{
    public function __construct(
        private readonly BlindTestManager $blindTest,
        private readonly BopItManager $bopIt,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('blind_view', $this->blindTest->view(...)),
            new TwigFunction('bopit_view', $this->bopIt->view(...)),
        ];
    }
}

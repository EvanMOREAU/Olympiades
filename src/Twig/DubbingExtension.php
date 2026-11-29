<?php

namespace App\Twig;

use App\Service\DubbingManager;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Expose la liste des scènes du doublage express aux templates : {{ dub_videos() }}. */
final class DubbingExtension extends AbstractExtension
{
    public function __construct(private readonly DubbingManager $dubbing)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('dub_videos', $this->dubbing->videos(...)), new TwigFunction('dub_video', $this->dubbing->findVideo(...)), new TwigFunction('dub_playlist', $this->dubbing->playlist(...))];
    }
}

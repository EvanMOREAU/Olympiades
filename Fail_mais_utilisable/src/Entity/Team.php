<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Team
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'teams')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Game $game = null;

    #[ORM\Column(length: 40)]
    private string $name;

    /** Couleur d'équipe au format #rrggbb */
    #[ORM\Column(length: 7)]
    private string $color;

    #[ORM\Column]
    private int $score = 0;

    #[ORM\Column]
    private int $position;

    /** @var Collection<int, Player> */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'team')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $players;

    public function __construct(Game $game, string $name, string $color, int $position)
    {
        $this->game = $game;
        $this->name = $name;
        $this->color = $color;
        $this->position = $position;
        $this->players = new ArrayCollection();
        $game->addTeam($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): ?Game
    {
        return $this->game;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function addScore(int $points): void
    {
        $this->score += $points;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /** @return Collection<int, Player> */
    public function getPlayers(): Collection
    {
        return $this->players;
    }
}

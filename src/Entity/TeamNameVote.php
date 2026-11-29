<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Un vote d'un joueur pour un nom d'équipe (2 maximum par joueur). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['player_id', 'name'])]
class TeamNameVote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'votes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Player $player;

    #[ORM\Column(length: 80)]
    private string $name;

    public function __construct(Player $player, string $name)
    {
        $this->player = $player;
        $this->name = $name;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getName(): string
    {
        return $this->name;
    }
}

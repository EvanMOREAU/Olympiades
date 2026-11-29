<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_player_game_name', columns: ['game_id', 'name'])]
class Player
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'players')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Game $game;

    #[ORM\ManyToOne(inversedBy: 'players')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Team $team = null;

    #[ORM\Column(length: 20)]
    private string $name;

    /** Jeton secret stocké dans la session du téléphone pour reconnaître le joueur */
    #[ORM\Column(length: 32, unique: true)]
    private string $token;

    #[ORM\Column]
    private \DateTimeImmutable $joinedAt;

    public function __construct(Game $game, string $name, string $token)
    {
        $this->game = $game;
        $this->name = $name;
        $this->token = $token;
        $this->joinedAt = new \DateTimeImmutable();
        $game->addPlayer($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getTeam(): ?Team
    {
        return $this->team;
    }

    public function setTeam(?Team $team): void
    {
        $this->team = $team;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getJoinedAt(): \DateTimeImmutable
    {
        return $this->joinedAt;
    }
}

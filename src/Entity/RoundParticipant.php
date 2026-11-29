<?php

namespace App\Entity;

use App\Enum\ParticipantStatus;
use Doctrine\ORM\Mapping as ORM;

/** Un joueur sélectionné pour une épreuve, avec son rang dans la file de son équipe. */
#[ORM\Entity]
class RoundParticipant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'participants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Round $round;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Player $player;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Team $team;

    #[ORM\Column]
    private int $position;

    #[ORM\Column(length: 20, enumType: ParticipantStatus::class)]
    private ParticipantStatus $status = ParticipantStatus::Queued;

    /** Nombre d'adversaires que ce joueur a fait rire. */
    #[ORM\Column]
    private int $laughs = 0;

    public function __construct(Round $round, Player $player, Team $team, int $position)
    {
        $this->round = $round;
        $this->player = $player;
        $this->team = $team;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRound(): Round
    {
        return $this->round;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getTeam(): Team
    {
        return $this->team;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getStatus(): ParticipantStatus
    {
        return $this->status;
    }

    public function setStatus(ParticipantStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getLaughs(): int
    {
        return $this->laughs;
    }

    public function incrementLaughs(): static
    {
        ++$this->laughs;

        return $this;
    }
}

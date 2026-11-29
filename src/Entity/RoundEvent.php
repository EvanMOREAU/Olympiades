<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Entrée du journal d'une épreuve ; porte les points d'épreuve gagnés (ou corrigés) par une équipe. */
#[ORM\Entity]
class RoundEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'events')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Round $round;

    #[ORM\Column(length: 255)]
    private string $message;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Team $team;

    #[ORM\Column]
    private int $points;

    #[ORM\Column(options: ['default' => '1970-01-01 00:00:00'])]
    private \DateTimeImmutable $createdAt;

    public function __construct(Round $round, string $message, ?Team $team = null, int $points = 0)
    {
        $this->round = $round;
        $this->message = $message;
        $this->team = $team;
        $this->points = $points;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** Ancienneté en secondes (sert à faire disparaître les annonces de l'écran). */
    public function getAge(): int
    {
        return max(0, time() - $this->createdAt->getTimestamp());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRound(): Round
    {
        return $this->round;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getTeam(): ?Team
    {
        return $this->team;
    }

    public function getPoints(): int
    {
        return $this->points;
    }
}

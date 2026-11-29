<?php

namespace App\Entity;

use App\Repository\PlayerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PlayerRepository::class)]
class Player
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'players')]
    #[ORM\JoinColumn(nullable: false)]
    private Game $game;

    #[ORM\ManyToOne(inversedBy: 'players')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Team $team = null;

    #[ORM\Column(length: 30)]
    private string $name;

    /** Jeton secret stocké dans la session du téléphone pour reconnaître le joueur. */
    #[ORM\Column(length: 64)]
    private string $token;

    #[ORM\Column]
    private \DateTimeImmutable $joinedAt;

    /** Joueur dont le téléphone sert d'arbitre : il joue comme les autres mais juge aussi une équipe. */
    #[ORM\Column(options: ['default' => false])]
    private bool $referee = false;

    /** @var Collection<int, TeamNameVote> */
    #[ORM\OneToMany(targetEntity: TeamNameVote::class, mappedBy: 'player', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $votes;

    /** @return Collection<int, TeamNameVote> */
    public function getVotes(): Collection
    {
        return $this->votes;
    }

    /** @return list<string> */
    public function getVotedNames(): array
    {
        return array_values($this->votes->map(static fn (TeamNameVote $v) => $v->getName())->toArray());
    }

    public function hasVotedFor(string $name): bool
    {
        return \in_array($name, $this->getVotedNames(), true);
    }

    public function __construct(Game $game, string $name, string $token)
    {
        $this->votes = new ArrayCollection();
        $this->game = $game;
        $this->name = $name;
        $this->token = $token;
        $this->joinedAt = new \DateTimeImmutable();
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

    public function setTeam(?Team $team): static
    {
        $this->team = $team;

        return $this;
    }

    public function isReferee(): bool
    {
        return $this->referee;
    }

    public function setReferee(bool $referee): static
    {
        $this->referee = $referee;

        return $this;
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

    public function getInitial(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 1));
    }
}

<?php

namespace App\Entity;

use App\Repository\TeamRepository;
use App\Service\TeamNames;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TeamRepository::class)]
class Team
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'teams')]
    #[ORM\JoinColumn(nullable: false)]
    private Game $game;

    #[ORM\Column(length: 40)]
    private string $name;

    /** Couleur hexadécimale, ex. #ff5a3c */
    #[ORM\Column(length: 7)]
    private string $color;

    #[ORM\Column(length: 8)]
    private string $emoji;

    #[ORM\Column]
    private int $position;

    #[ORM\Column]
    private int $score = 0;

    /** @var Collection<int, Player> */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'team')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $players;

    public function __construct(Game $game, string $name, string $color, string $emoji, int $position)
    {
        $this->game = $game;
        $this->name = $name;
        $this->color = $color;
        $this->emoji = $emoji;
        $this->position = $position;
        $this->players = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getEmoji(): string
    {
        return $this->emoji;
    }

    public function setEmoji(string $emoji): static
    {
        $this->emoji = $emoji;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function addScore(int $points): static
    {
        $this->score += $points;

        return $this;
    }

    /**
     * Votes de l'équipe : pour chaque nom proposé, les joueurs de l'équipe qui l'ont voté.
     *
     * @return array<string, list<Player>>
     */
    public function getVotesByName(): array
    {
        $byName = array_fill_keys(TeamNames::ALL, []);
        foreach ($this->players as $player) {
            foreach ($player->getVotedNames() as $name) {
                $byName[$name][] = $player;
            }
        }

        return $byName;
    }

    /** @return array<string, int> */
    public function getVoteCounts(): array
    {
        return array_map('count', $this->getVotesByName());
    }

    /** Nombre de joueurs de l'équipe ayant déjà voté. */
    public function getVotersCount(): int
    {
        return $this->players->filter(static fn (Player $p) => !$p->getVotes()->isEmpty())->count();
    }

    /** @return Collection<int, Player> */
    public function getPlayers(): Collection
    {
        return $this->players;
    }
}

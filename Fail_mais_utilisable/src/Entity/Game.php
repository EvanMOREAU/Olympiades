<?php

namespace App\Entity;

use App\Enum\GameStatus;
use App\Repository\GameRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GameRepository::class)]
class Game
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 8, unique: true)]
    private string $code;

    #[ORM\Column(length: 80)]
    private string $name;

    /** Clé secrète de l'administrateur (présente dans l'URL de l'écran de jeu) */
    #[ORM\Column(length: 32)]
    private string $adminKey;

    #[ORM\Column(length: 20, enumType: GameStatus::class)]
    private GameStatus $status = GameStatus::Lobby;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Team> */
    #[ORM\OneToMany(targetEntity: Team::class, mappedBy: 'game', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $teams;

    /** @var Collection<int, Player> */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'game', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $players;

    public function __construct(string $code, string $name, string $adminKey)
    {
        $this->code = $code;
        $this->name = $name;
        $this->adminKey = $adminKey;
        $this->createdAt = new \DateTimeImmutable();
        $this->teams = new ArrayCollection();
        $this->players = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAdminKey(): string
    {
        return $this->adminKey;
    }

    public function getStatus(): GameStatus
    {
        return $this->status;
    }

    public function setStatus(GameStatus $status): void
    {
        $this->status = $status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Team> */
    public function getTeams(): Collection
    {
        return $this->teams;
    }

    public function addTeam(Team $team): void
    {
        if (!$this->teams->contains($team)) {
            $this->teams->add($team);
        }
    }

    /** @return Collection<int, Player> */
    public function getPlayers(): Collection
    {
        return $this->players;
    }

    public function addPlayer(Player $player): void
    {
        if (!$this->players->contains($player)) {
            $this->players->add($player);
        }
    }

    /** @return Player[] */
    public function getUnassignedPlayers(): array
    {
        return $this->players->filter(static fn (Player $p) => null === $p->getTeam())->getValues();
    }

    public function findPlayerByToken(string $token): ?Player
    {
        foreach ($this->players as $player) {
            if (hash_equals($player->getToken(), $token)) {
                return $player;
            }
        }

        return null;
    }

    public function findPlayerById(int $id): ?Player
    {
        foreach ($this->players as $player) {
            if ($player->getId() === $id) {
                return $player;
            }
        }

        return null;
    }

    public function findTeamById(int $id): ?Team
    {
        foreach ($this->teams as $team) {
            if ($team->getId() === $id) {
                return $team;
            }
        }

        return null;
    }

    /** Écart de taille entre la plus grande et la plus petite équipe */
    public function getTeamGap(): int
    {
        $sizes = $this->teams->map(static fn (Team $t) => $t->getPlayers()->count())->getValues();

        return [] === $sizes ? 0 : max($sizes) - min($sizes);
    }
}

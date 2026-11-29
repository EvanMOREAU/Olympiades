<?php

namespace App\Entity;

use App\Enum\GameStatus;
use App\Enum\MiniGame;
use App\Repository\GameRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GameRepository::class)]
class Game
{
    public const DEFAULT_MAX_PLAYERS = 20;
    public const MIN_PLAYERS_LIMIT = 2;
    public const MAX_PLAYERS_LIMIT = 80;
    public const TEAM_COUNT = 2;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 8, unique: true)]
    private string $code;

    #[ORM\Column(length: 80)]
    private string $name;

    /** Clé secrète permettant de reprendre la main sur la partie. */
    #[ORM\Column(length: 64)]
    private string $adminToken;

    #[ORM\Column(length: 20, enumType: GameStatus::class)]
    private GameStatus $status = GameStatus::Lobby;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Explications de l'attribution des noms (conflits, égalités), affichées sur l'écran de jeu. @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $namingNotes = [];

    /** @var Collection<int, Team> */
    #[ORM\OneToMany(targetEntity: Team::class, mappedBy: 'game', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $teams;

    /** @var Collection<int, Player> */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'game', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $players;

    /** Compteur incrémenté à chaque changement visible : les écrans ne se rechargent que si il a bougé. */
    #[ORM\Column(options: ['default' => 0])]
    private int $version = 0;

    public const MAX_REFEREES = 2;

    /** Dernier signe de vie de l'écran de l'hôte : une partie sans hôte est fermée. */
    #[ORM\Column(options: ['default' => '1970-01-01 00:00:00'])]
    private \DateTimeImmutable $lastSeenAt;

    /** Nombre maximum de joueurs (réglable par l'organisateur). */
    #[ORM\Column(options: ['default' => 20])]
    private int $maxPlayers = self::DEFAULT_MAX_PLAYERS;

    /** « ordered » : épreuves dans l'ordre choisi ; « random » : ordre tiré au sort au lancement. */
    #[ORM\Column(length: 10)]
    private string $programMode = self::PROGRAM_ORDERED;

    /** Épreuves de la soirée (valeurs de MiniGame), dans l'ordre de jeu. @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $program = [];

    public const PROGRAM_ORDERED = 'ordered';
    public const PROGRAM_RANDOM = 'random';
    public const MAX_PROGRAM = 20;

    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Passe à un nouveau numéro de version. Le numéro ne dépend pas que de l'ancien : si deux requêtes
     * partaient du même état (mises à jour concurrentes), un simple « +1 » donnerait deux fois le même numéro
     * pour deux contenus différents, et un écran ayant vu le premier ne verrait jamais le second.
     * L'horodatage en millisecondes garantit des numéros distincts et croissants.
     */
    public function bumpVersion(): static
    {
        $this->version = max($this->version + 1, (int) floor(microtime(true) * 1000));

        return $this;
    }

    /** @return list<Player> les (au plus deux) joueurs dont le téléphone sert d'arbitre */
    public function getReferees(): array
    {
        return array_values($this->players->filter(static fn (Player $p) => $p->isReferee())->toArray());
    }

    /**
     * Équipes qu'un arbitre surveille et à qui il peut donner des points.
     * Un seul arbitre : les deux équipes. Deux arbitres : chacun l'équipe adverse à la sienne
     * (le second prend l'équipe restante si les deux sont dans le même camp).
     *
     * @return list<Team>
     */
    public function getWatchedTeams(Player $referee): array
    {
        $teams = $this->teams->toArray();
        $referees = $this->getReferees();
        if (!$referee->isReferee() || \count($referees) < 2 || 2 !== \count($teams)) {
            return $referee->isReferee() ? array_values($teams) : [];
        }
        $first = $referees[0];
        $preferred = $first->getTeam() ? array_values(array_filter($teams, static fn (Team $t) => $t !== $first->getTeam()))[0] ?? $teams[0] : $teams[0];
        $mine = $referee === $first ? $preferred : array_values(array_filter($teams, static fn (Team $t) => $t !== $preferred))[0];

        return [$mine];
    }

    public function canJudge(Player $referee, ?Team $team): bool
    {
        return null !== $team && \in_array($team, $this->getWatchedTeams($referee), true);
    }

    public function getProgramMode(): string
    {
        return $this->programMode;
    }

    public function setProgramMode(string $mode): static
    {
        $this->programMode = $mode;

        return $this;
    }

    /** @return list<MiniGame> */
    public function getProgram(): array
    {
        return array_values(array_filter(array_map(static fn (string $v) => MiniGame::tryFrom($v), $this->program)));
    }

    /** @param list<MiniGame> $program */
    public function setProgram(array $program): static
    {
        $this->program = array_map(static fn (MiniGame $m) => $m->value, array_values($program));

        return $this;
    }

    /** Épreuve attendue ensuite (null une fois le programme terminé). */
    public function getNextMiniGame(): ?MiniGame
    {
        return $this->getProgram()[$this->rounds->count()] ?? null;
    }

    /** Épreuves restantes après celles déjà lancées. @return list<MiniGame> */
    public function getRemainingProgram(): array
    {
        return \array_slice($this->getProgram(), $this->rounds->count());
    }

    /** @var Collection<int, Round> */
    #[ORM\OneToMany(targetEntity: Round::class, mappedBy: 'game', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => 'ASC'])]
    private Collection $rounds;

    /** @return Collection<int, Round> */
    public function getRounds(): Collection
    {
        return $this->rounds;
    }

    public function addRound(Round $round): static
    {
        $this->rounds->add($round);

        return $this;
    }

    /** Épreuve en cours (préparation, jeu ou résultat à l'écran), le cas échéant. */
    public function getCurrentRound(): ?Round
    {
        return $this->rounds->findFirst(static fn (int $k, Round $r) => $r->isOpen());
    }

    /** Épreuves terminées et archivées. @return list<Round> */
    public function getClosedRounds(): array
    {
        return array_values($this->rounds->filter(static fn (Round $r) => !$r->isOpen())->toArray());
    }

    public function __construct(string $code, string $name, string $adminToken)
    {
        $this->rounds = new ArrayCollection();
        $this->program = array_map(static fn (MiniGame $m) => $m->value, MiniGame::cases());
        $this->code = $code;
        $this->name = $name;
        $this->adminToken = $adminToken;
        $this->createdAt = new \DateTimeImmutable();
        $this->lastSeenAt = new \DateTimeImmutable();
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

    public function getAdminToken(): string
    {
        return $this->adminToken;
    }

    public function getStatus(): GameStatus
    {
        return $this->status;
    }

    public function setStatus(GameStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /** @return list<string> */
    public function getNamingNotes(): array
    {
        return $this->namingNotes;
    }

    /** @param list<string> $notes */
    public function setNamingNotes(array $notes): static
    {
        $this->namingNotes = $notes;

        return $this;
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

    /** @return Collection<int, Player> */
    public function getPlayers(): Collection
    {
        return $this->players;
    }

    public function addTeam(Team $team): static
    {
        if (!$this->teams->contains($team)) {
            $this->teams->add($team);
        }

        return $this;
    }

    public function addPlayer(Player $player): static
    {
        if (!$this->players->contains($player)) {
            $this->players->add($player);
        }

        return $this;
    }

    public function removePlayer(Player $player): static
    {
        $this->players->removeElement($player);

        return $this;
    }

    public function getLastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function touch(): static
    {
        $this->lastSeenAt = new \DateTimeImmutable();

        return $this;
    }

    public function getMaxPlayers(): int
    {
        return $this->maxPlayers;
    }

    public function setMaxPlayers(int $maxPlayers): static
    {
        $this->maxPlayers = $maxPlayers;

        return $this;
    }

    /** Places par équipe : la moitié (arrondie au-dessus) de la capacité totale. */
    public function getTeamSize(): int
    {
        return intdiv($this->maxPlayers + self::TEAM_COUNT - 1, self::TEAM_COUNT);
    }

    public function isFull(): bool
    {
        return $this->players->count() >= $this->getMaxPlayers();
    }

    /** @return list<Player> */
    public function getUnassignedPlayers(): array
    {
        return array_values($this->players->filter(static fn (Player $p) => null === $p->getTeam())->toArray());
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
}

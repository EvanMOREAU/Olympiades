<?php

namespace App\Entity;

use App\Enum\MiniGame;
use App\Enum\ParticipantStatus;
use App\Enum\RoundStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une épreuve (mini-jeu) de la soirée.
 * Deux sortes de points : les points d'épreuve (événements de cette épreuve uniquement)
 * et les points d'équipe (Team::$score), attribués au vainqueur à la fin.
 */
#[ORM\Entity]
class Round
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'rounds')]
    #[ORM\JoinColumn(nullable: false)]
    private Game $game;

    #[ORM\Column]
    private int $number;

    #[ORM\Column(length: 30, enumType: MiniGame::class)]
    private MiniGame $type;

    #[ORM\Column(length: 20, enumType: RoundStatus::class)]
    private RoundStatus $status = RoundStatus::Briefing;

    /** Points d'équipe en jeu. */
    #[ORM\Column]
    private int $teamPoints;

    /** Équipe qui doit lire / jouer son tour (spécifique aux blagues de tonton). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Team $readerTeam = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Team $winner = null;

    /** « elimination » ou « manual » une fois terminée. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $endReason = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json', options: ['default' => '{}'])]
    private array $state = [];

    /** @var Collection<int, RoundParticipant> */
    #[ORM\OneToMany(targetEntity: RoundParticipant::class, mappedBy: 'round', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $participants;

    /** @var Collection<int, RoundEvent> */
    #[ORM\OneToMany(targetEntity: RoundEvent::class, mappedBy: 'round', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $events;

    public function __construct(Game $game, int $number, MiniGame $type, int $teamPoints)
    {
        $this->game = $game;
        $this->number = $number;
        $this->type = $type;
        $this->teamPoints = $teamPoints;
        $this->createdAt = new \DateTimeImmutable();
        $this->participants = new ArrayCollection();
        $this->events = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getType(): MiniGame
    {
        return $this->type;
    }

    public function getStatus(): RoundStatus
    {
        return $this->status;
    }

    public function setStatus(RoundStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /** @return list<Player> */
    public function getReferees(): array
    {
        return $this->game->getReferees();
    }

    /**
     * État propre à l'épreuve : cartes tirées, joueur « en piste » de chaque équipe, chrono.
     *
     * @return array{cards?: array<string, string>, used?: array<string, list<int>>, turn?: array<string, int>, timerEnd?: int}
     */
    public function getState(): array
    {
        return $this->state;
    }

    /** @param array<string, mixed> $state */
    public function setState(array $state): static
    {
        $this->state = $state;

        return $this;
    }

    /** Carte courante d'une équipe (clé « t<id> ») ou commune (« all »). */
    public function getCard(string $key): ?string
    {
        return $this->state['cards'][$key] ?? null;
    }

    /**
     * Doublage express : scène attribuée à chaque joueur (videos) et enregistrements faits (takes), par id de joueur.
     *
     * @return array{videos: array<int, string>, takes: array<int, array{file: string, mime: string, at: int}>, show: array{on: bool, index: int, n: int}}
     */
    public function getDub(): array
    {
        return [
            'videos' => $this->state['dub']['videos'] ?? [],
            'takes' => $this->state['dub']['takes'] ?? [],
            'show' => ($this->state['dub']['show'] ?? []) + ['on' => false, 'index' => 0, 'n' => 0],
        ];
    }

    /**
     * Blind test : nombre de manches prévues, extraits déjà tirés, et une entrée par manche lancée
     * (extraits, phase, curseur, listes des joueurs, corrections de l'arbitre, résultat).
     *
     * @return array{max: int, used: list<string>, manches: list<array<string, mixed>>}
     */
    public function getBlind(): array
    {
        return ($this->state['blind'] ?? []) + ['max' => 3, 'used' => [], 'manches' => []];
    }

    /**
     * Bop It : ordre de passage (équipe, rang dans l'équipe), curseur, défi tiré et passages joués.
     *
     * @return array{order: list<array{team: int, pos: int}>, index: int, challenge: array{label: string, mult: int, n: int}|null, turns: list<array{player: string, team: int, raw: int, mult: int, points: int, challenge: string}>}
     */
    public function getBopIt(): array
    {
        return ($this->state['bopit'] ?? []) + ['order' => [], 'index' => 0, 'challenge' => null, 'turns' => []];
    }

    /** Lecture de la vidéo des règles sur la télé : {at: instant du lancement, on: en cours ?}. */
    public function getVideo(): ?array
    {
        return $this->state['video'] ?? null;
    }

    public function getTimerEnd(): ?int
    {
        return $this->state['timerEnd'] ?? null;
    }

    /** Secondes restantes du chrono (null : aucun chrono ; 0 : terminé). */
    public function getTimerLeft(): ?int
    {
        $end = $this->getTimerEnd();

        return null === $end ? null : max(0, $end - time());
    }

    /** Joueur « en piste » côté équipe : celui désigné par l'arbitre, sinon le premier de la liste. */
    public function getActor(Team $team): ?RoundParticipant
    {
        $id = $this->state['turn'][(string) $team->getId()] ?? null;
        $lineup = $this->getLineup($team);
        foreach ($lineup as $p) {
            if ($p->getId() === $id) {
                return $p;
            }
        }

        return $lineup[0] ?? null;
    }

    public function getTeamPoints(): int
    {
        return $this->teamPoints;
    }

    public function getReaderTeam(): ?Team
    {
        return $this->readerTeam;
    }

    public function setReaderTeam(?Team $team): static
    {
        $this->readerTeam = $team;

        return $this;
    }

    public function getWinner(): ?Team
    {
        return $this->winner;
    }

    public function setWinner(?Team $winner): static
    {
        $this->winner = $winner;

        return $this;
    }

    public function getEndReason(): ?string
    {
        return $this->endReason;
    }

    public function setEndReason(?string $reason): static
    {
        $this->endReason = $reason;

        return $this;
    }

    /** @return Collection<int, RoundParticipant> */
    public function getParticipants(): Collection
    {
        return $this->participants;
    }

    /** @return Collection<int, RoundEvent> */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    /** Derniers événements, du plus récent au plus ancien. @return list<RoundEvent> */
    public function getRecentEvents(int $limit = 6): array
    {
        return \array_slice(array_reverse($this->events->toArray()), 0, $limit);
    }

    /** Annonces de moins de $seconds secondes, les plus récentes d'abord. */
    public function getFreshEvents(int $seconds = 7): array
    {
        return array_values(array_filter($this->getRecentEvents(5), static fn (RoundEvent $e) => $e->getAge() < $seconds));
    }

    public function addEvent(RoundEvent $event): static
    {
        $this->events->add($event);

        return $this;
    }

    public function addParticipant(RoundParticipant $participant): static
    {
        $this->participants->add($participant);

        return $this;
    }

    /** @return list<Player> coéquipiers disponibles (hors arbitre, pas encore dans l'épreuve) */
    public function getBench(Team $team): array
    {
        return array_values($team->getPlayers()->filter(
            fn (Player $p) => null === $this->getParticipantFor($p),
        )->toArray());
    }

    public function getParticipantFor(Player $player): ?RoundParticipant
    {
        return $this->participants->findFirst(static fn (int $k, RoundParticipant $p) => $p->getPlayer() === $player);
    }

    public function getActive(Team $team): ?RoundParticipant
    {
        return $this->participants->findFirst(static fn (int $k, RoundParticipant $p) => $p->getTeam() === $team && ParticipantStatus::Active === $p->getStatus());
    }

    /** Adversaire direct (face à face). */
    public function getOpponentOf(Team $team): ?Team
    {
        return $this->game->getTeams()->findFirst(static fn (int $k, Team $t) => $t !== $team);
    }

    /** @return list<RoundParticipant> */
    public function getQueue(Team $team): array
    {
        return $this->byStatus($team, ParticipantStatus::Queued);
    }

    /** Nombre de joueurs de sa file qui passeront avant lui. */
    public function getQueueRank(RoundParticipant $participant): int
    {
        $index = array_search($participant, $this->getQueue($participant->getTeam()), true);

        return false === $index ? 0 : $index;
    }

    /** @return list<RoundParticipant> */
    public function getEliminated(Team $team): array
    {
        return $this->byStatus($team, ParticipantStatus::Eliminated);
    }

    /** @return list<RoundParticipant> */
    public function getLineup(Team $team): array
    {
        return array_values($this->participants->filter(static fn (RoundParticipant $p) => $p->getTeam() === $team)->toArray());
    }

    /** Points d'épreuve d'une équipe (somme des événements, corrections incluses). */
    public function getMiniScore(Team $team): int
    {
        $total = 0;
        foreach ($this->events as $event) {
            if ($event->getTeam() === $team) {
                $total += $event->getPoints();
            }
        }

        return $total;
    }

    public function isOpen(): bool
    {
        return RoundStatus::Closed !== $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return list<RoundParticipant> */
    private function byStatus(Team $team, ParticipantStatus $status): array
    {
        return array_values($this->participants->filter(static fn (RoundParticipant $p) => $p->getTeam() === $team && $p->getStatus() === $status)->toArray());
    }
}

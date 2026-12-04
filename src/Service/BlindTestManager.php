<?php

namespace App\Service;

use App\Entity\Player;
use App\Entity\Round;
use App\Entity\RoundEvent;
use App\Entity\Team;
use App\Enum\MiniGame;
use App\Enum\ParticipantStatus;
use App\Enum\RoundStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * « Le blind test » : toutes les joueurs jouent. Chaque manche enchaîne 10 extraits (fichiers de public/blind_test)
 * sur l'écran, sans un mot ; puis chacun écrit sur son téléphone ce qu'il a reconnu ; puis l'arbitre révèle les extraits
 * un à un et valide ce que chaque équipe a trouvé. L'équipe qui a retrouvé le plus d'extraits gagne la manche.
 *
 * Déroulé d'une manche (Round::state['blind']['manches'][i]['phase']) : listen → recall → reveal → done.
 * Toutes les écritures passent par un verrou : plusieurs téléphones envoient leur liste en même temps
 * et l'état est un document JSON réécrit en entier.
 */
class BlindTestManager
{
    public const TRACKS_PER_MANCHE = 10;
    public const MAX_MANCHES = 3;
    /** Lignes et caractères acceptés dans la liste d'un joueur. */
    public const MAX_ANSWERS = 20;
    public const MAX_ANSWER_LENGTH = 80;

    private const AUDIO = ['mp3', 'm4a', 'ogg', 'oga', 'wav', 'webm', 'aac', 'flac'];

    private readonly string $dir;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LockFactory $locks,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
    ) {
        $this->dir = $projectDir.'/public/blind_test';
    }

    /**
     * Extraits disponibles : fichiers audio de public/blind_test, nommés « Artiste - Titre.mp3 ».
     *
     * @return list<array{id: string, title: string, artist: string, label: string, src: string}>
     */
    public function tracks(): array
    {
        $tracks = [];
        foreach (scandir($this->dir) ?: [] as $file) {
            if (!\in_array(strtolower(pathinfo($file, \PATHINFO_EXTENSION)), self::AUDIO, true) || !is_file($this->dir.'/'.$file)) {
                continue;
            }
            $name = (string) preg_replace('/^\s*\d{1,3}\s*[-._)]?\s+/u', '', pathinfo($file, \PATHINFO_FILENAME)); // « 01 - », « 03. »
            $name = trim((string) preg_replace('/\s+/u', ' ', str_replace('_', ' ', $name)));
            $parts = preg_split('/\s+[-–—]\s+/u', $name, 2) ?: [$name];
            [$artist, $title] = 2 === \count($parts) ? [trim($parts[0]), trim($parts[1])] : ['', $name];
            $tracks[] = [
                'id' => $file,
                'title' => $title,
                'artist' => $artist,
                'label' => '' !== $artist ? $artist.' — '.$title : $title,
                'src' => '/blind_test/'.rawurlencode($file),
            ];
        }
        usort($tracks, static fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $tracks;
    }

    /** @return array{id: string, title: string, artist: string, label: string, src: string}|null */
    public function findTrack(string $id): ?array
    {
        foreach ($this->tracks() as $track) {
            if ($track['id'] === $id) {
                return $track;
            }
        }

        return null;
    }

    /** Nombre de manches prévues (1 à 3), modifiable tant que la première manche n'est pas lancée. */
    public function setMax(Round $round, int $max): void
    {
        $this->mutate($round, function (array $blind) use ($round, $max) {
            if (!\in_array($round->getStatus(), [RoundStatus::Briefing, RoundStatus::Playing], true)) {
                throw new GameException('L\'épreuve est terminée.');
            }
            if ($max < 1 || $max > self::MAX_MANCHES) {
                throw new GameException('On joue 1, 2 ou 3 manches.');
            }
            if ([] !== $blind['manches']) {
                throw new GameException('La première manche est déjà lancée.');
            }
            $blind['max'] = $max;

            return $blind;
        }, false);
    }

    /** Lance la manche suivante : 10 extraits tirés au sort (jamais deux fois les mêmes dans l'épreuve), l'écoute démarre. */
    public function startManche(Round $round): void
    {
        $this->mutate($round, function (array $blind) use ($round) {
            $done = \count($blind['manches']);
            if ($done > 0 && 'done' !== $blind['manches'][$done - 1]['phase']) {
                throw new GameException('La manche en cours n\'est pas terminée.');
            }
            if ($done >= $blind['max']) {
                throw new GameException('Toutes les manches ont été jouées.');
            }
            $all = array_column($this->tracks(), 'id');
            if ([] === $all) {
                throw new GameException('Aucune musique dans public/blind_test : ajoute des extraits (« Artiste - Titre.mp3 »).');
            }
            $free = array_values(array_diff($all, $blind['used']));
            if (\count($free) < min(self::TRACKS_PER_MANCHE, \count($all))) {
                $free = $all; // pas assez d'extraits inédits : on repioche dans tout le dossier
            }
            shuffle($free);
            $picked = \array_slice($free, 0, self::TRACKS_PER_MANCHE);

            $bonus = $this->isDecided($round, $blind);
            $blind['used'] = array_values(array_unique([...$blind['used'], ...$picked]));
            $blind['manches'][] = ['tracks' => $picked, 'phase' => 'listen', 'index' => 0, 'n' => 1, 'answers' => [], 'marks' => [], 'bonus' => $bonus];
            $this->log($round, \sprintf('🎧 Manche %d%s : écoute de %d extraits. Silence absolu !', $done + 1, $bonus ? ' (bonus)' : '', \count($picked)));

            return $blind;
        });
    }

    /**
     * Écoute : extrait suivant. L'écran l'appelle à la fin de chaque extrait avec $from (l'extrait qu'il vient de finir :
     * ignoré si l'arbitre a déjà fait avancer l'écoute) ; l'arbitre peut aussi passer un extrait. Après le dernier : restitution.
     */
    public function listenNext(Round $round, ?int $from = null): void
    {
        $this->mutateManche($round, function (array $manche) use ($from) {
            if ('listen' !== $manche['phase']) {
                return $manche; // l'écoute est déjà finie : rien à faire (appel tardif de l'écran)
            }
            if (null !== $from && $from !== $manche['index']) {
                return $manche;
            }
            ++$manche['index'];
            ++$manche['n'];
            if ($manche['index'] >= \count($manche['tracks'])) {
                $manche['phase'] = 'recall';
                $manche['index'] = 0;
            }

            return $manche;
        });
    }

    /** L'arbitre coupe l'écoute et passe directement à la restitution. */
    public function stopListening(Round $round): void
    {
        $this->mutateManche($round, function (array $manche) {
            if ('listen' !== $manche['phase']) {
                throw new GameException('L\'écoute n\'est pas en cours.');
            }
            $manche['phase'] = 'recall';
            $manche['index'] = 0;
            ++$manche['n'];

            return $manche;
        });
    }

    /** Un joueur envoie sa liste (une musique par ligne), pendant la restitution uniquement. */
    public function submitAnswers(Round $round, Player $player, string $text): void
    {
        $participant = $round->getParticipantFor($player);
        if (null === $participant || ParticipantStatus::Eliminated === $participant->getStatus()) {
            throw new GameException('Tu ne participes pas à cette épreuve.');
        }
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ('' !== $line) {
                $lines[] = mb_substr($line, 0, self::MAX_ANSWER_LENGTH);
            }
        }
        $lines = \array_slice($lines, 0, self::MAX_ANSWERS);

        $this->mutateManche($round, function (array $manche) use ($player, $lines) {
            if ('recall' !== $manche['phase']) {
                throw new GameException('listen' === $manche['phase'] ? 'Attends la fin de l\'écoute pour écrire.' : 'La restitution est terminée.');
            }
            $manche['answers'][(string) $player->getId()] = $lines;

            return $manche;
        });
    }

    /** Fin de la restitution : l'écran révèle le premier extrait. */
    public function startReveal(Round $round): void
    {
        $this->mutateManche($round, function (array $manche) {
            if ('recall' !== $manche['phase']) {
                throw new GameException('Ce n\'est pas le moment de révéler les musiques.');
            }
            $manche['phase'] = 'reveal';
            $manche['index'] = 0;
            ++$manche['n'];

            return $manche;
        });
        $state = $round->getState();
        if (null !== ($state['timerEnd'] ?? null) && $state['timerEnd'] > time()) {
            $state['timerEnd'] = time(); // le chrono de restitution s'arrête
            $round->setState($state);
            $this->em->flush();
        }
    }

    /** Correction de l'arbitre : l'équipe a-t-elle trouvé l'extrait n°$track (déjà révélé) ? */
    public function mark(Round $round, Team $team, int $track, bool $found): void
    {
        $this->mutateManche($round, function (array $manche) use ($team, $track, $found) {
            if ('reveal' !== $manche['phase']) {
                throw new GameException('Les corrections se font pendant la révélation.');
            }
            if ($track < 0 || $track > $manche['index']) {
                throw new GameException('Cette musique n\'est pas encore révélée.');
            }
            $manche['marks'][(string) $track][(string) $team->getId()] = $found;

            return $manche;
        });
    }

    /** Révélation : extrait suivant ; après le dernier, la manche est jugée. */
    public function revealNext(Round $round): void
    {
        $this->mutate($round, function (array $blind) use ($round) {
            $i = \count($blind['manches']) - 1;
            $manche = $blind['manches'][$i] ?? throw new GameException('Aucune manche lancée.');
            if ('reveal' !== $manche['phase']) {
                throw new GameException('Ce n\'est pas le moment de révéler les musiques.');
            }
            ++$manche['n'];
            if ($manche['index'] + 1 < \count($manche['tracks'])) {
                ++$manche['index'];
                $blind['manches'][$i] = $manche;

                return $blind;
            }

            // Dernier extrait révélé : on compte et on désigne le vainqueur de la manche.
            $found = [];
            foreach ($round->getGame()->getTeams() as $team) {
                $found[(string) $team->getId()] = \count(array_filter(array_keys($manche['tracks']), fn (int $t) => $this->isFound($round, $manche, $t, $team)));
            }
            arsort($found);
            $counts = array_values($found);
            $winnerId = (\count($counts) > 1 && $counts[0] === $counts[1]) ? null : (int) array_key_first($found);
            $manche['found'] = $found;
            $manche['winner'] = $winnerId;
            $manche['phase'] = 'done';
            $blind['manches'][$i] = $manche;

            $winner = null === $winnerId ? null : $round->getGame()->getTeams()->findFirst(static fn (int $k, Team $t) => $t->getId() === $winnerId);
            $score = implode(' à ', $counts);
            if (null === $winner) {
                $this->log($round, \sprintf('🤝 Manche %d nulle : %s.', $i + 1, $score));
            } elseif ($manche['bonus']) {
                $this->log($round, \sprintf('🎁 %s remporte la manche bonus (%s) !', $winner->getName(), $score));
            } else {
                // Les points d'épreuve comptent les manches gagnées (hors manche bonus).
                $this->log($round, \sprintf('🏅 %s remporte la manche %d (%s) !', $winner->getName(), $i + 1, $score), $winner, 1);
            }

            return $blind;
        });
    }

    /**
     * Résultat de l'épreuve : le plus de manches gagnées (hors bonus), puis le plus de musiques trouvées ; null = égalité.
     *
     * @return array{winner: ?Team, bonus: ?Team}
     */
    public function result(Round $round): array
    {
        $blind = $round->getBlind();
        $teams = $round->getGame()->getTeams()->toArray();
        $rank = [];
        $bonus = null;
        foreach ($teams as $team) {
            $rank[$team->getId()] = [0, 0];
        }
        foreach ($blind['manches'] as $manche) {
            if ('done' !== $manche['phase']) {
                continue;
            }
            foreach ($manche['found'] as $teamId => $count) {
                $rank[(int) $teamId][1] += $count;
            }
            if (null !== $manche['winner']) {
                if ($manche['bonus']) {
                    $bonus = $manche['winner'];
                } else {
                    ++$rank[$manche['winner']][0];
                }
            }
        }
        uasort($rank, static fn (array $a, array $b) => $b <=> $a);
        $ids = array_keys($rank);
        $winnerId = \count($ids) > 1 && $rank[$ids[0]] === $rank[$ids[1]] ? null : $ids[0];
        $find = static fn (?int $id) => null === $id ? null : (array_values(array_filter($teams, static fn (Team $t) => $t->getId() === $id))[0] ?? null);

        return ['winner' => $find($winnerId), 'bonus' => $find($bonus)];
    }

    /**
     * Tout ce qu'affichent l'écran et les téléphones. Les titres ne sont donnés que pour les extraits déjà révélés.
     *
     * @return array<string, mixed>
     */
    public function view(Round $round): array
    {
        $blind = $round->getBlind();
        $teams = $round->getGame()->getTeams()->toArray();
        $count = \count($blind['manches']);
        $manche = $blind['manches'][$count - 1] ?? null;
        $tracks = [];
        $submitted = [];
        if (null !== $manche) {
            $answers = $manche['answers'];
            foreach ($manche['tracks'] as $t => $id) {
                $revealed = 'done' === $manche['phase'] || ('reveal' === $manche['phase'] && $t <= $manche['index']);
                $track = $this->findTrack($id) ?? ['id' => $id, 'title' => $id, 'artist' => '', 'label' => $id, 'src' => '/blind_test/'.rawurlencode($id)];
                $row = ['n' => $t + 1, 'revealed' => $revealed, 'src' => $track['src'], 'found' => [], 'finders' => []];
                if ($revealed) {
                    $row += ['title' => $track['title'], 'artist' => $track['artist'], 'label' => $track['label']];
                    foreach ($teams as $team) {
                        $row['found'][$team->getId()] = $this->isFound($round, $manche, $t, $team);
                        $row['finders'][$team->getId()] = $this->finders($round, $manche, $track, $team);
                        $row['corrected'][$team->getId()] = isset($manche['marks'][(string) $t][(string) $team->getId()]);
                    }
                }
                $tracks[] = $row;
            }
            foreach ($round->getParticipants() as $p) {
                $submitted[$p->getPlayer()->getId()] = isset($answers[(string) $p->getPlayer()->getId()]);
            }
        }
        $wins = [];
        foreach ($teams as $team) {
            $wins[$team->getId()] = 0;
        }
        $history = [];
        foreach ($blind['manches'] as $i => $m) {
            if ('done' === $m['phase']) {
                if (null !== $m['winner'] && !$m['bonus']) {
                    ++$wins[$m['winner']];
                }
                $history[] = ['n' => $i + 1, 'winner' => $m['winner'], 'found' => $m['found'], 'bonus' => $m['bonus']];
            }
        }
        $current = null === $manche ? null : [
            'n' => $count,
            'phase' => $manche['phase'],
            'index' => $manche['index'],
            'total' => \count($manche['tracks']),
            'version' => $manche['n'],
            'bonus' => $manche['bonus'],
        ];
        $canStart = (null === $manche || 'done' === $manche['phase']) && $count < $blind['max'];

        return [
            'max' => $blind['max'],
            'manche' => $current,
            'tracks' => $tracks,
            'answers' => $manche['answers'] ?? [],
            'submitted' => $submitted,
            'wins' => $wins,
            'history' => $history,
            'can_start' => $canStart,
            'next_is_bonus' => $canStart && $this->isDecided($round, $blind),
            'over' => $count >= $blind['max'] && null !== $manche && 'done' === $manche['phase'],
            'library' => \count($this->tracks()),
        ];
    }

    /**
     * Une réponse correspond-elle à l'extrait ? Titre ou interprète, sans tenir compte des accents, de la ponctuation,
     * des articles, et avec une petite tolérance aux fautes de frappe. L'arbitre corrige les cas limites.
     *
     * @param array{title: string, artist: string} $track
     */
    public static function matches(string $answer, array $track): bool
    {
        $guess = self::normalize($answer);
        if (mb_strlen($guess) < 2) {
            return false;
        }
        $title = (string) preg_replace('/\s*[(\[].*?[)\]]\s*/u', ' ', $track['title']); // « (feat. …) », « [Remix] »
        foreach ([$title, $track['title'], $track['artist']] as $target) {
            $target = self::normalize($target);
            $len = mb_strlen($target);
            if ($len < 2) {
                continue;
            }
            if ($guess === $target
                || ($len >= 4 && str_contains(' '.$guess.' ', ' '.$target.' '))
                || (mb_strlen($guess) >= 4 && str_contains($target, $guess) && mb_strlen($guess) * 2 >= $len)
                || ($len >= 5 && \strlen($guess) <= 255 && \strlen($target) <= 255 && levenshtein($guess, $target) <= max(1, intdiv($len, 5)))) {
                return true;
            }
        }

        return false;
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ù' => 'u', 'û' => 'u',
            'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae', '&' => ' et ', '’' => ' ', '\'' => ' ',
        ]);
        $text = (string) preg_replace('/[^a-z0-9]+/', ' ', $text);
        $text = (string) preg_replace('/^(?:(?:le|la|les|l|the|un|une|des) )+/', '', trim($text));

        return trim($text);
    }

    /**
     * L'équipe a-t-elle trouvé l'extrait n°$t ? Correction de l'arbitre, sinon détection automatique dans les listes.
     *
     * @param array<string, mixed> $manche
     */
    private function isFound(Round $round, array $manche, int $t, Team $team): bool
    {
        $mark = $manche['marks'][(string) $t][(string) $team->getId()] ?? null;
        if (null !== $mark) {
            return (bool) $mark;
        }
        $track = $this->findTrack($manche['tracks'][$t]);

        return null !== $track && [] !== $this->finders($round, $manche, $track, $team);
    }

    /**
     * Joueurs de l'équipe dont la liste contient l'extrait, avec la ligne reconnue.
     *
     * @param array<string, mixed>                 $manche
     * @param array{title: string, artist: string} $track
     *
     * @return list<array{name: string, answer: string}>
     */
    private function finders(Round $round, array $manche, array $track, Team $team): array
    {
        $finders = [];
        foreach ($round->getLineup($team) as $p) {
            foreach ($manche['answers'][(string) $p->getPlayer()->getId()] ?? [] as $answer) {
                if (self::matches($answer, $track)) {
                    $finders[] = ['name' => $p->getPlayer()->getName(), 'answer' => $answer];
                    break;
                }
            }
        }

        return $finders;
    }

    /** Une équipe a-t-elle déjà gagné la majorité des manches prévues ? (la suivante ne rapporte plus que des points bonus) */
    private function isDecided(Round $round, array $blind): bool
    {
        $wins = [];
        foreach ($blind['manches'] as $m) {
            if ('done' === $m['phase'] && null !== $m['winner'] && !$m['bonus']) {
                $wins[$m['winner']] = ($wins[$m['winner']] ?? 0) + 1;
            }
        }

        return [] !== $wins && max($wins) > intdiv($blind['max'], 2) && $blind['max'] > 1;
    }

    /** Modifie la manche en cours. @param callable(array<string, mixed>): array<string, mixed> $change */
    private function mutateManche(Round $round, callable $change): void
    {
        $this->mutate($round, static function (array $blind) use ($change) {
            $i = \count($blind['manches']) - 1;
            if ($i < 0) {
                throw new GameException('Aucune manche lancée.');
            }
            $blind['manches'][$i] = $change($blind['manches'][$i]);

            return $blind;
        });
    }

    /**
     * Lecture-modification-écriture de l'état sous verrou, sur un état relu en base.
     *
     * @param callable(array{max: int, used: list<string>, manches: list<array<string, mixed>>}): array<string, mixed> $change
     */
    private function mutate(Round $round, callable $change, bool $playing = true): void
    {
        if (MiniGame::BlindTest !== $round->getType()) {
            throw new GameException('Cette action n\'existe que pour le blind test.');
        }
        $lock = $this->locks->createLock('blind-test-'.$round->getId(), 10);
        $lock->acquire(true);
        try {
            $this->em->refresh($round);
            if ($playing && RoundStatus::Playing !== $round->getStatus()) {
                throw new GameException('L\'épreuve n\'est pas en cours.');
            }
            $state = $round->getState();
            $state['blind'] = $change($round->getBlind());
            $round->setState($state);
            $this->em->flush();
        } finally {
            $lock->release();
        }
    }

    private function log(Round $round, string $message, ?Team $team = null, int $points = 0): void
    {
        $round->addEvent(new RoundEvent($round, $message, $team, $points));
    }
}

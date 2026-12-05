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
     * Plusieurs artistes : « Artiste 1, Artiste 2 et Artiste 3 - Titre.mp3 » (aussi « & », « feat. », « ft. »).
     *
     * @return list<array{id: string, title: string, artist: string, artists: list<string>, label: string, src: string}>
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
                'artists' => self::splitArtists($artist),
                'label' => '' !== $artist ? $artist.' — '.$title : $title,
                'src' => '/blind_test/'.rawurlencode($file),
            ];
        }
        usort($tracks, static fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $tracks;
    }

    /** @return list<string> « Alain Chabat et Gérard Darmon » → ['Alain Chabat', 'Gérard Darmon'] */
    public static function splitArtists(string $artist): array
    {
        $parts = preg_split('/\s*(?:,|&|\s(?:et|and|feat\.?|ft\.?|featuring|with|x)\s)\s*/iu', $artist) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $a) => '' !== $a));
    }

    /**
     * Ce qui rapporte des points pour un extrait : le titre (clé « t »), puis chaque artiste (« a0 », « a1 »…).
     *
     * @param array{title: string, artist?: string, artists?: list<string>} $track
     *
     * @return list<array{key: string, label: string, artist: bool}>
     */
    public static function parts(array $track): array
    {
        $parts = [['key' => 't', 'label' => $track['title'], 'artist' => false]];
        foreach ($track['artists'] ?? self::splitArtists($track['artist'] ?? '') as $i => $artist) {
            $parts[] = ['key' => 'a'.$i, 'label' => $artist, 'artist' => true];
        }

        return $parts;
    }

    /** @return array{id: string, title: string, artist: string, artists: list<string>, label: string, src: string}|null */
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

    /**
     * Correction de l'arbitre : l'équipe a-t-elle trouvé le titre (« t ») ou l'artiste n° i (« ai ») de l'extrait
     * n°$track (déjà révélé) ?
     */
    public function mark(Round $round, Team $team, int $track, string $part, bool $found): void
    {
        $this->mutateManche($round, function (array $manche) use ($team, $track, $part, $found) {
            if ('reveal' !== $manche['phase']) {
                throw new GameException('Les corrections se font pendant la révélation.');
            }
            if ($track < 0 || $track > $manche['index']) {
                throw new GameException('Cette musique n\'est pas encore révélée.');
            }
            $info = $this->findTrack($manche['tracks'][$track] ?? '');
            if (null === $info || !\in_array($part, array_column(self::parts($info), 'key'), true)) {
                throw new GameException('Réponse inconnue pour cette musique.');
            }
            $marks = $manche['marks'][(string) $track][(string) $team->getId()] ?? [];
            $marks = \is_array($marks) ? $marks : [];
            $marks[$part] = $found;
            $manche['marks'][(string) $track][(string) $team->getId()] = $marks;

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

            // Dernier extrait révélé : on compte les points (1 par titre, 1 par artiste) et on désigne le vainqueur.
            $points = [];
            foreach ($round->getGame()->getTeams() as $team) {
                $points[(string) $team->getId()] = 0;
                foreach (array_keys($manche['tracks']) as $t) {
                    $points[(string) $team->getId()] += $this->judge($round, $manche, $t, $team)['points'];
                }
            }
            arsort($points);
            $counts = array_values($points);
            $winnerId = (\count($counts) > 1 && $counts[0] === $counts[1]) ? null : (int) array_key_first($points);
            $manche['points'] = $points;
            $manche['winner'] = $winnerId;
            $manche['phase'] = 'done';
            $blind['manches'][$i] = $manche;

            $winner = null === $winnerId ? null : $round->getGame()->getTeams()->findFirst(static fn (int $k, Team $t) => $t->getId() === $winnerId);
            $score = implode(' à ', $counts).' pt'.(max($counts ?: [0]) > 1 ? 's' : '');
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
     * Résultat de l'épreuve : le plus de manches gagnées (hors bonus), puis le plus de points ; null = égalité.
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
            foreach ($manche['points'] ?? $manche['found'] ?? [] as $teamId => $count) {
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
        $score = [];
        $scoreMax = 0;
        foreach ($teams as $team) {
            $score[$team->getId()] = 0;
        }
        if (null !== $manche) {
            $answers = $manche['answers'];
            foreach ($manche['tracks'] as $t => $id) {
                $revealed = 'done' === $manche['phase'] || ('reveal' === $manche['phase'] && $t <= $manche['index']);
                $track = $this->findTrack($id) ?? ['id' => $id, 'title' => $id, 'artist' => '', 'artists' => [], 'label' => $id, 'src' => '/blind_test/'.rawurlencode($id)];
                $row = ['n' => $t + 1, 'revealed' => $revealed, 'src' => $track['src'], 'found' => [], 'finders' => [], 'points' => []];
                if ($revealed) {
                    $row += ['title' => $track['title'], 'artist' => $track['artist'], 'label' => $track['label'], 'parts' => self::parts($track), 'max' => \count(self::parts($track))];
                    foreach ($teams as $team) {
                        $judged = $this->judge($round, $manche, $t, $team);
                        $row['found'][$team->getId()] = $judged['found'];
                        $row['finders'][$team->getId()] = $judged['finders'];
                        $row['corrected'][$team->getId()] = $judged['corrected'];
                        $row['points'][$team->getId()] = $judged['points'];
                        $score[$team->getId()] = ($score[$team->getId()] ?? 0) + $judged['points'];
                    }
                    $scoreMax += $row['max'];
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
                $history[] = ['n' => $i + 1, 'winner' => $m['winner'], 'points' => $m['points'] ?? $m['found'] ?? [], 'bonus' => $m['bonus']];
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
            'score' => $score,
            'score_max' => $scoreMax,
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
     * Une réponse rapporte-t-elle au moins un point pour l'extrait (titre ou un des artistes) ?
     *
     * @param array{title: string, artist?: string, artists?: list<string>} $track
     */
    public static function matches(string $answer, array $track): bool
    {
        return [] !== self::partsFound($answer, $track);
    }

    /**
     * Ce que rapporte une ligne de réponse : clés des parties reconnues (« t » = titre, « a0 », « a1 »… = artistes).
     * Sans tenir compte des accents, de la ponctuation, des articles, et avec une petite tolérance aux fautes de frappe.
     * Une ligne peut tout donner à la fois : « Mark Ronson et Bruno Mars - Uptown Funk ». L'arbitre corrige les cas limites.
     *
     * @param array{title: string, artist?: string, artists?: list<string>} $track
     *
     * @return list<string>
     */
    public static function partsFound(string $answer, array $track): array
    {
        // La ligne entière, puis chacun de ses morceaux (« Artiste - Titre », « Titre par Artiste », « A, B et C »…).
        $pieces = preg_split('/\s+[-–—\/:|]\s+|[,;()\[\]]|\s(?:par|by|de|avec|with|et|and|feat\.?|ft\.?|featuring|x)\s|&/iu', $answer) ?: [];
        $guesses = array_values(array_unique(array_filter(
            array_map(self::normalize(...), [$answer, ...$pieces]),
            static fn (string $g) => mb_strlen($g) >= 2,
        )));
        if ([] === $guesses) {
            return [];
        }
        $found = [];
        foreach (self::parts($track) as $part) {
            $targets = [$part['label']];
            if (!$part['artist']) {
                $targets[] = (string) preg_replace('/\s*[(\[].*?[)\]]\s*/u', ' ', $part['label']); // « (feat. …) », « [Remix] »
            }
            foreach ($guesses as $guess) {
                if (self::close($guess, $targets, $part['artist'])) {
                    $found[] = $part['key'];
                    break;
                }
            }
        }

        return $found;
    }

    /** @param list<string> $targets */
    private static function close(string $guess, array $targets, bool $artist): bool
    {
        foreach ($targets as $target) {
            $target = self::normalize($target);
            $len = mb_strlen($target);
            if ($len < 2) {
                continue;
            }
            if ($guess === $target
                || ($len >= 4 && str_contains(' '.$guess.' ', ' '.$target.' '))
                // Un morceau du titre ; pour un artiste, seulement la fin du nom (« Del Rio », pas le prénom seul).
                || (mb_strlen($guess) >= 4 && mb_strlen($guess) * 2 >= $len && ($artist ? str_ends_with($target, ' '.$guess) : str_contains($target, $guess)))
                || ($len >= 5 && \strlen($guess) <= 255 && \strlen($target) <= 255 && levenshtein($guess, $target) <= max(1, intdiv($len, 5)))) {
                return true;
            }
            // Un artiste peut être donné par son seul nom de famille : « Goldman », « Bruno Mars » → « Mars ».
            $words = explode(' ', $target);
            $last = end($words);
            if ($artist && \count($words) > 1 && mb_strlen($last) >= 4
                && ($guess === $last || (mb_strlen($last) >= 6 && levenshtein($guess, $last) <= 1))) {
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
     * Ce que l'équipe a trouvé pour l'extrait n°$t : pour chaque partie (titre, artistes), trouvée ou non (correction de
     * l'arbitre, sinon détection automatique dans les listes), les joueurs qui l'ont donnée, et le total de points.
     *
     * @param array<string, mixed> $manche
     *
     * @return array{found: array<string, bool>, finders: array<string, list<array{name: string, answer: string}>>, corrected: array<string, bool>, points: int}
     */
    private function judge(Round $round, array $manche, int $t, Team $team): array
    {
        $track = $this->findTrack($manche['tracks'][$t]);
        if (null === $track) {
            return ['found' => [], 'finders' => [], 'corrected' => [], 'points' => 0];
        }
        $marks = $manche['marks'][(string) $t][(string) $team->getId()] ?? [];
        $marks = \is_array($marks) ? $marks : [];
        $result = ['found' => [], 'finders' => [], 'corrected' => [], 'points' => 0];
        $parts = self::parts($track);
        foreach ($parts as $part) {
            $result['finders'][$part['key']] = [];
        }
        foreach ($round->getLineup($team) as $p) {
            $seen = [];
            foreach ($manche['answers'][(string) $p->getPlayer()->getId()] ?? [] as $answer) {
                foreach (self::partsFound($answer, $track) as $key) {
                    if (!isset($seen[$key])) {
                        $seen[$key] = true;
                        $result['finders'][$key][] = ['name' => $p->getPlayer()->getName(), 'answer' => $answer];
                    }
                }
            }
        }
        foreach ($parts as $part) {
            $key = $part['key'];
            $result['corrected'][$key] = isset($marks[$key]);
            $result['found'][$key] = isset($marks[$key]) ? (bool) $marks[$key] : [] !== $result['finders'][$key];
            $result['points'] += (int) $result['found'][$key];
        }

        return $result;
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

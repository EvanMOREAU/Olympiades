<?php

namespace App\Service;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Round;
use App\Enum\MiniGame;
use App\Enum\ParticipantStatus;
use App\Enum\RoundStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * « Le doublage express » : chaque joueur en lice reçoit une scène (les vidéos de public/video_epreuves),
 * l'organisateur enregistre sa voix par-dessus avec le micro de l'écran de jeu, puis les doublages sont rejoués.
 *
 * Les enregistrements audio sont stockés dans var/dubbing/<code de la partie>/ et supprimés avec la partie.
 * État dans Round::state['dub'] : videos (joueur → fichier vidéo) et takes (joueur → enregistrement).
 */
class DubbingManager
{
    /** Taille maximale d'un enregistrement (une minute d'audio compressé pèse moins d'1 Mo). */
    public const MAX_BYTES = 6 * 1024 * 1024;

    /** Types audio acceptés → extension du fichier stocké. */
    private const EXTENSIONS = ['audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'video/webm' => 'webm'];

    private readonly string $videoDir;
    private readonly string $storageDir;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
    ) {
        $this->videoDir = $projectDir.'/public/video_epreuves';
        $this->storageDir = $projectDir.'/var/dubbing';
    }

    /**
     * Scènes disponibles (tous les .mp4 de public/video_epreuves), triées par titre.
     *
     * @return list<array{id: string, label: string, src: string}>
     */
    public function videos(): array
    {
        $videos = [];
        foreach (glob($this->videoDir.'/*.mp4') ?: [] as $path) {
            $file = basename($path);
            $label = trim((string) preg_replace('/\s+/u', ' ', preg_replace('/\[[^\]]*\]/u', '', pathinfo($file, \PATHINFO_FILENAME)) ?? ''));
            $videos[] = ['id' => $file, 'label' => '' !== $label ? $label : $file, 'src' => '/video_epreuves/'.rawurlencode($file)];
        }
        usort($videos, static fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $videos;
    }

    /** @return array{id: string, label: string, src: string}|null */
    public function findVideo(string $id): ?array
    {
        foreach ($this->videos() as $video) {
            if ($video['id'] === $id) {
                return $video;
            }
        }

        return null;
    }

    /**
     * Donne une scène à un joueur : celle demandée, sinon une scène encore inutilisée dans l'épreuve (au hasard).
     *
     * @return array{id: string, label: string, src: string}
     */
    public function assignVideo(Round $round, Player $player, ?string $videoId): array
    {
        $this->assertDubbing($round);
        $this->assertInLineup($round, $player);
        $dub = $round->getDub();

        if (null !== $videoId && '' !== $videoId) {
            $video = $this->findVideo($videoId) ?? throw new GameException('Cette scène n\'existe pas.');
        } else {
            $all = $this->videos();
            if ([] === $all) {
                throw new GameException('Aucune vidéo dans public/video_epreuves.');
            }
            $used = array_map('strval', $dub['videos']);
            $free = array_values(array_filter($all, static fn (array $v) => !\in_array($v['id'], $used, true)));
            $pool = [] !== $free ? $free : $all;
            $video = $pool[array_rand($pool)];
        }

        $dub['videos'][$player->getId()] = $video['id'];
        $this->save($round, $dub);

        return $video;
    }

    /**
     * Scène d'un joueur : celle qu'il a déjà, sinon une scène au hasard (utilisé par le téléphone du joueur).
     *
     * @return array{id: string, label: string, src: string}
     */
    public function ensureVideo(Round $round, Player $player): array
    {
        $this->assertDubbing($round);
        $this->assertInLineup($round, $player);
        $current = $round->getDub()['videos'][$player->getId()] ?? null;

        return (null !== $current ? $this->findVideo((string) $current) : null) ?? $this->assignVideo($round, $player, null);
    }

    /** Enregistre (ou remplace) le doublage d'un joueur. */
    public function store(Round $round, Player $player, UploadedFile $file): void
    {
        $this->assertDubbing($round);
        $this->assertInLineup($round, $player);
        $dub = $round->getDub();
        if (!isset($dub['videos'][$player->getId()])) {
            throw new GameException('Choisis d\'abord la scène à doubler.');
        }
        if (!$file->isValid() || $file->getSize() < 1) {
            throw new GameException('L\'enregistrement est vide ou a échoué.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new GameException('L\'enregistrement est trop volumineux.');
        }
        $mime = strtolower(explode(';', (string) $file->getClientMimeType())[0]);
        $ext = self::EXTENSIONS[$mime] ?? throw new GameException('Format audio non pris en charge.');

        $this->deleteTake($round, $dub, $player);
        $name = \sprintf('r%d_p%d_%d.%s', $round->getId(), $player->getId(), time(), $ext);
        $file->move($this->gameDir($round->getGame()), $name);

        $dub['takes'][$player->getId()] = ['file' => $name, 'mime' => 'audio/'.('m4a' === $ext ? 'mp4' : $ext), 'at' => time()];
        $this->save($round, $dub);
    }

    /** Supprime le doublage d'un joueur (pour le refaire). */
    public function clear(Round $round, Player $player): void
    {
        $this->assertDubbing($round);
        $dub = $round->getDub();
        $this->deleteTake($round, $dub, $player);
        unset($dub['takes'][$player->getId()]);
        $this->save($round, $dub);
    }

    /** @return array{path: string, mime: string}|null */
    public function takeFile(Round $round, Player $player): ?array
    {
        $take = $round->getDub()['takes'][$player->getId()] ?? null;
        if (null === $take) {
            return null;
        }
        $path = $this->gameDir($round->getGame()).'/'.basename((string) $take['file']);

        return is_file($path) ? ['path' => $path, 'mime' => (string) $take['mime']] : null;
    }

    /**
     * Doublages à projeter, dans l'ordre : 1er joueur de chaque équipe, puis 2e de chaque équipe… (alternance pour le vote).
     *
     * @return list<array{player: int, name: string, team: string, teamNo: int, emoji: string, color: string, video: string}>
     */
    public function playlist(Round $round): array
    {
        $dub = $round->getDub();
        $lanes = [];
        foreach ($round->getGame()->getTeams() as $team) {
            $lanes[] = [$team, array_values(array_filter(
                $round->getLineup($team),
                static fn ($p) => ParticipantStatus::Eliminated !== $p->getStatus() && isset($dub['takes'][$p->getPlayer()->getId()], $dub['videos'][$p->getPlayer()->getId()]),
            ))];
        }
        $list = [];
        $rounds = max(array_map(static fn (array $lane) => \count($lane[1]), $lanes) ?: [0]);
        for ($i = 0; $i < $rounds; ++$i) {
            foreach ($lanes as $lane => [$team, $players]) {
                if (isset($players[$i])) {
                    $player = $players[$i]->getPlayer();
                    $list[] = ['player' => $player->getId(), 'name' => $player->getName(), 'team' => $team->getName(), 'teamNo' => $lane + 1, 'emoji' => $team->getEmoji(), 'color' => $team->getColor(), 'video' => (string) $dub['videos'][$player->getId()]];
                }
            }
        }

        return $list;
    }

    /**
     * Projection des doublages sur l'écran, pilotée depuis le téléphone d'un arbitre (et par l'écran lui-même
     * pour enchaîner : « next » avec « from » = le passage qu'il vient de finir, ignoré si l'arbitre a déjà changé de passage).
     * L'état {on, index, n} est dans Round::state['dub']['show'] ; « n » change à chaque ordre, l'écran réagit à ce changement.
     */
    public function show(Round $round, string $op, ?int $from = null): void
    {
        $this->assertDubbing($round);
        $total = \count($this->playlist($round));
        if ($total < 1) {
            throw new GameException('Aucun doublage enregistré à projeter.');
        }
        $dub = $round->getDub();
        $show = $dub['show'];
        if ('start' !== $op && !$show['on']) {
            throw new GameException('La projection n\'est pas lancée.');
        }
        if (null !== $from && $from !== $show['index']) {
            return; // l'arbitre a déjà changé de passage : on ne fait rien
        }
        switch ($op) {
            case 'start':
                $show['on'] = true;
                $show['index'] = 0;
                break;
            case 'next':
                if ($show['index'] + 1 >= $total) {
                    $show['on'] = false; // dernier passage terminé
                } else {
                    ++$show['index'];
                }
                break;
            case 'prev':
                $show['index'] = max(0, $show['index'] - 1);
                break;
            case 'replay':
                break;
            case 'stop':
                $show['on'] = false;
                break;
            default:
                throw new GameException('Action inconnue.');
        }
        ++$show['n'];
        $dub['show'] = $show;
        $this->save($round, $dub);
    }

    /** Supprime les enregistrements d'une partie (appelé à sa fermeture). */
    public function purge(Game $game): void
    {
        (new Filesystem())->remove($this->gameDir($game));
    }

    private function gameDir(Game $game): string
    {
        return $this->storageDir.'/'.preg_replace('/[^A-Za-z0-9]/', '', $game->getCode());
    }

    private function assertDubbing(Round $round): void
    {
        if (MiniGame::DoublageExpress !== $round->getType()) {
            throw new GameException('Cette action n\'existe que pour le doublage express.');
        }
        if (RoundStatus::Playing !== $round->getStatus()) {
            throw new GameException('Le doublage se fait pendant l\'épreuve (après le coup d\'envoi).');
        }
    }

    private function assertInLineup(Round $round, Player $player): void
    {
        $participant = $round->getParticipantFor($player);
        if (null === $participant || ParticipantStatus::Eliminated === $participant->getStatus()) {
            throw new GameException('Ce joueur ne participe pas à l\'épreuve.');
        }
    }

    /** @param array{videos: array<int, string>, takes: array<int, array{file: string, mime: string, at: int}>, show: array{on: bool, index: int, n: int}} $dub */
    private function deleteTake(Round $round, array $dub, Player $player): void
    {
        $take = $dub['takes'][$player->getId()] ?? null;
        if (null !== $take) {
            (new Filesystem())->remove($this->gameDir($round->getGame()).'/'.basename((string) $take['file']));
        }
    }

    /** @param array{videos: array<int, string>, takes: array<int, array{file: string, mime: string, at: int}>, show: array{on: bool, index: int, n: int}} $dub */
    private function save(Round $round, array $dub): void
    {
        $state = $round->getState();
        $state['dub'] = $dub;
        $round->setState($state);
        $this->em->flush();
    }
}

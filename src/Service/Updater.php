<?php

namespace App\Service;

use App\Repository\GameRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Mise à jour du site depuis le dépôt GitHub : `git fetch` + fast-forward, puis dépendances, migrations,
 * assets et cache. Le travail est fait par la commande `app:update` (processus détaché lancé depuis le panel
 * /admin/mise-a-jour) ; l'avancement est écrit dans var/update/status.json et var/update/update.log.
 *
 * Garde-fous : un seul passage à la fois (verrou), jamais de force (une divergence ou des fichiers modifiés
 * à la main arrêtent la mise à jour), retour à la version précédente si une étape échoue, et un « mode
 * maintenance » (503) pendant que les fichiers changent.
 */
class Updater
{
    /** Fichier déposé dans var/update quand le code a changé : le serveur web doit vider son OPcache. */
    public const OPCACHE_MARKER = 'opcache-reset';

    /** Durée maximale d'une mise à jour avant de la considérer plantée (verrou et mode maintenance). */
    public const MAX_DURATION = 1200;

    private readonly string $stateDir;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%env(UPDATE_REPOSITORY)%')] private readonly string $repository,
        #[Autowire('%env(UPDATE_BRANCH)%')] private readonly string $branch,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        private readonly LockFactory $lockFactory,
        private readonly GameRepository $games,
    ) {
        $this->stateDir = $projectDir.'/var/update';
    }

    // ---- Lecture de l'état -----------------------------------------------------------

    /**
     * État du dépôt local par rapport à la dernière version connue du dépôt distant (sans accès réseau).
     *
     * @return array{repository: bool, branch: string, currentBranch: ?string, repositoryUrl: string, current: ?array<string, string>, remote: ?array<string, string>, behind: int, ahead: int, commits: list<array<string, string>>, dirty: list<string>, error: ?string}
     */
    public function status(): array
    {
        $status = ['repository' => false, 'branch' => $this->branch, 'currentBranch' => null, 'repositoryUrl' => $this->repository, 'current' => null, 'remote' => null, 'behind' => 0, 'ahead' => 0, 'commits' => [], 'dirty' => [], 'error' => null];

        if (!$this->isRepository()) {
            $status['error'] = 'Ce dossier n\'est pas un dépôt git : clone le dépôt sur le serveur (git clone '.$this->repository.') pour activer les mises à jour.';

            return $status;
        }
        $status['repository'] = true;
        $status['currentBranch'] = trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'])->getOutput());
        $status['current'] = $this->commit('HEAD');
        $status['remote'] = $this->commit('origin/'.$this->branch);
        $status['dirty'] = $this->dirtyFiles();

        if (null !== $status['remote']) {
            $status['behind'] = (int) trim($this->git(['rev-list', '--count', 'HEAD..origin/'.$this->branch])->getOutput());
            $status['ahead'] = (int) trim($this->git(['rev-list', '--count', 'origin/'.$this->branch.'..HEAD'])->getOutput());
            $log = $this->git(['log', '--max-count=30', '--format=%h%x1f%s%x1f%an%x1f%cI', 'HEAD..origin/'.$this->branch])->getOutput();
            foreach (array_filter(explode("\n", trim($log))) as $line) {
                [$short, $subject, $author, $date] = array_pad(explode("\x1f", $line), 4, '');
                $status['commits'][] = ['short' => $short, 'subject' => $subject, 'author' => $author, 'date' => $date];
            }
        }

        return $status;
    }

    /** Interroge GitHub (git fetch) puis renvoie l'état. */
    public function check(): array
    {
        if ($this->isRepository()) {
            $this->ensureRemote();
            $fetch = $this->git(['fetch', '--prune', 'origin', $this->branch], 90);
            if (!$fetch->isSuccessful()) {
                $status = $this->status();
                $status['error'] = 'Impossible de joindre le dépôt : '.$this->shorten($fetch->getErrorOutput() ?: $fetch->getOutput());

                return $status;
            }
        }

        return $this->status();
    }

    /** Parties jouées en ce moment (l'écran de jeu a donné signe de vie récemment) : une mise à jour les interromprait. */
    public function activeGames(): int
    {
        return $this->games->countActiveSince(new \DateTimeImmutable('-2 minutes'));
    }

    /** @return array{state: string, startedAt: ?int, finishedAt: ?int, from: ?string, to: ?string, steps: list<array{id: string, label: string, status: string, detail?: string}>, error: ?string, message: ?string} */
    public function lastRun(): array
    {
        $default = ['state' => 'idle', 'startedAt' => null, 'finishedAt' => null, 'from' => null, 'to' => null, 'steps' => [], 'error' => null, 'message' => null];
        $file = $this->stateDir.'/status.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $run = \is_array($data) ? array_replace($default, $data) : $default;

        // Un processus arrêté ou planté ne doit pas rester « en cours » : plus personne ne tient le verrou.
        if ('running' === $run['state'] && time() - (int) $run['startedAt'] > 20) {
            $lock = $this->lockFactory->createLock('app-update', self::MAX_DURATION);
            if ($lock->acquire()) {
                $lock->release();
                $run['state'] = 'failed';
                $run['error'] = 'La mise à jour s\'est arrêtée avant la fin (processus interrompu).';
            }
        }

        return $run;
    }

    public function isRunning(): bool
    {
        return 'running' === $this->lastRun()['state'];
    }

    /** Dernières lignes du journal de la mise à jour. */
    public function logTail(int $lines = 80): string
    {
        $file = $this->stateDir.'/update.log';
        if (!is_file($file)) {
            return '';
        }
        $content = (string) file_get_contents($file, false, null, max(0, (int) filesize($file) - 20000));

        return implode("\n", \array_slice(explode("\n", rtrim($content)), -$lines));
    }

    /** Le site est en cours de mise à jour (utilisé pour répondre 503 aux visiteurs). */
    public function isMaintenance(): bool
    {
        $file = $this->stateDir.'/maintenance.json';
        if (!is_file($file)) {
            return false;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return \is_array($data) && time() - (int) ($data['since'] ?? 0) < self::MAX_DURATION;
    }

    // ---- Lancement --------------------------------------------------------------------

    /** Lance `app:update` en tâche de fond : la requête web rend la main tout de suite. */
    public function launch(): void
    {
        if ($this->isRunning()) {
            throw new GameException('Une mise à jour est déjà en cours.');
        }
        $fs = new Filesystem();
        $fs->mkdir($this->stateDir);
        $this->writeStatus(['state' => 'running', 'startedAt' => time(), 'finishedAt' => null, 'from' => null, 'to' => null, 'steps' => [], 'error' => null, 'message' => 'Démarrage…']);
        file_put_contents($this->stateDir.'/update.log', '['.date('H:i:s')."] Mise à jour demandée depuis le panel.\n");

        $php = (new PhpExecutableFinder())->find(false) ?: 'php';
        $console = $this->projectDir.'/bin/console';
        $log = $this->stateDir.'/update.log';
        $env = ['APP_ENV' => $this->environment];

        if ('\\' === \DIRECTORY_SEPARATOR) {
            $command = \sprintf('start "" /B "%s" "%s" app:update --no-interaction >> "%s" 2>&1', $php, $console, $log);
        } else {
            $command = \sprintf('nohup %s %s app:update --no-interaction >> %s 2>&1 &', escapeshellarg($php), escapeshellarg($console), escapeshellarg($log));
        }
        $process = Process::fromShellCommandline($command, $this->projectDir, $env, null, 15);
        $process->run(); // rend la main immédiatement : le processus de mise à jour est détaché
    }

    /**
     * Fait la mise à jour (appelé par la commande app:update, en dehors du serveur web).
     *
     * @param callable(string): void $log          reçoit chaque ligne du journal
     * @param bool                   $build        false : uniquement la partie git (tests)
     */
    public function run(callable $log, bool $build = true): bool
    {
        $lock = $this->lockFactory->createLock('app-update', self::MAX_DURATION);
        if (!$lock->acquire()) {
            $log('Une autre mise à jour est déjà en cours.');

            return false;
        }

        $fs = new Filesystem();
        $fs->mkdir($this->stateDir);
        $run = ['state' => 'running', 'startedAt' => time(), 'finishedAt' => null, 'from' => null, 'to' => null, 'steps' => [], 'error' => null, 'message' => 'En cours…'];
        $before = null;
        $merged = false;
        $composerChanged = false;

        $emit = function (string $line) use ($log): void {
            $log($line);
            file_put_contents($this->stateDir.'/update.log', '['.date('H:i:s').'] '.$line."\n", \FILE_APPEND);
        };
        $step = function (string $id, string $label, callable $work) use (&$run, $emit): void {
            $run['steps'][] = ['id' => $id, 'label' => $label, 'status' => 'running'];
            $index = \count($run['steps']) - 1;
            $this->writeStatus($run);
            $emit('▶ '.$label);
            try {
                $detail = $work();
                $run['steps'][$index]['status'] = 'done';
                if (\is_string($detail) && '' !== $detail) {
                    $run['steps'][$index]['detail'] = $detail;
                }
            } catch (\Throwable $e) {
                $run['steps'][$index]['status'] = 'failed';
                $run['steps'][$index]['detail'] = $e->getMessage();
                $this->writeStatus($run);
                throw $e;
            }
            $this->writeStatus($run);
        };

        file_put_contents($this->stateDir.'/update.log', '');
        $this->writeStatus($run);

        try {
            $step('check', 'Récupération des nouveautés depuis GitHub', function () use ($emit) {
                if (!$this->isRepository()) {
                    throw new GameException('Ce dossier n\'est pas un dépôt git.');
                }
                $this->ensureRemote();
                $this->exec(['git', '-c', 'safe.directory='.$this->projectDir, 'fetch', '--prune', 'origin', $this->branch], $emit, 120);
            });

            $step('verify', 'Vérification du dépôt local', function () use (&$before, &$run) {
                $current = trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'])->getOutput());
                if ($current !== $this->branch) {
                    throw new GameException(\sprintf('Le site est sur la branche « %s », pas « %s » : mise à jour annulée.', $current, $this->branch));
                }
                if ([] !== $dirty = $this->dirtyFiles()) {
                    throw new GameException('Des fichiers du site ont été modifiés à la main, mise à jour annulée pour ne rien écraser : '.implode(', ', \array_slice($dirty, 0, 8)));
                }
                if ($this->git(['rev-parse', '--verify', '--quiet', 'origin/'.$this->branch])->getExitCode() > 0) {
                    throw new GameException('La branche « '.$this->branch.' » est introuvable sur le dépôt.');
                }
                if ((int) trim($this->git(['rev-list', '--count', 'origin/'.$this->branch.'..HEAD'])->getOutput()) > 0) {
                    throw new GameException('Le site contient des modifications absentes du dépôt (historique divergent) : mise à jour annulée.');
                }
                $before = trim($this->git(['rev-parse', 'HEAD'])->getOutput());
                $run['from'] = substr($before, 0, 7);
                $behind = (int) trim($this->git(['rev-list', '--count', 'HEAD..origin/'.$this->branch])->getOutput());

                return $behind > 0 ? $behind.' nouveauté'.($behind > 1 ? 's' : '') : 'déjà à jour';
            });

            $target = trim($this->git(['rev-parse', 'origin/'.$this->branch])->getOutput());
            if ($target === $before) {
                $run['to'] = $run['from'];
                $this->finish($run, 'success', 'Le site est déjà à jour.', null);
                $emit('✔ Déjà à jour.');

                return true;
            }

            // À partir d'ici les fichiers vont changer : les visiteurs reçoivent « maintenance » (leurs écrans se rétablissent seuls).
            file_put_contents($this->stateDir.'/maintenance.json', json_encode(['since' => time()]));

            $step('code', 'Mise à jour du code', function () use ($emit, $target, $before, &$merged, &$composerChanged, &$run) {
                $this->exec(['git', '-c', 'safe.directory='.$this->projectDir, 'merge', '--ff-only', $target], $emit, 120);
                $merged = true;
                $run['to'] = substr($target, 0, 7);
                $changed = array_filter(explode("\n", $this->git(['diff', '--name-only', $before, $target])->getOutput()));
                $composerChanged = [] !== array_intersect($changed, ['composer.json', 'composer.lock']);

                return \count($changed).' fichier'.(\count($changed) > 1 ? 's' : '').' modifié'.(\count($changed) > 1 ? 's' : '');
            });

            if ($build) {
                $this->build($step, $emit, $composerChanged);
            }

            $this->finish($run, 'success', 'Mise à jour terminée : '.$run['from'].' → '.$run['to'], null);
            $emit('✔ Terminé : '.$run['from'].' → '.$run['to']);

            return true;
        } catch (\Throwable $e) {
            $emit('✖ '.$e->getMessage());
            if ($merged && null !== $before) {
                $emit('↩ Retour à la version précédente ('.substr($before, 0, 7).')…');
                try {
                    $this->exec(['git', '-c', 'safe.directory='.$this->projectDir, 'reset', '--hard', $before], $emit, 60);
                    if ($build && $composerChanged) {
                        $this->composer($emit);
                    }
                    if ($build) {
                        $this->console(['cache:clear'], $emit, 180);
                    }
                    $emit('↩ Ancienne version restaurée.');
                } catch (\Throwable $rollback) {
                    $emit('⚠ Retour en arrière impossible : '.$rollback->getMessage());
                }
            }
            $this->finish($run, 'failed', null, $e->getMessage());

            return false;
        } finally {
            // Le code PHP a changé (mise à jour ou retour en arrière) : le serveur web devra vider son OPcache.
            if ($merged) {
                touch($this->stateDir.'/'.self::OPCACHE_MARKER);
            }
            @unlink($this->stateDir.'/maintenance.json');
            $lock->release();
        }
    }

    /**
     * À appeler depuis le serveur web (PHP-FPM) : vrai une seule fois après une mise à jour qui a changé le code.
     * La mise à jour tourne en ligne de commande et ne peut pas vider l'OPcache de PHP-FPM elle-même ; or, avec
     * opcache.validate_timestamps=0, PHP-FPM continuerait d'exécuter l'ancienne version des fichiers modifiés.
     */
    public function consumeOpcacheReset(): bool
    {
        $marker = $this->stateDir.'/'.self::OPCACHE_MARKER;

        return is_file($marker) && @unlink($marker); // un seul processus gagne la suppression
    }

    // ---- Étapes de construction ---------------------------------------------------------

    private function build(callable $step, callable $emit, bool $composerChanged): void
    {
        if ($composerChanged || !is_dir($this->projectDir.'/vendor')) {
            $step('composer', 'Installation des dépendances (composer)', fn () => $this->composer($emit));
        }
        $step('importmap', 'Bibliothèques JavaScript', fn () => $this->console(['importmap:install'], $emit, 180));
        $step('migrations', 'Mise à jour de la base de données', fn () => $this->console(['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration'], $emit, 180));
        if ('prod' === $this->environment) {
            $step('assets', 'Compilation des assets', fn () => $this->console(['asset-map:compile'], $emit, 180));
        }
        $step('cache', 'Vidage du cache', function () use ($emit) {
            $this->console(['cache:clear'], $emit, 180);
        });
    }

    private function composer(callable $emit): void
    {
        $args = ['install', '--no-interaction', '--prefer-dist', '--optimize-autoloader'];
        if ('prod' === $this->environment) {
            $args[] = '--no-dev';
        }
        $phar = $this->projectDir.'/composer.phar';
        if (is_file($phar)) {
            $command = [(new PhpExecutableFinder())->find(false) ?: 'php', $phar, ...$args];
        } else {
            $composer = $_SERVER['COMPOSER_BIN'] ?? (new ExecutableFinder())->find('composer');
            if (null === $composer) {
                throw new GameException('Composer est introuvable sur le serveur (installe-le ou définis COMPOSER_BIN).');
            }
            $command = [$composer, ...$args];
        }
        $this->exec($command, $emit, 900, [
            'COMPOSER_NO_INTERACTION' => '1',
            'COMPOSER_HOME' => $_SERVER['COMPOSER_HOME'] ?? ((!isset($_SERVER['HOME']) && !isset($_SERVER['APPDATA'])) ? $this->projectDir.'/var/composer' : false),
        ]);
    }

    /** @param list<string> $args */
    private function console(array $args, callable $emit, int $timeout): void
    {
        $this->exec([(new PhpExecutableFinder())->find(false) ?: 'php', $this->projectDir.'/bin/console', ...$args, '--no-ansi'], $emit, $timeout, ['APP_ENV' => $this->environment]);
    }

    // ---- Outils ---------------------------------------------------------------------------

    /**
     * @param list<string>              $command
     * @param array<string, string|false> $env
     */
    private function exec(array $command, callable $emit, int $timeout, array $env = []): void
    {
        $env = array_filter($env + ['GIT_TERMINAL_PROMPT' => '0'], static fn ($v) => false !== $v);
        $process = new Process($command, $this->projectDir, $env, null, $timeout);
        $process->run(static function (string $type, string $buffer) use ($emit): void {
            foreach (preg_split('/\R/', rtrim($buffer)) ?: [] as $line) {
                if ('' !== trim($line)) {
                    $emit('  '.$line);
                }
            }
        });
        if (!$process->isSuccessful()) {
            throw new GameException(\sprintf('« %s » a échoué (code %d).', implode(' ', \array_slice($command, 0, 3)), $process->getExitCode() ?? -1));
        }
    }

    private function git(array $args, int $timeout = 30): Process
    {
        $process = new Process(['git', '-c', 'safe.directory='.$this->projectDir, ...$args], $this->projectDir, ['GIT_TERMINAL_PROMPT' => '0'], null, $timeout);
        $process->run();

        return $process;
    }

    private function isRepository(): bool
    {
        $top = $this->git(['rev-parse', '--show-toplevel']);

        return $top->isSuccessful() && realpath(trim($top->getOutput())) === realpath($this->projectDir);
    }

    /** « origin » doit pointer vers le dépôt configuré. */
    private function ensureRemote(): void
    {
        $url = $this->git(['remote', 'get-url', 'origin']);
        if (!$url->isSuccessful()) {
            $this->git(['remote', 'add', 'origin', $this->repository]);
        } elseif (trim($url->getOutput()) !== $this->repository) {
            $this->git(['remote', 'set-url', 'origin', $this->repository]);
        }
    }

    /** @return list<string> fichiers suivis par git et modifiés localement (les fichiers non suivis, comme .env.local, ne comptent pas) */
    private function dirtyFiles(): array
    {
        $out = $this->git(['status', '--porcelain', '--untracked-files=no'])->getOutput();

        return array_values(array_map(static fn (string $l) => trim(substr($l, 3)), array_filter(explode("\n", $out))));
    }

    /** @return array<string, string>|null */
    private function commit(string $ref): ?array
    {
        $out = $this->git(['log', '-1', '--format=%H%x1f%h%x1f%s%x1f%an%x1f%cI', $ref]);
        if (!$out->isSuccessful()) {
            return null;
        }
        [$sha, $short, $subject, $author, $date] = array_pad(explode("\x1f", trim($out->getOutput())), 5, '');

        return ['sha' => $sha, 'short' => $short, 'subject' => $subject, 'author' => $author, 'date' => $date];
    }

    /** @param array<string, mixed> $run */
    private function finish(array &$run, string $state, ?string $message, ?string $error): void
    {
        $run['state'] = $state;
        $run['finishedAt'] = time();
        $run['message'] = $message;
        $run['error'] = $error;
        $this->writeStatus($run);
    }

    /** Écriture atomique : le panel ne lit jamais un fichier à moitié écrit. */
    private function writeStatus(array $run): void
    {
        (new Filesystem())->mkdir($this->stateDir);
        $tmp = $this->stateDir.'/status.json.'.getmypid();
        file_put_contents($tmp, json_encode($run, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
        rename($tmp, $this->stateDir.'/status.json');
    }

    private function shorten(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 300).'…' : $text;
    }
}

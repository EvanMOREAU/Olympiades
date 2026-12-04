<?php

namespace App\Tests\Service;

use App\Repository\GameRepository;
use App\Service\Updater;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Process\Process;

/**
 * Mise à jour depuis GitHub, testée avec de vrais dépôts git temporaires :
 * un dépôt « distant » (nu), un clone « serveur » (le site) et un clone « développeur » qui publie des nouveautés.
 */
class UpdaterTest extends KernelTestCase
{
    private string $root;
    private string $remote;
    private string $site;
    private string $dev;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->root = realpath(sys_get_temp_dir()).'/olympiades-update-'.bin2hex(random_bytes(4));
        $this->remote = $this->root.'/remote.git';
        $this->site = $this->root.'/site';
        $this->dev = $this->root.'/dev';
        (new Filesystem())->mkdir($this->root);

        $this->sh(['git', 'init', '--bare', '-b', 'main', $this->remote], $this->root);
        $this->sh(['git', 'clone', '-q', $this->remote, $this->dev], $this->root);
        $this->commit($this->dev, 'app.txt', 'v1', 'Première version');
        $this->sh(['git', 'push', '-q', 'origin', 'main'], $this->dev);
        $this->sh(['git', 'clone', '-q', $this->remote, $this->site], $this->root);
    }

    protected function tearDown(): void
    {
        // Les fichiers de .git sont en lecture seule sous Windows : on les rend modifiables avant de supprimer.
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $file) {
            @chmod($file->getPathname(), 0777);
        }
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    /** @param list<string> $command */
    private function sh(array $command, string $cwd): string
    {
        $process = new Process($command, $cwd, ['GIT_AUTHOR_NAME' => 'T', 'GIT_AUTHOR_EMAIL' => 't@t', 'GIT_COMMITTER_NAME' => 'T', 'GIT_COMMITTER_EMAIL' => 't@t'], null, 60);
        $process->mustRun();

        return trim($process->getOutput());
    }

    private function commit(string $repo, string $file, string $content, string $message): void
    {
        file_put_contents($repo.'/'.$file, $content);
        $this->sh(['git', 'add', '-A'], $repo);
        $this->sh(['git', 'commit', '-q', '-m', $message], $repo);
    }

    private function publish(string $file, string $content, string $message): void
    {
        $this->commit($this->dev, $file, $content, $message);
        $this->sh(['git', 'push', '-q', 'origin', 'main'], $this->dev);
    }

    private function updater(?string $dir = null): Updater
    {
        $c = static::getContainer();

        return new Updater($dir ?? $this->site, $this->remote, 'main', 'test', $c->get(LockFactory::class), $c->get(GameRepository::class));
    }

    /** @return list<string> */
    private function runUpdate(Updater $updater, ?bool &$ok = null): array
    {
        $lines = [];
        $ok = $updater->run(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }, false);

        return $lines;
    }

    public function testFolderThatIsNotARepositoryIsReported(): void
    {
        (new Filesystem())->mkdir($this->root.'/plain');

        $status = $this->updater($this->root.'/plain')->status();

        self::assertFalse($status['repository']);
        self::assertStringContainsString('dépôt git', $status['error']);
    }

    public function testCheckListsTheNewCommits(): void
    {
        $updater = $this->updater();
        self::assertSame(0, $updater->check()['behind']);

        $this->publish('app.txt', 'v2', 'Ajout du doublage');
        $this->publish('app.txt', 'v3', 'Correctif de la synchro');
        $status = $updater->check();

        self::assertSame(2, $status['behind']);
        self::assertSame(['Correctif de la synchro', 'Ajout du doublage'], array_column($status['commits'], 'subject'));
        self::assertSame([], $status['dirty']);
        self::assertSame('Première version', $status['current']['subject']);
    }

    public function testRunFastForwardsToTheLatestVersion(): void
    {
        $this->publish('app.txt', 'v2', 'Nouveauté');
        $updater = $this->updater();

        $lines = $this->runUpdate($updater, $ok);

        self::assertTrue($ok, implode("\n", $lines));
        self::assertSame('v2', file_get_contents($this->site.'/app.txt'));
        $run = $updater->lastRun();
        self::assertSame('success', $run['state']);
        self::assertNotSame($run['from'], $run['to']);
        self::assertContains('done', array_column($run['steps'], 'status'));
        self::assertFalse($updater->isMaintenance(), 'Le mode maintenance est levé à la fin.');
        self::assertFalse($updater->isRunning());
        self::assertSame(0, $updater->check()['behind']);
        self::assertTrue($updater->consumeOpcacheReset(), 'Le code a changé : le serveur web doit vider son OPcache.');
        self::assertFalse($updater->consumeOpcacheReset(), 'Une seule fois.');
    }

    public function testRunWhenAlreadyUpToDateChangesNothing(): void
    {
        $updater = $this->updater();

        $this->runUpdate($updater, $ok);

        self::assertTrue($ok);
        self::assertFalse($updater->consumeOpcacheReset(), 'Rien n\'a changé : pas besoin de vider l\'OPcache.');
        $run = $updater->lastRun();
        self::assertSame('success', $run['state']);
        self::assertSame($run['from'], $run['to']);
        self::assertStringContainsString('déjà à jour', (string) $run['message']);
    }

    public function testRunRefusesToOverwriteLocalEdits(): void
    {
        $this->publish('app.txt', 'v2', 'Nouveauté');
        file_put_contents($this->site.'/app.txt', 'modifié à la main');
        $updater = $this->updater();

        $this->runUpdate($updater, $ok);

        self::assertFalse($ok);
        self::assertSame('modifié à la main', file_get_contents($this->site.'/app.txt'), 'Rien n\'est écrasé.');
        $run = $updater->lastRun();
        self::assertSame('failed', $run['state']);
        self::assertStringContainsString('app.txt', (string) $run['error']);
        self::assertFalse($updater->isMaintenance());
    }

    public function testUntrackedFilesDoNotBlockTheUpdate(): void
    {
        $this->publish('app.txt', 'v2', 'Nouveauté');
        file_put_contents($this->site.'/.env.local', 'APP_SECRET=secret'); // fichier propre au serveur, non suivi par git

        $this->runUpdate($this->updater(), $ok);

        self::assertTrue($ok);
        self::assertSame('APP_SECRET=secret', file_get_contents($this->site.'/.env.local'));
    }

    public function testRunRefusesADivergedHistory(): void
    {
        $this->publish('app.txt', 'v2', 'Nouveauté');
        $this->commit($this->site, 'local.txt', 'hotfix', 'Correctif fait sur le serveur');

        $this->runUpdate($this->updater(), $ok);

        self::assertFalse($ok);
        self::assertSame('v1', file_get_contents($this->site.'/app.txt'));
        self::assertStringContainsString('divergent', (string) $this->updater()->lastRun()['error']);
    }

    public function testRunStopsWhenTheSiteIsOnAnotherBranch(): void
    {
        $this->sh(['git', 'checkout', '-q', '-b', 'essai'], $this->site);

        $this->runUpdate($this->updater(), $ok);

        self::assertFalse($ok);
        self::assertStringContainsString('essai', (string) $this->updater()->lastRun()['error']);
    }

    public function testOnlyOneUpdateAtATime(): void
    {
        $this->publish('app.txt', 'v2', 'Nouveauté');
        $lock = static::getContainer()->get(LockFactory::class)->createLock('app-update', 60);
        self::assertTrue($lock->acquire());

        try {
            $lines = $this->runUpdate($this->updater(), $ok);
        } finally {
            $lock->release();
        }

        self::assertFalse($ok);
        self::assertStringContainsString('déjà en cours', implode("\n", $lines));
        self::assertSame('v1', file_get_contents($this->site.'/app.txt'));
    }
}

<?php

declare(strict_types=1);

use Heritage\Foundation\Workspace\WorkspaceConfig;
use Heritage\Foundation\Workspace\WorkspaceLockManager;
use Heritage\Foundation\Workspace\WorkspaceManager;
use Heritage\Foundation\Workspace\WorkspaceStateStore;
use Symfony\Component\Process\Process;

/**
 * Recursively remove a temporary directory created during isolated Git workspace tests.
 *
 * @param  string  $dir
 * @return void
 */
function wsCleanupDir(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        $path = $item->getPathname();
        @chmod($path, 0777);
        if ($item->isDir()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }

    @rmdir($dir);
}

/**
 * Helper to create a clean temporary Git workspace with bare target repositories.
 *
 * @param  array<int, string>  $prefixes
 * @return array{root: string, mono: string, remotes: array<string, string>, manager: WorkspaceManager}
 */
function wsCreateFixture(array $prefixes): array
{
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ugarit_ws_'.bin2hex(random_bytes(4));
    $mono = $root.DIRECTORY_SEPARATOR.'monorepo';
    mkdir($mono, 0777, true);

    (new Process(['git', 'init', '-b', 'main'], $mono))->mustRun();
    (new Process(['git', 'config', 'user.name', 'Ugarit Test'], $mono))->mustRun();
    (new Process(['git', 'config', 'user.email', 'test@ugarit.local'], $mono))->mustRun();

    $remotes = [];
    $mappings = [];

    foreach ($prefixes as $prefix) {
        $slug = basename($prefix);
        $bare = $root.DIRECTORY_SEPARATOR."{$slug}.git";
        mkdir($bare, 0777, true);
        (new Process(['git', 'init', '--bare', '-b', 'main'], $bare))->mustRun();
        $remotes[$prefix] = $bare;

        $absPrefix = $mono.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $prefix);
        mkdir($absPrefix, 0777, true);
        file_put_contents($absPrefix.DIRECTORY_SEPARATOR.'README.md', "# {$slug}\n");

        $mappings[] = [
            'prefix' => $prefix,
            'repo' => $bare,
            'branch' => 'main',
            'type' => str_starts_with($prefix, 'packages/') ? 'package' : 'artifact',
            'packagist' => null,
            'private' => false,
        ];
    }

    file_put_contents($mono.DIRECTORY_SEPARATOR.'.gitignore', ".ugarit/\n");
    $manager = new WorkspaceManager($mono);
    $manager->init('ugarit-lab', 'ugarit-workspace', $mappings);

    (new Process(['git', 'add', '-A'], $mono))->mustRun();
    (new Process(['git', 'commit', '-m', 'chore: initial workspace fixture'], $mono))->mustRun();

    return ['root' => $root, 'mono' => $mono, 'remotes' => $remotes, 'manager' => $manager];
}

test('workspace config rejects duplicate prefixes, nested prefixes, and embedded token URLs', function () {
    expect(fn () => WorkspaceConfig::fromArray([
        'mappings' => [
            ['prefix' => 'packages/a', 'repo' => 'https://github.com/ugarit-web/a.git', 'type' => 'package'],
            ['prefix' => 'packages/a/sub', 'repo' => 'https://github.com/ugarit-web/sub.git', 'type' => 'package'],
        ],
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn () => WorkspaceConfig::fromArray([
        'mappings' => [
            ['prefix' => 'packages/a', 'repo' => 'https://ghp_secret@github.com/ugarit-web/a.git', 'type' => 'package'],
        ],
    ]))->toThrow(InvalidArgumentException::class);
});

test('workspace push dry-run performs zero remote mutations and zero state writes', function () {
    $fx = wsCreateFixture(['artifacts/i18n']);

    try {
        $res = $fx['manager']->sync()->push($fx['mono'], $fx['manager']->config(), changedOnly: true, dryRun: true);
        expect($res['dry_run'])->toBeTrue()
            ->and($res['results'][0]['action'])->toBe('WOULD PUSH')
            ->and(is_file($fx['manager']->state()->getStatePath()))->toBeFalse();

        // Bare remote must still have zero refs.
        $refs = $fx['manager']->subtree()->listRemoteRefs($fx['mono'], $fx['remotes']['artifacts/i18n']);
        expect($refs)->toBe([]);
    } finally {
        wsCleanupDir($fx['root']);
    }
});

test('workspace push, pull, idempotent repeat sync, delete, and rename all work cleanly', function () {
    $fx = wsCreateFixture(['artifacts/i18n']);
    $mono = $fx['mono'];
    $remote = $fx['remotes']['artifacts/i18n'];
    $manager = $fx['manager'];

    try {
        // 1. Initial Development Push (must NOT create tags).
        $first = $manager->sync()->push($mono, $manager->config(), changedOnly: true);
        expect($first['results'][0]['action'])->toBe('PUSHED');

        $refs = $manager->subtree()->listRemoteRefs($mono, $remote);
        expect($refs)->toHaveKey('refs/heads/main')
            ->and(array_filter(array_keys($refs), fn ($k) => str_starts_with($k, 'refs/tags/')))->toBe([]);

        // 2. Idempotent repeat sync: running --changed again skips with ZERO new commits.
        $beforeSha = $refs['refs/heads/main'];
        $second = $manager->sync()->push($mono, $manager->config(), changedOnly: true);
        $afterRefs = $manager->subtree()->listRemoteRefs($mono, $remote);
        expect($second['results'][0]['action'])->toBe('SKIP')
            ->and($afterRefs['refs/heads/main'])->toBe($beforeSha);

        // 3. File addition, rename, and deletion propagate accurately.
        $artDir = $mono.DIRECTORY_SEPARATOR.'artifacts'.DIRECTORY_SEPARATOR.'i18n';
        file_put_contents($artDir.DIRECTORY_SEPARATOR.'old.txt', "hello\n");
        (new Process(['git', 'add', '-A'], $mono))->mustRun();
        (new Process(['git', 'commit', '-m', 'feat: add old.txt'], $mono))->mustRun();
        $manager->sync()->push($mono, $manager->config(), changedOnly: true);

        rename($artDir.DIRECTORY_SEPARATOR.'old.txt', $artDir.DIRECTORY_SEPARATOR.'new.txt');
        unlink($artDir.DIRECTORY_SEPARATOR.'README.md');
        (new Process(['git', 'add', '-A'], $mono))->mustRun();
        (new Process(['git', 'commit', '-m', 'refactor: rename old.txt and delete README.md'], $mono))->mustRun();

        $diff = $manager->diff('artifacts/i18n');
        expect($diff['artifacts/i18n'])->not->toBeEmpty();

        $manager->sync()->push($mono, $manager->config(), changedOnly: true);
        $remoteFiles = (new Process(['git', 'ls-tree', '--name-only', 'main'], $remote))->mustRun()->getOutput();
        expect($remoteFiles)->toContain('new.txt')
            ->and($remoteFiles)->not->toContain('old.txt')
            ->and($remoteFiles)->not->toContain('README.md');

        // 4. Separate Release Tagging operation + immutable tag protection.
        $tagRes = $manager->sync()->tag($mono, $manager->config(), 'artifacts/i18n', '1.00.00');
        expect($tagRes['tag'])->toBe('v1.00.00');
        expect(fn () => $manager->sync()->tag($mono, $manager->config(), 'artifacts/i18n', '1.00.00'))
            ->toThrow(RuntimeException::class);

        // 5. Upstream commit pulled cleanly back into monorepo.
        $extClone = $fx['root'].DIRECTORY_SEPARATOR.'ext-clone';
        (new Process(['git', 'clone', $remote, $extClone]))->mustRun();
        (new Process(['git', 'config', 'user.name', 'Upstream'], $extClone))->mustRun();
        (new Process(['git', 'config', 'user.email', 'up@ugarit.local'], $extClone))->mustRun();
        file_put_contents($extClone.DIRECTORY_SEPARATOR.'upstream.txt', "from-upstream\n");
        (new Process(['git', 'add', '-A'], $extClone))->mustRun();
        (new Process(['git', 'commit', '-m', 'feat: upstream change'], $extClone))->mustRun();
        (new Process(['git', 'push', 'origin', 'main'], $extClone))->mustRun();

        $pullRes = $manager->sync()->pull($mono, $manager->config(), 'artifacts/i18n');
        expect($pullRes[0]['action'])->toBe('PULLED')
            ->and(is_file($artDir.DIRECTORY_SEPARATOR.'upstream.txt'))->toBeTrue();
    } finally {
        wsCleanupDir($fx['root']);
    }
});

test('workspace supports partial push failure recovery via --resume without re-pushing completed repos', function () {
    $fx = wsCreateFixture(['artifacts/one', 'artifacts/two', 'artifacts/three']);
    $mono = $fx['mono'];
    $manager = $fx['manager'];

    try {
        // Install a pre-receive hook on remote #2 that rejects pushes mid-batch
        // (remote #2 passes pre-flight ls-remote, #1 pushes & completes, #2 fails, #3 stays pending).
        $hookPath = $fx['remotes']['artifacts/two'].DIRECTORY_SEPARATOR.'hooks'.DIRECTORY_SEPARATOR.'pre-receive';
        file_put_contents($hookPath, "#!/bin/sh\necho 'Simulated mid-batch push failure' >&2\nexit 1\n");
        @chmod($hookPath, 0755);

        expect(fn () => $manager->sync()->push($mono, $manager->config(), changedOnly: true))
            ->toThrow(RuntimeException::class);

        $batch = $manager->state()->getPendingBatch();
        expect($batch)->not->toBeNull()
            ->and($batch['items']['artifacts/one']['status'])->toBe('completed')
            ->and($batch['items']['artifacts/two']['status'])->toBe('failed')
            ->and($batch['items']['artifacts/three']['status'])->toBe('pending');

        // Remove failing hook on remote #2 and resume.
        @unlink($hookPath);
        $resumed = $manager->sync()->push($mono, $manager->config(), resume: true);
        $resumedPrefixes = array_column($resumed['results'], 'prefix');

        expect($resumedPrefixes)->not->toContain('artifacts/one')
            ->and($resumedPrefixes)->toContain('artifacts/two')
            ->and($resumedPrefixes)->toContain('artifacts/three')
            ->and($manager->state()->getPendingBatch())->toBeNull();
    } finally {
        wsCleanupDir($fx['root']);
    }
});

test('workspace lock manager blocks concurrent sync and reclaims stale locks', function () {
    $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ugarit_lock_'.bin2hex(random_bytes(4));
    mkdir($tmp, 0777, true);

    try {
        $lock = new WorkspaceLockManager($tmp, ttlSeconds: 60);
        $lock->acquire('workspace:push');

        expect(fn () => $lock->acquire('workspace:pull'))
            ->toThrow(RuntimeException::class);

        // Simulate stale lock from an hour ago and confirm reclamation.
        $stale = $lock->inspect();
        $stale['acquired_unix'] = time() - 3600;
        file_put_contents($lock->getLockPath(), json_encode($stale));
        expect($lock->isStale())->toBeTrue();

        $lock->acquire('workspace:push');
        expect($lock->isLocked())->toBeTrue();
        $lock->release();
        expect($lock->isLocked())->toBeFalse();
    } finally {
        wsCleanupDir($tmp);
    }
});

test('workspace pre-flight guards block dirty trees and leaked tokens in .git/config', function () {
    $fx = wsCreateFixture(['artifacts/i18n']);
    $mono = $fx['mono'];
    $manager = $fx['manager'];

    try {
        // 1. Dirty working tree must fail pre-flight.
        file_put_contents($mono.DIRECTORY_SEPARATOR.'dirty.txt', 'uncommitted');
        expect(fn () => $manager->sync()->push($mono, $manager->config(), changedOnly: true))
            ->toThrow(RuntimeException::class, 'uncommitted');
        unlink($mono.DIRECTORY_SEPARATOR.'dirty.txt');

        // 2. Token pattern leaked inside .git/config must fail pre-flight.
        $gitConfig = $mono.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'config';
        $origCfg = (string) file_get_contents($gitConfig);
        file_put_contents($gitConfig, $origCfg."\n# Authorization: Basic dGVzdDp0ZXN0\n");
        expect(fn () => $manager->sync()->push($mono, $manager->config(), changedOnly: true))
            ->toThrow(RuntimeException::class, 'Authorization');
        file_put_contents($gitConfig, $origCfg);
    } finally {
        wsCleanupDir($fx['root']);
    }
});

<?php

declare(strict_types=1);

use Heritage\Foundation\Workspace\VendorRepoScanner;
use Symfony\Component\Process\Process;

/**
 * Recursively remove a temporary directory created during VendorRepoScanner tests.
 *
 * @param  string  $dir
 * @return void
 */
function vrCleanup(string $dir): void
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

test('vendor repo scanner discovers git repos under vendor/, detects dirty/ahead state, blocks dirty pushes, and supports dry-run + push + tag', function () {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ugarit_vr_'.bin2hex(random_bytes(4));
    $appDir = $root.DIRECTORY_SEPARATOR.'app';
    $pkgDir = $appDir.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'ugarit'.DIRECTORY_SEPARATOR.'demo';
    $bareRemote = $root.DIRECTORY_SEPARATOR.'demo.git';

    mkdir($pkgDir, 0777, true);
    mkdir($bareRemote, 0777, true);

    try {
        // Initialize bare remote and local vendor git repo.
        (new Process(['git', 'init', '--bare', '-b', 'main'], $bareRemote))->mustRun();
        (new Process(['git', 'init', '-b', 'main'], $pkgDir))->mustRun();
        (new Process(['git', 'config', 'user.name', 'Ugarit Test'], $pkgDir))->mustRun();
        (new Process(['git', 'config', 'user.email', 'test@ugarit.local'], $pkgDir))->mustRun();
        (new Process(['git', 'remote', 'add', 'origin', $bareRemote], $pkgDir))->mustRun();

        file_put_contents($pkgDir.DIRECTORY_SEPARATOR.'composer.json', json_encode(['name' => 'ugarit/demo']));
        (new Process(['git', 'add', '-A'], $pkgDir))->mustRun();
        (new Process(['git', 'commit', '-m', 'chore: initial'], $pkgDir))->mustRun();
        (new Process(['git', 'push', '-u', 'origin', 'main'], $pkgDir))->mustRun();

        $scanner = new VendorRepoScanner;

        // 1. Clean baseline discovery.
        $repos = $scanner->discover($appDir);
        expect($repos)->toHaveCount(1)
            ->and($repos[0]['package'])->toBe('ugarit/demo')
            ->and($repos[0]['dirty'])->toBeFalse()
            ->and($repos[0]['ahead'])->toBe(0)
            ->and($repos[0]['status'])->toBe('Clean');

        // 2. Dirty edit inside vendor/ detected + blocked on real push + flagged on dry-run.
        file_put_contents($pkgDir.DIRECTORY_SEPARATOR.'hello.php', "<?php echo 1;\n");
        $dirtyRepos = $scanner->discover($appDir);
        expect($dirtyRepos[0]['dirty'])->toBeTrue()
            ->and($dirtyRepos[0]['status'])->toBe('Modified');

        $dryDirty = $scanner->push($appDir, changedOnly: true, dryRun: true);
        expect($dryDirty[0]['action'])->toBe('BLOCKED (dirty)');
        expect(fn () => $scanner->push($appDir, changedOnly: true))->toThrow(RuntimeException::class);

        // 3. Commit inside vendor/ -> ahead=1 -> dry-run -> push -> clean.
        (new Process(['git', 'add', '-A'], $pkgDir))->mustRun();
        (new Process(['git', 'commit', '-m', 'feat: add hello.php'], $pkgDir))->mustRun();

        $dryAhead = $scanner->push($appDir, changedOnly: true, dryRun: true);
        expect($dryAhead[0]['action'])->toBe('WOULD PUSH')
            ->and($dryAhead[0]['ahead'])->toBe(1);

        $pushed = $scanner->push($appDir, changedOnly: true);
        expect($pushed[0]['action'])->toBe('PUSHED');
        expect($scanner->push($appDir, changedOnly: true))->toBe([]);

        // 4. Separate immutable release tagging.
        $tagged = $scanner->tag($appDir, 'demo', '1.00.00');
        expect($tagged['tag'])->toBe('v1.00.00')
            ->and($tagged['action'])->toBe('TAGGED');
        expect(fn () => $scanner->tag($appDir, 'demo', '1.00.00'))->toThrow(RuntimeException::class);
    } finally {
        vrCleanup($root);
    }
});

<?php

declare(strict_types=1);

use Heritage\Foundation\Git\ArtifactSubtreeManager;
use Heritage\Foundation\Git\GitCredentialStore;
use Symfony\Component\Process\Process;

/**
 * Recursively remove a temporary directory created during Git subtree integration tests on Windows/POSIX.
 *
 * @param  string  $dir
 * @return void
 */
function cleanupTempGitDir(string $dir): void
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

test('credential store persists organization tokens outside git and generates ephemeral auth headers', function () {
    $tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ugarit_cred_test_'.bin2hex(random_bytes(4));
    mkdir($tempRoot, 0777, true);

    try {
        $storeFile = $tempRoot.DIRECTORY_SEPARATOR.'git-credentials.json';
        $store = new GitCredentialStore($storeFile);

        // Save credentials for primary organization and verify round-trip retrieval.
        $store->saveGlobalCredentials('acme-org', 'muathrabuouda', 'ghp_test_secret_token', [
            'artifacts_organization' => 'acme-artifacts',
        ]);

        $resolved = $store->resolveCredentials('acme-org');
        expect($resolved)->not->toBeNull()
            ->and($resolved['username'])->toBe('muathrabuouda')
            ->and($resolved['token'])->toBe('ghp_test_secret_token')
            ->and($resolved['artifacts_organization'])->toBe('acme-artifacts');

        // Verify ephemeral Git HTTP extraheader format never exposes raw token outside header argument.
        $args = $store->buildEphemeralGitAuthArgs('muathrabuouda', 'ghp_test_secret_token');
        expect($args[0])->toBe('-c')
            ->and($args[1])->toStartWith('http.https://github.com/.extraheader=Authorization: Basic ');

        // Verify writeProjectEnv refuses to write secrets if .gitignore is missing.
        expect(fn () => $store->writeProjectEnv($tempRoot, ['UGARIT_GIT_TOKEN' => 'secret']))
            ->toThrow(RuntimeException::class);
    } finally {
        cleanupTempGitDir($tempRoot);
    }
});

test('subtree manager validates Ugarit versions, splits monorepo artifacts, grafts standalone remotes, and pulls subtrees', function () {
    $tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ugarit_subtree_test_'.bin2hex(random_bytes(4));
    $monorepoDir = $tempRoot.DIRECTORY_SEPARATOR.'monorepo';
    $consumerDir = $tempRoot.DIRECTORY_SEPARATOR.'consumer';
    $bareRemoteDir = $tempRoot.DIRECTORY_SEPARATOR.'billing-remote.git';

    mkdir($monorepoDir.DIRECTORY_SEPARATOR.'artifacts'.DIRECTORY_SEPARATOR.'billing'.DIRECTORY_SEPARATOR.'src', 0777, true);
    mkdir($consumerDir, 0777, true);
    mkdir($bareRemoteDir, 0777, true);

    try {
        $manager = new ArtifactSubtreeManager;

        // 1. Validate strict Ugarit X.YY.ZZ version enforcement.
        expect(fn () => $manager->validateVersion('1.0.0'))->toThrow(InvalidArgumentException::class);
        $manager->validateVersion('1.00.00');
        $manager->validateVersion('2.00.06');

        // 2. Initialize a bare target artifact repository and a local monorepo with one artifact (`billing`).
        (new Process(['git', 'init', '--bare', '-b', 'main'], $bareRemoteDir))->mustRun();
        $manager->runGit($monorepoDir, ['init', '-b', 'main']);
        $manager->runGit($monorepoDir, ['config', 'user.name', 'Ugarit Test']);
        $manager->runGit($monorepoDir, ['config', 'user.email', 'test@ugarit.local']);

        file_put_contents($monorepoDir.DIRECTORY_SEPARATOR.'README.md', "# Main Monorepo\n");
        file_put_contents(
            $monorepoDir.DIRECTORY_SEPARATOR.'artifacts'.DIRECTORY_SEPARATOR.'billing'.DIRECTORY_SEPARATOR.'art.php',
            "<?php\nuse Heritage\\Support\\Artifact;\nreturn new class extends Artifact {\n    public string \$id = 'billing';\n    public string \$version = '1.00.00';\n};\n"
        );
        file_put_contents(
            $monorepoDir.DIRECTORY_SEPARATOR.'artifacts'.DIRECTORY_SEPARATOR.'billing'.DIRECTORY_SEPARATOR.'composer.json',
            json_encode(['name' => 'acme-org/billing', 'type' => 'library'], JSON_PRETTY_PRINT)
        );

        $manager->runGit($monorepoDir, ['add', '-A']);
        $manager->runGit($monorepoDir, ['commit', '-m', 'feat: add billing artifact in monorepo']);

        // 3. Split and publish `artifacts/billing` to the bare remote with tag v1.00.00.
        $pub = $manager->publishSubtree($monorepoDir, 'artifacts/billing', $bareRemoteDir, '1.00.00', true);
        expect($pub['tag'])->toBe('v1.00.00')
            ->and($pub['tag_pushed'])->toBeTrue();

        // Verify .git/config in monorepo contains zero leaked credentials.
        $gitConfig = (string) file_get_contents($monorepoDir.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'config');
        expect($gitConfig)->not->toContain('Authorization');

        // Verify bare remote contains `art.php` at its root (not nested under `artifacts/billing/`).
        $lsTree = (new Process(['git', 'ls-tree', '--name-only', 'main'], $bareRemoteDir))->mustRun()->getOutput();
        expect($lsTree)->toContain('art.php')
            ->and($lsTree)->toContain('composer.json')
            ->and($lsTree)->not->toContain('README.md');

        // 4. Pull `billing` from bare remote into a second monorepo (`consumer`) via pullSubtree().
        $manager->runGit($consumerDir, ['init', '-b', 'main']);
        $manager->runGit($consumerDir, ['config', 'user.name', 'Ugarit Test']);
        $manager->runGit($consumerDir, ['config', 'user.email', 'test@ugarit.local']);
        file_put_contents($consumerDir.DIRECTORY_SEPARATOR.'README.md', "# Consumer Monorepo\n");
        $manager->runGit($consumerDir, ['add', '-A']);
        $manager->runGit($consumerDir, ['commit', '-m', 'chore: init consumer']);

        $pull = $manager->pullSubtree($consumerDir, 'billing', $bareRemoteDir, 'v1.00.00');
        expect($pull['action'])->toBe('imported')
            ->and(is_file($consumerDir.DIRECTORY_SEPARATOR.'artifacts'.DIRECTORY_SEPARATOR.'billing'.DIRECTORY_SEPARATOR.'art.php'))->toBeTrue();
    } finally {
        cleanupTempGitDir($tempRoot);
    }
});

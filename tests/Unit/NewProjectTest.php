<?php

declare(strict_types=1);

namespace Tests\Unit;

use Dotenv\Dotenv;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class NewProjectTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private string $parent;

    protected function setUp(): void
    {
        $this->parent = self::ROOT . '/var/cache/new-project test-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->parent, 0700, true));
    }

    protected function tearDown(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->parent, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($this->parent);
    }

    public function testDryRunDoesNotWriteFilesOrInstallDependencies(): void
    {
        [$code, $output] = $this->generate('--dry-run', '--install', 'demo-app', 'A sample application');

        self::assertSame(0, $code);
        self::assertStringContainsString('demo-app', $output);
        self::assertStringContainsString('demo_app_dev', $output);
        self::assertStringContainsString('demo_app_test', $output);
        self::assertStringContainsString('Install dependencies: true', $output);
        self::assertStringContainsString('Dry run.', $output);
        self::assertSame([], $this->entries());
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidNames(string $name): void
    {
        [$code, $output] = $this->generate('--', $name);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('valid project name', $output);
        self::assertSame([], $this->entries());
    }

    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'uppercase' => ['Upper'],
            'traversal' => ['../escape'],
            'underscore' => ['test_app'],
            'reserved' => ['skel'],
            'too long' => [str_repeat('a', 28)],
        ];
    }

    public function testRejectsExistingFilesDirectoriesAndDanglingSymlinks(): void
    {
        $file = $this->parent . '/existing-file';
        $directory = $this->parent . '/existing-dir';
        $link = $this->parent . '/existing-link';
        file_put_contents($file, 'existing marker');
        mkdir($directory);
        file_put_contents($directory . '/marker', 'directory marker');
        symlink($this->parent . '/does-not-exist', $link);

        foreach (['existing-file', 'existing-dir', 'existing-link'] as $name) {
            [$code, $output] = $this->generate($name);
            self::assertNotSame(0, $code);
            self::assertStringContainsString('Destination already exists', $output);
        }

        self::assertSame('existing marker', file_get_contents($file));
        self::assertSame('directory marker', file_get_contents($directory . '/marker'));
        self::assertTrue(is_link($link));
        self::assertFileDoesNotExist($this->parent . '/does-not-exist');
        self::assertSame(['existing-dir', 'existing-file', 'existing-link'], $this->entries());
    }

    public function testCreatesAnIndependentProjectWithCustomizedMetadataAndNoLocalFiles(): void
    {
        $description = 'A "quoted" application with café, $dollars and \slashes';
        [$code, $output] = $this->generate('demo-app', $description);
        self::assertSame(0, $code);
        $project = $this->parent . '/demo-app';
        $env = Dotenv::parse(file_get_contents($project . '/.env'));
        $testEnv = Dotenv::parse(file_get_contents($project . '/.env.test'));
        $secret = $env['APP_SECRET'];
        self::assertTrue(preg_match('/^[a-f0-9]{64}$/D', $secret) === 1, 'Expected a generated secret.');
        self::assertFalse(str_contains($output, $secret), 'The initializer output contained the secret.');
        foreach (['.env', '.env.test'] as $file) {
            self::assertSame(0600, fileperms($project . '/' . $file) & 0777);
        }

        self::assertSame('demo-app', $env['APP_NAME']);
        self::assertSame('demo_app_dev', $env['DB_NAME']);
        self::assertSame('demo_app_dev', $env['DB_USER']);
        self::assertTrue($env['DB_PASS'] === '', 'Development password must be blank.');
        self::assertSame('demo_app_test', $testEnv['TEST_DB_NAME']);
        self::assertSame('demo_app_test', $testEnv['TEST_DB_USER']);
        self::assertTrue($testEnv['TEST_DB_PASS'] === '', 'Testing password must be blank.');
        self::assertArrayNotHasKey('DB_NAME', $testEnv);
        $example = Dotenv::parse(file_get_contents($project . '/.env.example'));
        self::assertTrue($example['APP_SECRET'] === '', 'The example secret must be blank.');
        self::assertTrue($example['DB_PASS'] === '', 'The example password must be blank.');

        foreach (['vendor', 'node_modules', 'var', 'public/css/app.css', '.agents', '.codex', '.aws', 'AGENTS.md', 'scripts/new-project.sh'] as $excluded) {
            self::assertFalse(file_exists($project . '/' . $excluded), "The generated project contains {$excluded}.");
        }
        self::assertFileExists($project . '/templates/components/demo.twig');
        self::assertTrue(is_executable($project . '/scripts/serve.sh'));
        self::assertSame([0, "main\n"], $this->invoke(['git', 'symbolic-ref', '--short', 'HEAD'], $project));
        self::assertSame([0, ''], $this->invoke(['git', 'remote'], $project));
        self::assertSame([0, ''], $this->invoke(['git', 'rev-list', '--all'], $project));
        self::assertSame([0, ".env\n.env.test\n"], $this->invoke(['git', 'check-ignore', '.env', '.env.test'], $project));

        $config = file_get_contents($project . '/src/Config/Project.php');
        self::assertStringContainsString("DEVELOPMENT_DATABASE = 'demo_app_dev';", $config);
        self::assertStringContainsString("TEST_DATABASE = 'demo_app_test';", $config);
        self::assertStringContainsString("SESSION_COOKIE = 'demo_app_session';", $config);
        $sql = file_get_contents($project . '/db/provision.sql');
        foreach (['dev', 'test'] as $environment) {
            $schema = 'demo_app_' . $environment;
            $escaped = str_replace('_', '\\_', $schema);
            self::assertStringContainsString("CREATE DATABASE `{$schema}`", $sql);
            self::assertStringContainsString("ON `{$escaped}`.* TO '{$schema}'@'127.0.0.1'", $sql);
        }
        self::assertStringNotContainsString('skel', $sql);

        $readme = file_get_contents($project . '/README.md');
        self::assertStringStartsWith("# demo-app\n\n{$description}\n", $readme);
        self::assertStringContainsString("('demo_app_dev', 'demo_app_test')", $readme);
        self::assertStringNotContainsString('scripts/new-project.sh', $readme);
        self::assertPackageMetadata($project, $description);
    }

    public function testUsesUniqueSecretsAndIgnoresInheritedGitRepositoryPaths(): void
    {
        $inheritedRepo = $this->parent . '/inherited.git';
        [$code] = $this->invoke(
            ['bash', self::ROOT . '/scripts/new-project.sh', '--parent', $this->parent, 'first-app'],
            self::ROOT,
            ['GIT_DIR' => $inheritedRepo, 'GIT_WORK_TREE' => $this->parent],
        );
        self::assertSame(0, $code);
        [$code] = $this->generate('second-app');
        self::assertSame(0, $code);

        self::assertDirectoryDoesNotExist($inheritedRepo);
        self::assertDirectoryExists($this->parent . '/first-app/.git');
        self::assertDirectoryExists($this->parent . '/second-app/.git');
        $first = Dotenv::parse(file_get_contents($this->parent . '/first-app/.env'));
        $second = Dotenv::parse(file_get_contents($this->parent . '/second-app/.env'));
        self::assertTrue($first['APP_SECRET'] !== $second['APP_SECRET'], 'Each project needs a different secret.');
    }

    public function testSymlinkedStarterFileFailsWithoutPublishingAnything(): void
    {
        $template = $this->parent . '/fake-template';
        mkdir($template . '/scripts', 0700, true);
        foreach (['new-project.sh', 'configure-new-project.php'] as $file) {
            copy(self::ROOT . '/scripts/' . $file, $template . '/scripts/' . $file);
        }
        $private = $this->parent . '/private-fixture';
        file_put_contents($private, 'fixture-private-data');
        symlink($private, $template . '/.gitignore');

        [$code, $output] = $this->invoke(['bash', $template . '/scripts/new-project.sh', '--parent', $this->parent, 'demo-app'], self::ROOT);

        self::assertNotSame(0, $code);
        self::assertStringContainsString('Expected a regular starter file', $output);
        self::assertStringNotContainsString('fixture-private-data', $output);
        self::assertSame(['fake-template', 'private-fixture'], $this->entries());
    }

    public function testOptionalInstallRunsInGeneratedProjectAndLeavesItOnFailure(): void
    {
        $bin = $this->parent . '/bin';
        mkdir($bin);
        $programs = [
            'composer' => "printf '%s\\n' \"\$@\" > .composer-invocation\nexit \"\${NEW_PROJECT_TEST_INSTALL_EXIT:-0}\"\n",
            'npm' => "printf '%s\\n' \"\$@\" > .npm-invocation\n",
            'node' => "exit 0\n",
        ];
        foreach ($programs as $name => $program) {
            file_put_contents($bin . '/' . $name, "#!/bin/sh\n{$program}");
            chmod($bin . '/' . $name, 0700);
        }
        $environment = ['PATH' => $bin . PATH_SEPARATOR . getenv('PATH')];
        $script = ['bash', self::ROOT . '/scripts/new-project.sh', '--parent', $this->parent, '--install'];

        [$code] = $this->invoke([...$script, 'install-demo'], self::ROOT, $environment);
        self::assertSame(0, $code);
        self::assertSame("install\n--no-interaction\n", file_get_contents($this->parent . '/install-demo/.composer-invocation'));
        self::assertSame("ci\n", file_get_contents($this->parent . '/install-demo/.npm-invocation'));

        [$code, $output] = $this->invoke([...$script, 'install-failure'], self::ROOT, $environment + ['NEW_PROJECT_TEST_INSTALL_EXIT' => '1']);
        self::assertNotSame(0, $code);
        self::assertStringContainsString('The project was created. Retry composer install and npm ci', $output);
        self::assertDirectoryExists($this->parent . '/install-failure/.git');
        self::assertFileDoesNotExist($this->parent . '/install-failure/.npm-invocation');
    }

    private static function assertPackageMetadata(string $project, string $description): void
    {
        $read = static fn (string $path): array => json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $composer = $read($project . '/composer.json');
        $composerLock = $read($project . '/composer.lock');
        $originalLock = $read(self::ROOT . '/composer.lock');
        self::assertSame('app/demo-app', $composer['name']);
        self::assertSame($description, $composer['description']);
        self::assertNotSame($originalLock['content-hash'], $composerLock['content-hash']);
        self::assertSame($originalLock['packages'], $composerLock['packages']);
        self::assertSame($originalLock['packages-dev'], $composerLock['packages-dev']);

        $package = $read($project . '/package.json');
        $packageLock = $read($project . '/package-lock.json');
        $originalNpmLock = $read(self::ROOT . '/package-lock.json');
        self::assertSame('demo-app', $package['name']);
        self::assertSame($description, $package['description']);
        self::assertSame('demo-app', $packageLock['name']);
        self::assertSame('demo-app', $packageLock['packages']['']['name']);
        unset($packageLock['packages']['']['name']);
        self::assertSame($originalNpmLock['packages'], $packageLock['packages']);
    }

    private function generate(string ...$arguments): array
    {
        return $this->invoke(['bash', self::ROOT . '/scripts/new-project.sh', '--parent', $this->parent, ...$arguments], self::ROOT);
    }

    private function entries(): array
    {
        return array_values(array_diff(scandir($this->parent), ['.', '..']));
    }

    private function invoke(array $command, string $directory, array $environment = []): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $directory, $environment + getenv());
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [proc_close($process), $output];
    }
}

<?php

declare(strict_types=1);

// This manifest deliberately excludes developer files, local configuration, and the initializer itself.
const STARTER_FILES = [
    '.gitignore',
    'README.md',
    'composer.json',
    'composer.lock',
    'config/container.php',
    'config/phinx.php',
    'config/routes.php',
    'db/migrations/20261126000000_baseline.php',
    'db/provision.sql',
    'package-lock.json',
    'package.json',
    'phpunit.xml',
    'public/index.php',
    'public/js/confirm.js',
    'resources/css/input.css',
    'scripts/migrate.php',
    'scripts/router.php',
    'scripts/serve-address.php',
    'scripts/serve.sh',
    'src/AppFactory.php',
    'src/Config/Project.php',
    'src/Config/Settings.php',
    'src/Controllers/ComponentsController.php',
    'src/Controllers/HomeController.php',
    'src/Database/PdoFactory.php',
    'src/Http/CsrfMiddleware.php',
    'src/Http/ErrorHandler.php',
    'src/Http/Session.php',
    'src/Http/SessionMiddleware.php',
    'src/Ui/Flash.php',
    'src/Ui/Form.php',
    'src/Ui/Page.php',
    'src/Ui/TableQuery.php',
    'tailwind.config.js',
    'templates/components/confirm-demo.twig',
    'templates/components/confirm.twig',
    'templates/components/controls.twig',
    'templates/components/demo.twig',
    'templates/components/empty.twig',
    'templates/components/filters.twig',
    'templates/components/flash.twig',
    'templates/components/pagination.twig',
    'templates/components/table.twig',
    'templates/error.twig',
    'templates/home.twig',
    'templates/layout/base.twig',
    'templates/layout/footer.twig',
    'templates/layout/header.twig',
    'templates/layout/navigation.twig',
    'tests/Http/ApplicationTest.php',
    'tests/Http/ComponentsTest.php',
    'tests/Integration/MySqlTest.php',
    'tests/Unit/SettingsTest.php',
    'tests/Unit/UiComponentsTest.php',
];

function copyStarterFiles(string $source, string $target): void
{
    foreach (STARTER_FILES as $path) {
        $sourceFile = $source . '/' . $path;
        if (!is_file($sourceFile) || realpath($sourceFile) !== $sourceFile) {
            throw new RuntimeException("Expected a regular starter file at {$path}.");
        }

        $destination = $target . '/' . $path;
        $directory = dirname($destination);
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            throw new RuntimeException("Could not create the directory for {$path}.");
        }
        if (!copy($sourceFile, $destination)) {
            throw new RuntimeException("Could not copy {$path}.");
        }
    }
    if (!chmod($target . '/scripts/serve.sh', 0755)) {
        throw new RuntimeException('Could not set the serve script permissions.');
    }
}

function readFileContents(string $path): string
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Could not read ' . basename($path) . '.');
    }

    return $contents;
}

function writeFileContents(string $path, string $contents): void
{
    if (file_put_contents($path, $contents) !== strlen($contents)) {
        throw new RuntimeException('Could not write ' . basename($path) . '.');
    }
}

// Match Composer\Package\Locker::getContentHash without needing installed dependencies.
function composerHash(string $contents): string
{
    $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    $keys = [
        'name', 'version', 'require', 'require-dev', 'conflict', 'replace', 'provide',
        'minimum-stability', 'prefer-stable', 'repositories', 'extra',
    ];
    $relevant = array_intersect_key($manifest, array_flip($keys));
    if (isset($manifest['config']['platform'])) {
        $relevant['config']['platform'] = $manifest['config']['platform'];
    }
    ksort($relevant);

    return md5(json_encode($relevant, JSON_THROW_ON_ERROR));
}

function jsonContents(object $document, int $indent = 4): string
{
    $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if ($indent === 2) {
        $json = preg_replace_callback('/^( +)/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[1]), 2)), $json);
    }

    return $json . "\n";
}

function customizePackages(string $target, string $name, string $description): void
{
    $composerPath = $target . '/composer.json';
    $composerLockPath = $target . '/composer.lock';
    $original = readFileContents($composerPath);
    $composer = json_decode($original, flags: JSON_THROW_ON_ERROR);
    $composerLock = json_decode(readFileContents($composerLockPath), flags: JSON_THROW_ON_ERROR);
    if ($composerLock->{'content-hash'} !== composerHash($original)) {
        throw new RuntimeException('The starter Composer lockfile is out of date.');
    }

    $composer->name = 'app/' . $name;
    $composer->description = $description;
    $manifest = jsonContents($composer);
    $composerLock->{'content-hash'} = composerHash($manifest);
    writeFileContents($composerPath, $manifest);
    writeFileContents($composerLockPath, jsonContents($composerLock));

    $packagePath = $target . '/package.json';
    $packageLockPath = $target . '/package-lock.json';
    $package = json_decode(readFileContents($packagePath), flags: JSON_THROW_ON_ERROR);
    $packageLock = json_decode(readFileContents($packageLockPath), flags: JSON_THROW_ON_ERROR);
    $package = (object) (['name' => $name, 'description' => $description] + (array) $package);
    $packageLock->name = $name;
    $packageLock->packages->{''}->name = $name;
    writeFileContents($packagePath, jsonContents($package, 2));
    writeFileContents($packageLockPath, jsonContents($packageLock, 2));
}

function writeEnvironments(string $target, string $name, string $development, string $testing): void
{
    $developmentEnvironment = <<<ENV
APP_ENV=development
APP_NAME={$name}
APP_SECRET=
HOST=127.0.0.1
PORT=8080

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME={$development}
DB_USER={$development}
DB_PASS=

ENV;
    $testEnvironment = <<<ENV
APP_NAME={$name}
TEST_DB_HOST=127.0.0.1
TEST_DB_PORT=3306
TEST_DB_NAME={$testing}
TEST_DB_USER={$testing}
TEST_DB_PASS=

ENV;
    writeFileContents($target . '/.env.example', $developmentEnvironment);
    writeFileContents($target . '/.env.test.example', $testEnvironment);

    $previousMask = umask(0077);
    try {
        $secret = bin2hex(random_bytes(32));
        writeFileContents($target . '/.env', str_replace("APP_SECRET=\n", "APP_SECRET={$secret}\n", $developmentEnvironment));
        writeFileContents($target . '/.env.test', $testEnvironment);
    } finally {
        umask($previousMask);
    }
}

try {
    [, $source, $target, $name, $description] = $argv;
    $prefix = str_replace('-', '_', $name);
    $development = $prefix . '_dev';
    $testing = $prefix . '_test';
    $databaseNames = ['skel_dev' => $development, 'skel_test' => $testing];

    copyStarterFiles($source, $target);
    customizePackages($target, $name, $description);
    writeEnvironments($target, $name, $development, $testing);

    $projectConfig = $target . '/src/Config/Project.php';
    writeFileContents($projectConfig, strtr(readFileContents($projectConfig), [
        "'skel'" => "'{$name}'",
        "'skel_dev'" => "'{$development}'",
        "'skel_test'" => "'{$testing}'",
        'SESSION_COOKIE = null;' => "SESSION_COOKIE = '{$prefix}_session';",
    ]));

    $provision = $target . '/db/provision.sql';
    $escapeGrant = static fn (string $schema): string => str_replace('_', '\\_', $schema);
    writeFileContents($provision, strtr(readFileContents($provision), $databaseNames + [
        $escapeGrant('skel_dev') => $escapeGrant($development),
        $escapeGrant('skel_test') => $escapeGrant($testing),
    ]));

    $readme = $target . '/README.md';
    $applicationReadme = preg_replace('/<!-- skel-initializer:start -->\n.*?<!-- skel-initializer:end -->\n\n/s', '', readFileContents($readme));
    [, , $setup] = explode("\n\n", $applicationReadme, 3);
    writeFileContents($readme, "# {$name}\n\n{$description}\n\n" . strtr($setup, $databaseNames));
} catch (RuntimeException $exception) {
    fwrite(STDERR, "new-project: {$exception->getMessage()}\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "new-project: Could not configure the starter files. Use a UTF-8 description and check the starter manifests.\n");
    exit(1);
}

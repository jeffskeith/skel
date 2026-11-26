<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config\Project;
use App\Config\Settings;
use App\Database\PdoFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private const ENVIRONMENT_KEYS = [
        'APP_ENV', 'APP_NAME', 'DB_NAME', 'DB_USER', 'DB_PASS',
        'TEST_DB_HOST', 'TEST_DB_PORT', 'TEST_DB_NAME', 'TEST_DB_USER', 'TEST_DB_PASS',
    ];

    private ?string $directory = null;
    private array $processEnvironment = [];
    private array $env;
    private array $server;

    protected function setUp(): void
    {
        $this->env = $_ENV;
        $this->server = $_SERVER;
        foreach (self::ENVIRONMENT_KEYS as $name) {
            $this->processEnvironment[$name] = getenv($name);
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }

        $directory = dirname(__DIR__, 2) . '/var/cache/settings-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700, true));
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->directory !== null) {
                foreach (['.env', '.env.test'] as $file) {
                    $path = $this->directory . '/' . $file;
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
                rmdir($this->directory);
            }
        } finally {
            foreach ($this->processEnvironment as $name => $value) {
                putenv($value === false ? $name : "{$name}={$value}");
            }
            $_ENV = $this->env;
            $_SERVER = $this->server;
        }
    }

    public function testMissingEnvironmentFileUsesProductionDefaults(): void
    {
        $settings = Settings::load($this->directory);

        self::assertSame('production', $settings->get('APP_ENV'));
        self::assertFalse($settings->isDevelopment());
        self::assertFalse($settings->isTesting());
        self::assertSame('fallback', $settings->get('APP_NAME', 'fallback'));
        self::assertSame(3306, $settings->port('TEST_DB_PORT', 3306));
    }

    public function testDevelopmentLoadsDotenvAndProcessValuesTakePrecedence(): void
    {
        $this->writeEnvironment('.env', "APP_ENV=development\nAPP_NAME='Fixture app'\nDB_NAME=" . Project::DEVELOPMENT_DATABASE . "\n");

        $settings = Settings::load($this->directory);
        self::assertTrue($settings->isDevelopment());
        self::assertSame('Fixture app', $settings->get('APP_NAME'));
        self::assertSame(Project::DEVELOPMENT_DATABASE, $settings->get('DB_NAME'));

        $_ENV['APP_NAME'] = 'PHP environment';
        $_SERVER['APP_NAME'] = 'PHP server';
        putenv('APP_ENV=production');
        putenv('APP_NAME=Process app');

        $settings = Settings::load($this->directory);
        self::assertSame('production', $settings->get('APP_ENV'));
        self::assertSame('Process app', $settings->get('APP_NAME'));
        self::assertTrue(Settings::load($this->directory, 'development')->isDevelopment());
    }

    public function testTestingLoadsItsOwnFileWithProcessOverrides(): void
    {
        $this->writeEnvironment('.env', "APP_ENV=testing\nDB_NAME=" . Project::DEVELOPMENT_DATABASE . "\nTEST_DB_NAME=wrong_schema\n");
        $this->writeEnvironment('.env.test', "APP_NAME=Test\nTEST_DB_NAME=" . Project::TEST_DATABASE . "\nTEST_DB_PORT=3306\n");
        putenv('TEST_DB_PORT=3307');

        $settings = Settings::load($this->directory);

        self::assertTrue($settings->isTesting());
        self::assertSame('Test', $settings->get('APP_NAME'));
        self::assertSame(Project::TEST_DATABASE, $settings->get('TEST_DB_NAME'));
        self::assertSame(3307, $settings->port('TEST_DB_PORT', 3306));
        self::assertSame('', $settings->get('DB_NAME'));
    }

    public function testTestingRejectsDevelopmentSchemaBeforeConnecting(): void
    {
        $this->writeEnvironment('.env.test', 'TEST_DB_NAME=' . Project::TEST_DATABASE . "\n");
        putenv('TEST_DB_NAME=' . Project::DEVELOPMENT_DATABASE);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TEST_DB_NAME must be ' . Project::TEST_DATABASE . '.');
        PdoFactory::create(Settings::load($this->directory, 'testing'));
    }

    public function testTestingDoesNotFallBackToDevelopmentCredentials(): void
    {
        $this->writeEnvironment('.env.test', 'TEST_DB_NAME=' . Project::TEST_DATABASE . "\n");
        putenv('DB_NAME=' . Project::DEVELOPMENT_DATABASE);
        putenv('DB_USER=fixture-dev-user');
        putenv('DB_PASS=fixture-dev-password');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configure TEST_DB_HOST, TEST_DB_NAME, TEST_DB_USER, and TEST_DB_PASS');
        PdoFactory::create(Settings::load($this->directory, 'testing'));
    }

    #[DataProvider('invalidPorts')]
    public function testInvalidPortIsRejected(string $port): void
    {
        $this->writeEnvironment('.env.test', "TEST_DB_PORT={$port}\n");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TEST_DB_PORT must be an integer from 1 to 65535.');
        Settings::load($this->directory, 'testing')->port('TEST_DB_PORT', 3306);
    }

    public static function invalidPorts(): array
    {
        return ['zero' => ['0'], 'too high' => ['65536'], 'non-integer' => ['3.5']];
    }

    private function writeEnvironment(string $file, string $content): void
    {
        self::assertSame(strlen($content), file_put_contents($this->directory . '/' . $file, $content));
    }
}

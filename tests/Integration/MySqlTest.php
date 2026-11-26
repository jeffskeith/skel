<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config\Project;
use App\Config\Settings;
use App\Database\PdoFactory;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class MySqlTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const BASELINE_VERSION = 20261126000000;

    private PDO $connection;

    protected function setUp(): void
    {
        try {
            $settings = Settings::load(self::ROOT);
        } catch (DotenvException) {
            self::fail('Could not load test configuration. Check the syntax of .env.test.');
        }

        self::assertTrue($settings->isTesting(), 'The MySQL suite requires APP_ENV=testing.');
        self::assertTrue($settings->get('TEST_DB_NAME') === Project::TEST_DATABASE, 'Configure TEST_DB_NAME=' . Project::TEST_DATABASE . '.');
        self::assertTrue($settings->get('TEST_DB_USER') === Project::TEST_DATABASE, 'Use the scoped ' . Project::TEST_DATABASE . ' account.');

        try {
            $this->connection = PdoFactory::create($settings);
        } catch (InvalidArgumentException | PDOException) {
            self::fail('Could not connect to ' . Project::TEST_DATABASE . '. Check the test MySQL configuration and server availability.');
        }

        self::assertSame(Project::TEST_DATABASE, $this->connection->query('SELECT DATABASE()')->fetchColumn());
    }

    public function testTestAccountGrantsAreLimitedToTheTestSchema(): void
    {
        $grants = $this->connection->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN);
        $partialRevokes = (bool) $this->connection->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn();
        $schema = $partialRevokes ? Project::TEST_DATABASE : str_replace('_', '\\_', Project::TEST_DATABASE);
        $hasTestGrant = false;

        foreach ($grants as $grant) {
            $isTestGrant = str_contains($grant, " ON `{$schema}`.* TO ");
            self::assertTrue($isTestGrant || str_starts_with($grant, 'GRANT USAGE ON *.* TO '), 'Found a grant outside ' . Project::TEST_DATABASE . '.');
            self::assertFalse(str_contains($grant, ' WITH GRANT OPTION'), 'The test account can delegate grants.');
            $hasTestGrant = $hasTestGrant || $isTestGrant;
        }

        self::assertTrue($hasTestGrant, 'Missing privileges on ' . Project::TEST_DATABASE . '.');
    }

    public function testPdoUsesNativePreparedStatementsAndUtf8mb4(): void
    {
        self::assertSame('mysql', $this->connection->getAttribute(PDO::ATTR_DRIVER_NAME));
        self::assertSame(0, (int) $this->connection->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        self::assertSame(PDO::ERRMODE_EXCEPTION, $this->connection->getAttribute(PDO::ATTR_ERRMODE));
        self::assertSame('utf8mb4', $this->connection->query('SELECT @@character_set_connection')->fetchColumn());

        $statement = $this->connection->prepare('SELECT ? AS bound_value');
        foreach (["O'Reilly 🐘", 'second value'] as $value) {
            $statement->execute([$value]);
            self::assertSame(['bound_value' => $value], $statement->fetch());
            $statement->closeCursor();
        }
    }

    public function testRerunningMigrationsPreservesRecordedVersions(): void
    {
        $this->runMigrationCommand('migrate');
        $history = $this->migrationHistory();
        self::assertContains(self::BASELINE_VERSION, array_map('intval', array_column($history, 'version')));

        $this->runMigrationCommand('migrate');
        self::assertSame($history, $this->migrationHistory());
        $this->runMigrationCommand('status');
    }

    private function runMigrationCommand(string $command): void
    {
        $process = proc_open(
            [PHP_BINARY, 'scripts/migrate.php', 'testing', $command],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            self::ROOT,
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        self::assertSame(0, proc_close($process), "Testing migration {$command} failed.");
        self::assertTrue(str_contains($output, 'Database: ' . Project::TEST_DATABASE . ' (testing)'), 'Unexpected migration target.');
    }

    private function migrationHistory(): array
    {
        return $this->connection->query('SELECT * FROM phinxlog ORDER BY version')->fetchAll();
    }
}

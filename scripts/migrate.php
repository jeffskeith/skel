<?php

declare(strict_types=1);

use App\Config\Project;
use App\Config\Settings;
use App\Database\PdoFactory;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Phinx\Console\Command\AbstractCommand;
use Phinx\Migration\Manager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;

$environment = $argv[1] ?? '';
$command = $argv[2] ?? '';

if ($argc !== 3 || !in_array($environment, ['development', 'testing'], true)
    || !in_array($command, ['migrate', 'status'], true)) {
    fwrite(STDERR, "Usage: php scripts/migrate.php <development|testing> <migrate|status>\n");
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

try {
    $settings = Settings::load($root, $environment);
    $database = $environment === 'testing' ? Project::TEST_DATABASE : Project::DEVELOPMENT_DATABASE;

    if ($environment === 'development' && $settings->get('DB_NAME') !== $database) {
        throw new InvalidArgumentException("DB_NAME must be {$database} for development migrations.");
    }

    $connection = PdoFactory::create($settings);

    // Hold a lock on the same session Phinx uses until this CLI process exits.
    $lock = $connection->prepare('SELECT GET_LOCK(?, 5)');
    $lock->execute(['phinx:' . $database]);
    if ((int) $lock->fetchColumn() !== 1) {
        fwrite(STDERR, "Could not acquire the migration lock for {$database}. Try again after the other command exits.\n");
        exit(1);
    }
    $lock->closeCursor();

    $configure = require $root . '/config/phinx.php';
    $output = new ConsoleOutput();
    $manager = new Manager($configure($environment, $database, $connection), new ArrayInput([]), $output);
    $output->writeln("Database: {$database} ({$environment})");

    if ($command === 'migrate') {
        $manager->migrate($environment);
        $output->writeln('Migration run completed.');
        exit(0);
    }

    $status = $manager->printStatus($environment);
    exit(match (true) {
        $status['hasMissingMigration'] => AbstractCommand::CODE_STATUS_MISSING,
        $status['hasDownMigration'] => AbstractCommand::CODE_STATUS_DOWN,
        default => AbstractCommand::CODE_SUCCESS,
    });
} catch (DotenvException) {
    fwrite(STDERR, "Could not load configuration. Check the syntax of the selected environment file.\n");
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
} catch (Throwable $exception) {
    $source = basename($exception->getFile()) . ':' . $exception->getLine();
    fwrite(STDERR, sprintf("Migration command failed (%s, code %s, at %s).\n", get_debug_type($exception), $exception->getCode(), $source));
}

exit(1);

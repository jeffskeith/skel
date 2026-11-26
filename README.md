# skel

A reusable PHP and MySQL application skeleton. The starter includes a Slim and Twig web application, with PHP-DI service wiring, Dotenv configuration, Monolog error logging, and a Tailwind layout.

## Install dependencies

Use 64-bit PHP 8.3 or a newer PHP 8 release, Composer 2, Node.js 22 or newer, and npm 10 or newer. Enable PDO and PDO MySQL for the application, plus DOM, XML, XMLWriter, and mbstring for PHPUnit. Bash is needed for the local serve command.

From the root of a fresh clone, run:

```bash
composer install
npm ci
composer validate --strict
composer check-platform-reqs
```

Keep `composer.lock` and `package-lock.json` under version control so every clone installs the same dependency versions. Composer resolves against PHP 8.3.0, while `composer check-platform-reqs` checks the PHP runtime and extensions actually installed. When creating an application from this skeleton, update the package name and description in `composer.json` and refresh the lockfile metadata with `composer update --lock`.

## Run locally

```bash
cp -n .env.example .env
npm run build:css
npm run serve
```

Open [http://127.0.0.1:8080/](http://127.0.0.1:8080/) for the sample home page. `GET /health` returns `{"status":"ok"}` and checks only that the application can respond. The home and health routes do not need MySQL. Use `bash scripts/serve.sh` to start the same development server without npm, and `npm run watch:css` to rebuild Tailwind as you edit templates. Use `public/` as the document root and route application requests to `public/index.php` when configuring a deployment web server.

### Configuration and errors

Process environment variables override `.env` values. `.env` is optional. By default, the server binds to `127.0.0.1:8080` and the app uses production error pages. Set `HOST` and `PORT` to change the bind address, `APP_NAME` to set the page title and header, and `APP_ENV=development` for safe diagnostic details on unexpected errors. Production error pages show a generic status. Monolog sends unexpected errors to stderr with the exception type, file name, and line. It excludes exception messages, trace arguments, and request data.

PHP-DI opens a PDO connection only when code requests it. The factory sets `utf8mb4`, enables exception mode, and uses native prepared statements. Bind application data values as parameters in SQL queries.

## Set up MySQL

### Provision local databases and accounts

Use MySQL 8.0.18 or newer. The provisioning SQL creates `skel_dev` and `skel_test` with separate accounts of the same names at `127.0.0.1`. Each account has only data access and migration privileges within its own schema, without global grants or grant authority. Run these commands from the repository root using a MySQL administrator. The example assumes local socket authentication with `sudo mysql`.

```bash
sudo mysql --table <<'SQL'
SELECT SCHEMA_NAME FROM information_schema.SCHEMATA
WHERE SCHEMA_NAME IN ('skel_dev', 'skel_test');
SELECT User, Host FROM mysql.user WHERE User IN ('skel_dev', 'skel_test');
SELECT @@GLOBAL.partial_revokes;
SQL
```

Continue only if neither query lists an existing database or account. On the default `partial_revokes=OFF` setting, run:

```bash
sudo mysql --batch < db/provision.sql
```

If `partial_revokes=ON`, MySQL already treats underscores literally in database grants. For that setting, run:

```bash
sed 's/\\_/_/g' db/provision.sql | sudo mysql --batch
```

Save the two generated passwords securely from the terminal. The script is for first-time provisioning. MySQL commits these statements individually, so if provisioning stops partway through, inspect the databases and users before taking any further action.

### Configure development and testing

```bash
umask 077
cp -n .env.example .env
cp -n .env.test.example .env.test
chmod 600 .env .env.test
```

- In `.env`, set `DB_NAME=skel_dev`, `DB_USER=skel_dev`, and `DB_PASS` to the generated development password. Update any sample values in an existing file.
- In `.env.test`, set `TEST_DB_NAME=skel_test`, `TEST_DB_USER=skel_test`, and `TEST_DB_PASS` to the generated test password.
- Both profiles default to `127.0.0.1:3306`. Set `DB_HOST` and `DB_PORT` or `TEST_DB_HOST` and `TEST_DB_PORT` for a different local address. Keep credentials in these ignored files or supply them as process environment variables. Use Dotenv quoting for special characters in file values.

The PHPUnit configuration forces `APP_ENV=testing`, even if a caller exported another value. Testing reads `.env.test` and uses only `TEST_DB_*` for PDO. It rejects a target other than `skel_test` before connecting and never falls back to development credentials. The scoped MySQL test account supplies a second boundary.

### Run and inspect migrations

```bash
php scripts/migrate.php development status
php scripts/migrate.php development migrate
php scripts/migrate.php development status

php scripts/migrate.php testing status
php scripts/migrate.php testing migrate
php scripts/migrate.php testing status
```

Both environments use versioned files in `db/migrations/` and track applied versions in their own `phinxlog` table. The starting migration records a baseline without creating application tables. The first status check creates migration history if needed and reports `down` with exit code `3` for pending migrations. After a successful migration, status reports `up` with exit code `0`. Repeating `migrate` skips applied versions. Phinx reports exit code `2` if an applied migration file is missing.

Add new migrations as timestamped files in `db/migrations/` and keep applied files unchanged. The wrapper serializes commands on the same schema with a MySQL advisory lock. If a migration fails after a DDL statement, inspect both the schema and the recorded versions before retrying because MySQL DDL can commit even when the migration fails.

## Run the tests

Run the configuration and HTTP suites as soon as Composer dependencies are installed. They use temporary configuration fixtures and send requests directly through Slim, so they need no MySQL server, database credentials, compiled CSS, or running web server.

```bash
vendor/bin/phpunit --testsuite Unit,HTTP
```

`Unit` covers defaults, environment file selection, process variable precedence, port validation, and test database configuration guards. `HTTP` covers the home page, health response, 404 and 405 responses, and 500 responses and log redaction in development, testing, and production modes.

Run the MySQL suite after configuring the `skel_test` database and its scoped account as described above. The suite requires `TEST_DB_NAME=skel_test` and `TEST_DB_USER=skel_test`. It checks the selected schema and test account grants, runs a native prepared statement, and runs the testing migrations twice to confirm that the second run leaves migration history unchanged. It can apply pending migrations to `skel_test`.

```bash
vendor/bin/phpunit --testsuite MySQL
vendor/bin/phpunit
```

The second command runs all three suites. The MySQL suite fails with a generic diagnostic if the test connection cannot be established. Check the server and the effective `TEST_DB_*` configuration locally. PHPUnit forces `APP_ENV=testing` for both commands.

### Verify a fresh checkout

In a fresh checkout, install dependencies using the lockfiles, validate the platform, build the stylesheet, and run the suites that work without a server.

```bash
composer install
npm ci
composer validate --strict
composer check-platform-reqs
npm run build:css
vendor/bin/phpunit --testsuite Unit,HTTP
```

To exercise the web entry point, start it with `npm run serve` and make these requests from another terminal. The expected status codes are 200 for the home page, CSS, and health endpoint, 404 for the missing path, and 405 with `Allow: GET` for `POST /health`.

```bash
curl -i http://127.0.0.1:8080/
curl -I http://127.0.0.1:8080/css/app.css
curl -i http://127.0.0.1:8080/health
curl -i http://127.0.0.1:8080/missing
curl -i -X POST http://127.0.0.1:8080/health
```

Configure the fresh checkout's `.env.test` for an existing `skel_test` account, or supply its `TEST_DB_*` settings via the process environment. Then run `vendor/bin/phpunit` to verify the full installation.

## Project structure

- `config/` registers service definitions and routes. Add application routes in `config/routes.php`.
- `src/` contains the application factory, settings, controller, error handler, and PDO factory.
- `templates/` contains Twig views. `templates/layout/` provides the base layout and reusable header, navigation, and footer.
- `resources/css/input.css` is the Tailwind input. The build writes `public/css/app.css`.
- `public/` is the web root and contains the Slim front controller.
- `tests/` contains the PHPUnit unit, HTTP, and MySQL integration suites.

## Roadmap

- Add reusable tables sortable by data and ID, with unsortable action columns, plus pagination.
- Add flash messages, CSRF protection, and form validation.
- Add a project initialization script for setting up new applications from the skeleton.

CI and authentication are deferred.

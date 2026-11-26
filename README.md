# skel

A reusable PHP and MySQL application skeleton. Phase 1 provides the dependency baseline for Slim, Twig, Tailwind, PHP-DI, Guzzle, Dotenv, Monolog, Phinx, and PHPUnit. The web application, database setup, CSS entry point, and test suite are planned for later phases.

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

## Planned application setup

The development database will be `skel_dev` and the test database will be `skel_test`, each with separate credentials scoped to its own database. Supply real credentials and secrets through local ignored configuration or environment variables. Phase 1 requires no database provisioning.

The planned layout uses `config/` for configuration and routes, `public/` for the web root, `src/` for PHP code, `templates/` for Twig views, `resources/css/` for Tailwind source, `db/migrations/` for Phinx migrations, and `tests/` for PHPUnit suites. Once those entry points are in place, use `npm run serve` or `bash scripts/serve.sh` to start the web server, `npm run build:css` or `npm run watch:css` for Tailwind, and `./vendor/bin/phpunit` for tests.

## Roadmap

- Add the Slim application bootstrap, centralized configuration, routing, error handling and logging, plus a responsive Twig home page and reusable navigation templates.
- Add PDO setup, separate development and test configuration, repeatable Phinx migrations, automated tests, and a health endpoint.
- Add reusable tables sortable by data and ID, with unsortable action columns, plus pagination.
- Add flash messages, CSRF protection, and form validation.
- Add a project initialization script for setting up new applications from the skeleton.

CI and authentication are deferred.

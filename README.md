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

PHP-DI opens a PDO connection only when code requests it. Supply `DB_NAME`, `DB_USER`, and `DB_PASS` at that point, with `DB_HOST` and `DB_PORT` if the defaults are unsuitable. The planned development database is `skel_dev`, and the planned test database is `skel_test`, each with separately scoped credentials. Keep credentials and secrets in the environment or ignored local files. Database provisioning, test isolation, and migrations are planned for Phase 3.

### Project structure

- `config/` registers service definitions and routes. Add application routes in `config/routes.php`.
- `src/` contains the application factory, settings, controller, error handler, and PDO factory.
- `templates/` contains Twig views. `templates/layout/` provides the base layout and reusable header, navigation, and footer.
- `resources/css/input.css` is the Tailwind input. The build writes `public/css/app.css`.
- `public/` is the web root and contains the Slim front controller.

## Roadmap

- Add separate development and test database configuration, repeatable Phinx migrations, and automated tests.
- Add reusable tables sortable by data and ID, with unsortable action columns, plus pagination.
- Add flash messages, CSRF protection, and form validation.
- Add a project initialization script for setting up new applications from the skeleton.

CI and authentication are deferred.

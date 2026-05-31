# PROJECT_NAME

PROJECT_DESCRIPTION

## Setup

1. Copy this directory and rename it as your new project.
2. Update placeholders in config files:
   - `init.prompt` - change `PROJECT_NAME` to your app name.
   - `composer.json` - change `jeffskeith/PROJECT_NAME` and description.
   - `.env.example` - set your `DB_NAME` and other vars.
   - `phpunit.xml` - change test suite name and `DB_NAME`.
3. Run `composer install` to install PHP dependencies.
4. Run `npm install` to install Node dependencies.
5. Copy `.env.example` to `.env` and configure as needed.
   ```bash
   cp .env.example .env
   ```

## Development

- CSS: `npm run watch:css` to watch Tailwind changes.
- Testing: `./vendor/bin/phpunit` to run tests.
- Web: `npm run serve` or `bash scripts/serve.sh`.

## Project Structure

- `config/` - Application configuration.
- `public/` - Web root (CSS, images, assets).
- `src/` - Application source code.
- `templates/` - Twig templates.
- `tests/` - PHPUnit test files.
- `var/` - Runtime files (cache, uploads).
- `db/` - Database files/migrations.

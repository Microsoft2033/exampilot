# ExamPilot

ExamPilot is a mobile-first examination preparation platform for Nigerian learners. Its first release focuses on a trusted question library, practice, answer review, and progress tracking. Question content will be published only after source, verification, and rights checks.

## Stack

- Laravel 13 and PHP 8.3 or newer
- Blade-rendered pages
- Tailwind CSS and Alpine.js via Vite
- MySQL/InnoDB for local development and deployment
- App timezone: `Africa/Lagos`

## Local setup

1. Install PHP 8.3+ with `pdo_mysql`, Composer, Node.js, npm, and MySQL 8.0+ (or a compatible MariaDB release).
2. Install PHP dependencies with `composer install`.
3. Copy `.env.example` to `.env` if it does not exist, then generate an application key:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

4. Create the `exampilot` database in MySQL, then install the current schema and starter catalogue metadata:

   ```powershell
   mysql -u root -p -e "CREATE DATABASE exampilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   php artisan migrate --seed
   ```

   Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` to match your MySQL server. The starter seeder adds JAMB UTME, English Language, and Mathematics metadata; it does not include past-question content. Existing SQLite data in `database/database.sqlite` is left untouched and is not copied automatically.
5. Install frontend dependencies and build assets:

   ```powershell
   npm install
   npm run build
   ```

   During active UI work, use `npm run dev` in a separate terminal instead of rebuilding after every change.

6. Start Laravel locally:

   ```powershell
   php artisan serve
   ```

The landing page is available at `http://localhost:8000`. Laravel's `/up` endpoint provides the framework health response. Do not place real provider credentials or student data in development.

## Verification and operations

Run `composer test` for the PHPUnit suite, `composer audit --locked` for known PHP dependency advisories, and `npm run build` for production frontend assets. The app schedules `practice:sessions:expire` hourly; a deployed environment must run `php artisan schedule:run` every minute for scheduled tasks to execute.

See [`docs/production-runbook.md`](docs/production-runbook.md) for deployment, backup/restore, rollback, and remaining first-release gates.

## Project documents

The Markdown specifications in the project root are the product and engineering brief. `implementation-plan.md` controls release scope and order; `database-migration-plan.md` gives the schema batch details.

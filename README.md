# ExamPilot

ExamPilot is a mobile-first examination preparation platform for Nigerian learners. Its first release focuses on a trusted question library, practice, answer review, and progress tracking. Question content will be published only after source, verification, and rights checks.

## Stack

- Laravel 13 and PHP 8.3 or newer
- Blade-rendered pages
- Tailwind CSS and Alpine.js via Vite
- SQLite for local development; MySQL/InnoDB for deployment
- App timezone: `Africa/Lagos`

## Local setup

1. Install PHP 8.3+, Composer, Node.js, and npm.
2. Install PHP dependencies with `composer install`.
3. Copy `.env.example` to `.env` if it does not exist, then generate an application key:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

4. Create the local SQLite database and install the current catalogue schema and metadata:

   ```powershell
   New-Item -ItemType File database/database.sqlite
   php artisan migrate --seed
   ```

   The starter seeder adds JAMB UTME, English Language, and Mathematics metadata; it does not include past-question content.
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

## Project documents

The Markdown specifications in the project root are the product and engineering brief. `implementation-plan.md` controls release scope and order; `database-migration-plan.md` gives the schema batch details.

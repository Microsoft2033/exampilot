# ExamPilot

ExamPilot is a mobile-first examination preparation platform for Nigerian learners. Its first release focuses on a trusted question library, practice, answer review, and progress tracking. The architecture supports multiple approved API providers alongside licensed imports and ExamPilot-authored material. ALOC and SdashAPI are the first implemented API adapters. Content is published only after source, verification, and rights checks.

## Stack

- Laravel 13 and PHP 8.3 or newer
- Blade-rendered pages
- Tailwind CSS and Alpine.js via Vite
- MySQL/InnoDB for local development and deployment
- App timezone: `Africa/Lagos`

## Local setup

1. Install PHP 8.3+ with `pdo_mysql` and `sodium`, Composer, Node.js, npm, and MySQL 8.0+ (or a compatible MariaDB release). On Windows, enable `extension=php_sodium.dll` in the active `php.ini`.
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

## Image question OCR

Image-based question solving uses the Tesseract command-line OCR engine to extract text before an AI credit is used. Install Tesseract on the application server with the English language data, then set `TESSERACT_BINARY` in `.env` to `tesseract` when it is on `PATH`, or to the full executable path. For example, on Windows:

```dotenv
TESSERACT_BINARY="C:\\Program Files\\Tesseract-OCR\\tesseract.exe"
TESSERACT_LANGUAGE=eng
```

Check the installation with `tesseract --version` and `tesseract --list-langs`. Uploaded images are processed from the temporary upload and are not saved as question assets. Students can edit the OCR text before submitting it to Gemini. Tesseract may misread diagrams, handwriting, and complex equations; ask students to check the recognized text. See the [official Tesseract documentation](https://github.com/tesseract-ocr/tesseract#running-tesseract) for installation and command usage.

New email and password accounts verify their email with a six-digit code that expires after 10 minutes. Codes are stored as hashes, allow up to five attempts, and can be resent once per minute. Social accounts with provider-verified email addresses are verified by the provider. Passwords must contain at least six characters. The example mailer writes email to Laravel's log; configure a real mail transport in `.env` to deliver codes to inboxes.

## Google and Apple sign-in

Sign-in and registration share the Google and Apple buttons. Each provider links to the same student account when its verified email matches an existing account. Provider credentials are never stored in the repository; put them only in `.env`.

1. Create a Google OAuth web client and register `GOOGLE_REDIRECT_URI` as an authorized redirect URI.
2. Configure Sign in with Apple for a Services ID, enable it for the app's domain, and register `APPLE_REDIRECT_URI` as its return URL. Set `APPLE_CLIENT_SECRET` to a current Apple client secret JWT. Apple signing keys and client secrets need to be kept current.
3. Set `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `APPLE_CLIENT_ID`, and `APPLE_CLIENT_SECRET` in `.env`, then clear cached configuration with `php artisan config:clear`.
4. Apple callback testing needs a public HTTPS origin. Use an HTTPS development tunnel and register that exact origin and callback URL with Apple; plain `http://localhost` is not suitable for Apple's nonce cookie.

If provider credentials are not set, the buttons remain visible and return a setup message when selected. The existing email and password sign-in remains available.

## Verification and operations

Run `composer test` for the PHPUnit suite, `composer audit --locked` for known PHP dependency advisories, and `npm run build` for production frontend assets. The app schedules `practice:sessions:expire` hourly; a deployed environment must run `php artisan schedule:run` every minute for scheduled tasks to execute.

See [`docs/production-runbook.md`](docs/production-runbook.md) for deployment, backup/restore, rollback, and remaining first-release gates.

## Project documents

The Markdown specifications in the project root are the product and engineering brief. `implementation-plan.md` controls release scope and order; `database-migration-plan.md` gives the schema batch details.

# ExamPilot first-release deployment and readiness

This runbook describes the current Laravel application. It does not declare a production host, email provider, or content licence on the owner's behalf.

Use [the staff access lifecycle procedure](admin-access-review.md) for administrator onboarding, offboarding, and periodic access reviews. Administrator sign-in requires TOTP MFA. Scoped content-role changes are audited and invalidate existing administrator sessions. Full administrator provisioning and role changes remain a restricted CLI/maintenance operation.

## Release gates that still need owner or provider input

- Choose the initial exam bodies, subjects, and the minimum rights-cleared question coverage for launch. The starter seeder supplies catalogue metadata only.
- Confirm the production host's PHP 8.3+ extensions, MySQL version, public web root, private storage location, cron availability, outbound HTTPS, and worker support. Local use of `/up` does not validate the production host.
- Configure a production mail transport and verify address delivery, SPF, DKIM, and DMARC for the sending domain.
- Keep ALOC disabled until the production base URL, paid/commercial plan, applicable content rights, attribution obligations, and supported answer/scoring workflow are confirmed. Both adapters are server-side only; learner past-question search, timed mock exams, and syllabus outlines are served from enabled, rights-approved API providers, while the local question bank remains for authorized content-management review only.
- Publish the privacy notice, terms, content takedown process, and retention/deletion periods before accepting real student data.
- Provide an off-host encrypted backup destination and perform a restore rehearsal before launch.
- Test first-time TOTP enrollment, authenticator sign-in, one-time recovery-code use, and recovery-code replacement in staging before enabling admin accounts.
- Test that staff-role changes, AI credit adjustments, and audit/question exports redirect to step-up when MFA is older than 10 minutes, then return to the original form without executing the original action until it is submitted again.
- Confirm production `APP_KEY` backup and continuity procedures; administrator MFA secrets and recovery-code hashes are encrypted with it.
- Existing administrator sessions without the new session version are invalidated on their next request after this migration. Plan for administrators to sign in again and complete MFA enrollment.
- Apply all pending migrations, not only the new admin-security migration: the remaining mock-exam blueprint migrations are part of the current application schema.
- Enable the PHP sodium extension on the production CLI and web runtimes; Composer dependencies for Apple sign-in require it.

## CI and local verification

The GitHub Actions workflow runs the PHPUnit suite, checks Composer advisories, and builds the frontend bundle. Run the same checks locally:

```powershell
composer install
composer test
composer audit --locked
npm ci
npm run build
```

`/up` is Laravel's health endpoint. Practice cleanup runs hourly; pending Paystack payment reconciliation and expired OCR result cleanup run every ten minutes. Expired ALOC response-cache rows are pruned every minute, and ALOC cache rows are purged when caching rights or the cache feature flag are disabled. Production cron must run Laravel's scheduler once per minute:

```cron
* * * * * cd /path/to/current && php artisan schedule:run >> /dev/null 2>&1
```

Verify the registered schedule with `php artisan schedule:list`. Do not rely on the scheduler until the production cron entry is installed and observed running. Question image OCR and AI tutor requests are dispatched to the database queues `ai-ocr` and `ai-tutor`. Uploads stay on the private local disk and are deleted after OCR; AI prompts are stored only as encrypted temporary payloads until a worker processes them. Provision the queue and AI payload tables with migrations and keep a worker running:

```sh
php artisan queue:work database --queue=ai-tutor,ai-ocr,default --timeout=70 --tries=1
```

The database queue's `retry_after` must remain greater than the worker timeout. Monitor failed jobs and queue depth; OCR results expire after 30 minutes, and encrypted AI prompt payloads expire after six hours. The scheduler releases credits for expired AI requests and removes their payloads. Shared hosts without a reliable worker must not enable AI tutor or image OCR features.

## Production deployment checklist

1. Build the frontend in CI and deploy a reviewed source revision with its generated `public/build` assets.
2. Set the web server document root to Laravel's `public` directory. Keep `.env`, application source where supported, and private uploads outside it; never deploy local `.env` contents. Apache deployments use `public/.htaccess` to route requests and deny dotfiles and common secret, log, dump, and backup files. For Nginx or another server, configure equivalent deny rules and the Laravel front-controller rewrite; `.htaccess` is ignored there.
3. Configure `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, a unique `APP_KEY`, database, session, cache, mail, and log settings. Store provider secrets in the host's secret facility or protected environment configuration.
4. Admin sign-in requires authenticator-based TOTP setup and verification; staff should store the one-time recovery codes securely. Keep the same `APP_KEY` across deployments because MFA secrets and recovery-code hashes are encrypted at rest.
5. Install production PHP dependencies with `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`.
6. Take and verify a pre-deploy database backup.
7. Run `php artisan migrate --force`.
8. Apply the scoped staff permissions without running content/catalogue seeders: `php artisan db:seed --class=ContentPermissionsSeeder --force`.
9. Run `php artisan config:cache`, `php artisan route:cache`, and `php artisan view:cache`.
10. Confirm `GET /up` returns success, sign in with a verified student account, exercise a small practice flow, and inspect application logs.
11. Confirm session cleanup and payment reconciliation schedules are visible and the once-per-minute scheduler cron is active.

Paystack checkout stays unavailable until a server-side `PAYSTACK_SECRET_KEY` is configured and a product has an active, approved price. Keep `PAYSTACK_MODE=test` with a Paystack test key in non-production environments, and use `PAYSTACK_MODE=live` only with the production live key. Configure the Paystack webhook URL as `<APP_URL>/billing/paystack/webhook`, where `APP_URL` is the application's HTTPS origin; webhook signatures are validated against the raw request body. Test successful checkout, failed verification, webhook replay, and scheduled reconciliation in staging before enabling a live catalog price.

Payment callbacks and webhook verification still run synchronously with bounded HTTP timeouts. Topic tutoring, question solving, follow-up replies, and image OCR use the database queue. Keep the queue driver appropriate to the configured host and monitor the worker before enabling AI features in production.

## Database backup and restore

For MySQL, use a protected client option file readable only by the deploy/backup account. Keep backups encrypted and outside the application host. A basic logical backup command is:

```sh
mysqldump --defaults-extra-file=/secure/path/exampilot-mysql.cnf \
  --single-transaction --routines --triggers exampilot > /secure/backup/exampilot-$(date +%F-%H%M).sql
```

Set and document the retention period once the privacy and hosting decisions are made. Periodically restore a backup into a separate, isolated database, run `php artisan migrate:status`, and verify representative account, question, and practice records. Never rehearse a restore over production.

## Rollback and incident recovery

- Keep each deployment artifact and its source commit identifiable; retain the prior known-good artifact.
- If a code-only release fails and the database remains compatible, put the site in maintenance mode if available, restore the prior artifact, clear/rebuild Laravel caches, verify `/up`, then reopen traffic.
- Do not routinely run `migrate:rollback` during production rollback. Prefer forward-compatible migrations and a corrective release. If data repair is required, stop writes, preserve a fresh backup, and follow the separately approved recovery procedure.
- For suspected credential exposure, revoke and replace the affected key, invalidate relevant sessions, inspect audit/security logs, and record the incident.
- Record incident start/end, affected release, actions, and any student-data impact. Follow the published privacy incident process once established.

## Evidence to record before launch

- Host/PHP/database/cron/worker capability check.
- Successful clean-database migration and staging smoke run.
- Successful encrypted backup and isolated restore rehearsal.
- Verified mail delivery and domain authentication.
- Signed-off question source/right records for the launch collection.
- ALOC production plan, endpoint, and rights approval if it will be enabled.
- Approved privacy, terms, retention, accessibility, and student support procedures.

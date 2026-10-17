# ExamPilot first-release deployment and readiness

This runbook describes the current Laravel application. It does not declare a production host, email provider, or content licence on the owner's behalf.

## Release gates that still need owner or provider input

- Choose the initial exam bodies, subjects, and the minimum rights-cleared question coverage for launch. The starter seeder supplies catalogue metadata only.
- Confirm the production host's PHP 8.3+ extensions, MySQL version, public web root, private storage location, cron availability, outbound HTTPS, and worker support. Local use of `/up` does not validate the production host.
- Configure a production mail transport and verify address delivery, SPF, DKIM, and DMARC for the sending domain.
- Keep ALOC disabled until the production base URL, paid/commercial plan, applicable content rights, attribution obligations, and supported answer/scoring workflow are confirmed. The current adapter is server-side only; the student practice flow uses ExamPilot's reviewed local question bank.
- Publish the privacy notice, terms, content takedown process, and retention/deletion periods before accepting real student data.
- Provide an off-host encrypted backup destination and perform a restore rehearsal before launch.
- Require MFA or an equivalent protected sign-in process for privileged production staff before enabling admin accounts.

## CI and local verification

The GitHub Actions workflow runs the PHPUnit suite, checks Composer advisories, and builds the frontend bundle. Run the same checks locally:

```powershell
composer install
composer test
composer audit --locked
npm ci
npm run build
```

`/up` is Laravel's health endpoint. Practice cleanup runs hourly and pending Paystack payment reconciliation runs every ten minutes; production cron must run Laravel's scheduler once per minute:

```cron
* * * * * cd /path/to/current && php artisan schedule:run >> /dev/null 2>&1
```

Verify the registered schedule with `php artisan schedule:list`. Do not rely on the scheduler until the production cron entry is installed and observed running.

## Production deployment checklist

1. Build the frontend in CI and deploy a reviewed source revision with its generated `public/build` assets.
2. Keep `.env`, application source where supported, and private uploads outside the public web root. Never deploy local `.env` contents.
3. Configure `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, a unique `APP_KEY`, database, session, cache, mail, and log settings. Store provider secrets in the host's secret facility or protected environment configuration.
4. Install production PHP dependencies with `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`.
5. Take and verify a pre-deploy database backup.
6. Run `php artisan migrate --force`.
7. Run `php artisan config:cache`, `php artisan route:cache`, and `php artisan view:cache`.
8. Confirm `GET /up` returns success, sign in with a verified student account, exercise a small practice flow, and inspect application logs.
9. Confirm session cleanup and payment reconciliation schedules are visible and the once-per-minute scheduler cron is active.

Paystack checkout stays unavailable until a server-side `PAYSTACK_SECRET_KEY` is configured and a product has an active, approved price. Keep `PAYSTACK_MODE=test` with a Paystack test key in non-production environments, and use `PAYSTACK_MODE=live` only with the production live key. Configure the Paystack webhook URL as `<APP_URL>/billing/paystack/webhook`, where `APP_URL` is the application's HTTPS origin; webhook signatures are validated against the raw request body. Test successful checkout, failed verification, webhook replay, and scheduled reconciliation in staging before enabling a live catalog price.

The current app has no queued AI, import, or payment jobs; payment callbacks and webhook verification run synchronously with bounded HTTP timeouts. Keep the queue driver appropriate to the configured host; do not switch to a database or Redis queue without provisioning its tables/service and a monitored worker.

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

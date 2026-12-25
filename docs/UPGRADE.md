# Upgrade

Keep the current release available until the new one passes its checks. Never regenerate `APP_KEY` during an upgrade.

## Supported starting versions

| Upgrading to | From |
| --- | --- |
| 0.3.0 | 0.2.0 |
| 0.2.0 | 0.1.0, including the security preview |

The v0.2.0 migration copies the current service name and change cutoff onto existing appointments. It keeps their times and buffers and adds a table for partial-day time off. The v0.3.0 migration adds appointment outcomes. It preserves booked terms, cancellation state and existing weekly hours. Earlier single-interval schedules remain readable until staff next save their hours.

## Steps

1. Read the changelog for the new version. Compare required PHP extensions, new environment keys and database changes.
2. Try the new release on a private staging copy with outbound mail off (`MAIL_MAILER=unconfigured`).
3. Put the live site in maintenance mode: `php artisan down` (or upload a maintenance page if you have no shell). Pause cron.
4. Take a backup: `php artisan starter:backup --password=...`, plus a copy of `.env`. Keep both outside the hosting account.
5. Verify the new ZIP's checksum and extract it into a new private folder.
6. Copy `.env` and the whole `storage/app/private` folder from the old folder into the new one.
7. Run the migrations once: `php artisan migrate --force`.
8. Clear stale caches: `php artisan optimize:clear`.
9. Switch the document root to the new `public/` folder.
10. Sign in, check an existing appointment and its calendar download, and send a test email. Then `php artisan up` and resume cron.

## If the upgrade fails

Stay in maintenance mode and keep the logs (they contain no secrets). If the schema did not change, switch the document root back to the old folder. Otherwise restore the database, `.env` and private files together from step 4 (see [RECOVERY.md](RECOVERY.md)) and switch back. Reconcile anything written since the backup before reopening.

MySQL runs schema changes outside transactions, so a failed migration can leave a partial schema. That is why step 4 is required.

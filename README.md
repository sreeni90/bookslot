# BookSlot

BookSlot is a self-hosted appointment scheduler for small studios, consultants and service businesses. Publish a booking page for each service, let visitors pick a time in their own timezone and manage upcoming appointments from a workspace calendar.

## Features

- Publish and edit services with a description, duration, buffers, minimum notice, booking window and guest change cutoff. Confirmed bookings keep their original terms.
- Add workspace members as staff. Each staff member can maintain weekly hours and block entire dates or parts of a day.
- Share `/book/{workspace}` for the service list or `/book/{workspace}/{service}` for a specific service.
- Confirm an appointment without a guest account. Guests get a private link to reschedule with the same staff member or cancel. Guests can download the appointment as a calendar event.
- Send confirmations and changes through the starter's email outbox. Optional cron processes queued mail and reminder events.
- Use the inherited Laravel SaaS Starter for accounts, workspace roles, private uploads, the browser installer and backups. See [.starter-origin](.starter-origin) for the source revision.

Workspace staff can book on a guest’s behalf, move or cancel appointments, and record outcomes after they end. The calendar shows a day or week in workspace time. Staff can divide a day into separate working intervals. See the [v0.3.0 guide](docs/V0.3.0.md).

## Screenshots

| Workspace bookings | Guest booking |
| --- | --- |
| ![Staff calendar and published services](docs/screenshots/dashboard.png) | ![Mobile form with available consultation times](docs/screenshots/booking.png) |

More screenshots and browser setup steps are in the [installation guide](docs/INSTALL.md).

## Start locally

Use PHP 8.3 or 8.4, Composer, Node.js 22 and a supported database. MySQL 8.4 and MariaDB 10.11 are the shared-hosting targets. SQLite works for local testing.

```bash
composer install
npm ci --ignore-scripts
npm run build
cp .env.example .env
php artisan key:generate
# Configure the database in .env before running the installer.
php artisan starter:install
php artisan serve
```

1. Sign in and open **Bookings** in your workspace.
2. Add your account as a staff member and save weekly hours in your timezone.
3. Publish a service and select its staff.
4. Open its booking link in a private browser window. Confirm an appointment and check both the confirmation page and the staff calendar.

## Host on cPanel or DirectAdmin

See [Install](docs/INSTALL.md), [Hosting](docs/HOSTING.md) and [Recovery](docs/RECOVERY.md). Use the `public/` directory as the web root. Build production assets and Composer dependencies before uploading to a host without those tools.

Configure SMTP to send real confirmations. Set `MAIL_MAILER=array` in a disposable demo so the app keeps outgoing messages in memory. Production keeps booking mail pending until a delivery transport is configured. The development `log` transport writes message bodies, including private booking links. Configure the web server or proxy to redact paths under `/manage/` from access logs. Keep `APP_KEY` and database backups private.

Run Laravel's scheduler to send timed reminders. A reminder is queued for a confirmed appointment within 24 hours of its start. Booking and on-screen management work without cron. Workspace owners can inspect pending booking messages and retry them from **Bookings**.

## Scope

BookSlot v0.2.0 supports one weekly opening interval per staff member per day, whole-day closures and one-off time blocks. Public service URLs stay stable when you edit a service. Pausing a service preserves existing appointments. Guests can reschedule with their original staff member while that person remains eligible. The app labels repeated daylight-saving hours by offset and skips slots that cross a clock change. Calendar downloads are one-time imports. External calendar sync, payments, group bookings and video links are outside this version. See the [v0.2.0 feature plan](docs/V0.2.0.md).

## Development

Run `php artisan test` for the inherited and BookSlot feature tests. Locally, the installer test for MySQL or MariaDB is skipped until its separate test database is configured. See [Hosting](docs/HOSTING.md) for infrastructure requirements, the [OWASP review](docs/OWASP.md) for security controls, and the [security policy](SECURITY.md) for reporting instructions.

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).

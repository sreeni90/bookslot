# Install BookSlot on shared hosting

Use the **install ZIP** from the [Releases page](https://github.com/sreeni90/bookslot/releases) or the install ZIP attached to a successful **Release package** workflow. It includes PHP dependencies and compiled assets. BookSlot creates its database tables and first workspace from the browser. You only need to create an empty database in your hosting panel.

## 1. Prepare the hosting account

- Select PHP 8.3 or 8.4 for the site and CLI. Enable ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, pdo_mysql, session, tokenizer and xml. ZIP support is needed for backup and restore. GD enables image features.
- In cPanel or DirectAdmin, create a MySQL 8.4 or MariaDB 10.11 database and a dedicated user with rights on that database. Keep the full names, including any account prefix.
- Set up a dedicated domain or subdomain with HTTPS, such as `bookings.example.com`. Point the document root to BookSlot's `public/` directory. For example, extract the archive into `/home/account/apps/bookslot` and set the document root to `/home/account/apps/bookslot/public`.
- Verify the installer download against its companion checksum. The command below should print `OK`.

```sh
sha256sum -c bookslot-<version>-install.zip.sha256
```

## 2. Create a private setup secret

Use a password manager to generate a random 64-character value, or run `openssl rand -hex 32` on your own computer. In the hosting file manager, create `storage/app/private/installer/setup-secret.txt` under the extracted BookSlot directory. Paste the value and save. This directory must be outside the web root. Restrict the file to the application account when the hosting panel permits it.

## 3. Install through the browser

1. Open `https://bookings.example.com/install`. Paste the setup secret into **Unlock setup**. The unlocked session lasts 20 minutes. You can enter the secret again if you need more time.
2. Enter the HTTPS site origin and the empty database details. Enter your owner name, email, password and workspace name. Keep **Email delivery** closed to configure SMTP later.
3. Select **Install**. BookSlot writes its private configuration, runs its migrations, creates the owner and workspace, and removes the setup secret. The browser goes to the sign-in page. Revisiting `/install` should return 404.
4. If a server check needs attention, correct the item listed on the page. If setup stopped after writing its configuration, resume using the same database. See [Recovery](RECOVERY.md) before deleting journal files or retrying on a different database.

![BookSlot setup form showing passed server checks and site fields](screenshots/installer.png)

## 4. Verify the install

- Confirm `/.env`, `/composer.json`, `/storage/logs/laravel.log`, and `/.git/config` return 403 or 404 without serving the contents.
- Sign in and open **Bookings**. Add yourself as staff, set working hours and publish a service. Open the public booking page in a separate browser session and confirm a test booking.
- Configure SMTP, send a test message from **Installation**, and confirm it arrives. If SMTP was skipped, booking still works and pending booking messages are available for owner retry. See [Hosting](HOSTING.md) for TLS and cron.
- Store a private backup of the database, `.env` including `APP_KEY`, and uploaded files. The original key is needed to restore encrypted data.

## Source checkout

```sh
git clone https://github.com/sreeni90/bookslot.git
cd bookslot
composer install --no-dev --optimize-autoloader
npm ci --ignore-scripts
npm run build
cp .env.example .env
php artisan key:generate
# Set DB_*, the HTTPS APP_URL, APP_ENV=production and APP_DEBUG=false.
php artisan starter:install
```

The command-line installer asks for the owner and workspace and runs the same migrations. See [Hosting](HOSTING.md) for permissions and files to keep outside the web root.

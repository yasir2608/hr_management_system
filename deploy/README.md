# Short HR: production server setup

One Linux server runs everything: Nginx, PHP-FPM (Laravel API), MySQL, the Next.js frontend, the queue worker
and the scheduler.

```
            https://hr.shortteams.com    ┐
            https://admin.shortteams.com ┴─> Nginx ─> Next.js (127.0.0.1:3000, Supervisor)
            https://api.shortteams.com   ───> Nginx ─> PHP-FPM ─> Laravel ─> MySQL
                                                       queue worker (Supervisor), scheduler (cron)
```

The product runs on `shortteams.com`: the company HRMS on `hr.`, the staff console on `admin.` and the API on
`api.`. The staff console's address **must start with `admin.`**, because the app tells the two portals apart by
hostname.

| File | Goes to |
|---|---|
| `nginx/hrms-api.conf` | `/etc/nginx/sites-available/hrms-api` |
| `nginx/hrms-frontend.conf` | `/etc/nginx/sites-available/hrms-frontend` |
| `supervisor/hrms.conf` | `/etc/supervisor/conf.d/hrms.conf` |
| `cron/hrms` | `/etc/cron.d/hrms` |
| `deploy.sh` | run from the repo: `sudo /var/www/hrms/deploy/deploy.sh` |
| `backup.sh` | run nightly by cron and before migrations |
| `../backend/.env.production.example` | copy to `backend/.env` |
| `../frontend/.env.production.example` | copy to `frontend/.env.production.local` |

---

## 1. Server and DNS

- **Server:** Ubuntu 24.04 LTS, at least 2 vCPU, 4 GB RAM and 40 GB disk (the Next.js build needs the memory).
  Any provider works, for example DigitalOcean, Hetzner, Linode or AWS Lightsail.
- **DNS:** create three `A` records on shortteams.com pointing to the server's IP: `api`, `hr` and `admin`.
- Sign in as a sudo user (not root) with an SSH key, and turn off password login over SSH.

## 2. Packages

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip nginx mysql-server supervisor certbot python3-certbot-nginx ufw

# PHP 8.4
sudo add-apt-repository -y ppa:ondrej/php
sudo apt install -y php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-intl php8.4-gd

# Composer
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer

# Node.js 22 LTS
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
```

In `/etc/php/8.4/fpm/php.ini` set `upload_max_filesize = 12M`, `post_max_size = 12M` and `expose_php = Off`, then
`sudo systemctl restart php8.4-fpm`.

## 3. Firewall

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

MySQL stays on localhost and is never opened to the internet.

## 4. MySQL

```bash
sudo mysql_secure_installation
sudo mysql
```

```sql
CREATE DATABASE hr_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'hrms'@'localhost' IDENTIFIED BY 'A-LONG-RANDOM-PASSWORD';
GRANT ALL PRIVILEGES ON hr_management.* TO 'hrms'@'localhost';
-- Read-only user for backups
CREATE USER 'hrms_backup'@'localhost' IDENTIFIED BY 'ANOTHER-LONG-RANDOM-PASSWORD';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT ON hr_management.* TO 'hrms_backup'@'localhost';
FLUSH PRIVILEGES;
```

Create `/root/.hrms-backup.cnf` with mode `600` for the backup script:

```ini
[client]
user=hrms_backup
password=ANOTHER-LONG-RANDOM-PASSWORD
```

```bash
sudo chmod 600 /root/.hrms-backup.cnf
```

## 5. Code

The app runs as `www-data`, which owns the checkout. Give it a read-only **deploy key** for the repository:

```bash
sudo mkdir -p /var/www/.ssh /var/www/hrms /var/log/hrms /var/backups/hrms
sudo chown -R www-data:www-data /var/www /var/log/hrms
sudo -u www-data ssh-keygen -t ed25519 -f /var/www/.ssh/id_ed25519 -N ""
sudo cat /var/www/.ssh/id_ed25519.pub   # add as a read-only deploy key in the GitHub repository settings
sudo -u www-data git clone git@github.com:OWNER/REPO.git /var/www/hrms
sudo chmod +x /var/www/hrms/deploy/*.sh
```

The server copy stays on `main`. Merge into `main` first, then deploy.

## 6. Backend

```bash
cd /var/www/hrms/backend
sudo -u www-data cp .env.production.example .env
sudo -u www-data nano .env          # fill every value marked CHANGE
sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction
sudo -u www-data php artisan key:generate
sudo -u www-data php artisan passport:keys   # signing keys for "Sign in with Short"
sudo chmod 640 .env
```

**Keep a copy of `APP_KEY` outside the server** (for example in a password manager). Payroll, tax and bank data
are encrypted with it; a restored database is unreadable without it.

Create the tables (this is the one step you run yourself; never run `migrate:fresh` or `db:seed` here, because
the seeders fill the database with **demo companies**):

```bash
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
```

Create your first staff-console user (you will be asked for the password):

```bash
sudo -u www-data php artisan platform:create-staff you@shortteams.com "Your Name" --billing
```

Customer companies sign up themselves at `https://hr.shortteams.com/register`.

## 7. Frontend

```bash
cd /var/www/hrms/frontend
sudo -u www-data cp .env.production.example .env.production.local
sudo -u www-data nano .env.production.local    # set the three addresses
sudo -u www-data -H npm ci --no-audit --no-fund
sudo -u www-data -H npm run build
```

## 8. Nginx and HTTPS

```bash
sudo cp /var/www/hrms/deploy/nginx/hrms-api.conf /etc/nginx/sites-available/hrms-api
sudo cp /var/www/hrms/deploy/nginx/hrms-frontend.conf /etc/nginx/sites-available/hrms-frontend
sudo nano /etc/nginx/sites-available/hrms-api /etc/nginx/sites-available/hrms-frontend   # set your domain
sudo ln -s /etc/nginx/sites-available/hrms-api /etc/nginx/sites-enabled/
sudo ln -s /etc/nginx/sites-available/hrms-frontend /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

# Free Let's Encrypt certificates; certbot adds HTTPS and the HTTP -> HTTPS redirect, and renews automatically.
sudo certbot --nginx -d api.shortteams.com -d hr.shortteams.com -d admin.shortteams.com --redirect
```

## 9. Background processes and scheduler

```bash
sudo cp /var/www/hrms/deploy/supervisor/hrms.conf /etc/supervisor/conf.d/hrms.conf
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status            # hrms-queue and hrms-frontend should be RUNNING

sudo cp /var/www/hrms/deploy/cron/hrms /etc/cron.d/hrms
sudo chown root:root /etc/cron.d/hrms && sudo chmod 644 /etc/cron.d/hrms
```

The scheduler runs: future-dated employee changes (00:15), the retention purge of former employees' data
(02:30) and reminders (08:00). The backup runs at 01:30.

## 10. Check it works

- `https://api.shortteams.com/up` shows a green "Application up" page.
- `https://hr.shortteams.com/register` creates a company; the invitation and password-reset emails arrive.
- `https://admin.shortteams.com/login` signs in the staff user from step 6.
- `sudo -u www-data php /var/www/hrms/backend/artisan employees:purge-expired-data --dry-run` runs without errors.
- `sudo /var/www/hrms/deploy/backup.sh` writes a backup to `/var/backups/hrms`.

## Deploying updates

```bash
sudo /var/www/hrms/deploy/deploy.sh
```

It pulls `main`, installs dependencies, rebuilds the frontend and restarts the worker and the frontend. If new
migrations are waiting, it lists them, takes a backup and **asks you** before running them.

## Backups

`backup.sh` saves the database, uploaded files (`backend/storage/app/private`) and `backend/.env`, keeping 14
days in `/var/backups/hrms`. **This is not enough on its own:** if the server is lost, so are its backups. Copy
the folder off the server every night, for example with `rclone` to S3, Backblaze B2 or your provider's object
storage, and **test a restore** before launch:

```bash
gunzip < database.sql.gz | mysql hr_management_restore_test
tar -xzf files.tar.gz -C /tmp/restore-test
```

## When Short Ticketing is launched

Short HR signs people in for it. Register it once, on the Short HR server (the secret is shown once; put it in
Ticketing's settings), then set `TICKETS_URL` in `backend/.env` and run `deploy.sh` again:

```bash
cd /var/www/hrms/backend
sudo -u www-data php artisan platform:register-app tickets --redirect_uri=https://TICKETING-ADDRESS/auth/callback
sudo -u www-data php artisan platform:app-notices tickets https://TICKETING-ADDRESS/short/notices
```

## Security checklist

- [ ] `APP_DEBUG=false` and `APP_ENV=production` in `backend/.env`
- [ ] `APP_KEY` stored safely off the server
- [ ] SSH key login only, firewall on, `unattended-upgrades` enabled
- [ ] MySQL not reachable from outside
- [ ] Mail domain verified with SPF and DKIM
- [ ] Off-site backups running and a restore tested
- [ ] Uptime monitoring on `https://api.shortteams.com/up` and `https://hr.shortteams.com/login`

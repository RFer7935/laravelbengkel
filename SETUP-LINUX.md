# Setup Guide — Linux

## Prerequisites

| Requirement | How to check |
|-------------|-------------|
| **Docker Engine** | `docker --version` |
| **Docker Compose** | `docker compose version` |
| **Git** | `git --version` |

> **Note:** You do NOT need PHP, Composer, Node.js, or MySQL installed locally. Everything runs inside Docker via Laravel Sail.

### Install Docker & Git

#### Ubuntu / Debian

```bash
# Docker
sudo apt update
sudo apt install ca-certificates curl gnupg
sudo install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo $VERSION_CODENAME) stable" | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
sudo apt update
sudo apt install docker-ce docker-ce-cli containerd.io docker-compose-plugin

# Git
sudo apt install git
```

#### Fedora

```bash
# Docker
sudo dnf -y install dnf-plugins-core
sudo dnf config-manager --add-repo https://download.docker.com/linux/fedora/docker-ce.repo
sudo dnf install docker-ce docker-ce-cli containerd.io docker-compose-plugin
sudo systemctl start docker
sudo systemctl enable docker

# Git
sudo dnf install git
```

#### openSUSE (Tumbleweed / Leap)

```bash
# Docker
sudo zypper install docker docker-compose
sudo systemctl start docker
sudo systemctl enable docker

# Git
sudo zypper install git
```

#### Arch Linux

```bash
# Docker
sudo pacman -S docker docker-compose
sudo systemctl start docker
sudo systemctl enable docker

# Git
sudo pacman -S git
```

### Add your user to the docker group (all distros)

```bash
sudo usermod -aG docker $USER
# Log out and log back in for this to take effect
```

Verify Docker is working:

```bash
docker run --rm hello-world
```

---

## 1. First Time Clone

```bash
# 1. Clone the repository
git clone <repository-url>
cd laravelbengkel

# 2. Copy environment file
cp .env.example .env

# 3. Install Composer dependencies (using Docker — no local PHP needed)
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs

# 4. Start Docker containers
./vendor/bin/sail up -d

# 5. Generate application key
./vendor/bin/sail artisan key:generate

# 6. Run database migrations
./vendor/bin/sail artisan migrate

# 7. Install frontend dependencies
./vendor/bin/sail npm install

# 8. Build frontend assets
./vendor/bin/sail npm run build
```

Open **http://localhost** — you should see the BengkelPro role selection page.

### Recommended: Add shell alias

Add this to your shell config file:

```bash
# For bash (~/.bashrc)
echo "alias sail='./vendor/bin/sail'" >> ~/.bashrc
source ~/.bashrc

# For zsh (~/.zshrc)
echo "alias sail='./vendor/bin/sail'" >> ~/.zshrc
source ~/.zshrc

# For fish (~/.config/fish/config.fish)
echo "alias sail='./vendor/bin/sail'" >> ~/.config/fish/config.fish
source ~/.config/fish/config.fish
```

Now you can use `sail` instead of `./vendor/bin/sail` everywhere.

---

## 2. Development

### Starting dev environment

```bash
# Start containers (if not already running)
sail up -d

# Start Vite dev server (hot reload)
sail npm run dev
```

The Vite dev server runs on port `5173` with Hot Module Replacement — CSS/JS changes reflect instantly in the browser.

### Common commands

| Command | Description |
|---------|-------------|
| `sail up -d` | Start all containers in background |
| `sail down` | Stop all containers |
| `sail restart` | Restart all containers |
| `sail ps` | Show running containers |
| `sail logs -f` | Follow container logs |
| `sail shell` | Open bash shell inside container |
| `sail root-shell` | Open root shell inside container |
| `sail mysql` | Open MySQL CLI |

### Artisan commands

| Command | Description |
|---------|-------------|
| `sail artisan migrate` | Run pending migrations |
| `sail artisan migrate:rollback` | Rollback last migration batch |
| `sail artisan migrate:fresh` | Drop all tables & re-run migrations |
| `sail artisan migrate:fresh --seed` | Fresh migrate + seed data |
| `sail artisan make:model Name -mfc` | Create model + migration + factory + controller |
| `sail artisan tinker` | Interactive PHP REPL |
| `sail artisan route:list` | List all registered routes |
| `sail artisan cache:clear` | Clear application cache |

### Database access via GUI

Connect with TablePlus, DBeaver, or any MySQL client:

| Field | Value |
|-------|-------|
| Host | `127.0.0.1` |
| Port | `3306` |
| Database | `bengkel_pro` |
| Username | `sail` |
| Password | `password` |

### Stopping development

```bash
# Stop Vite: Ctrl+C in the terminal running npm run dev

# Stop all containers
sail down
```

---

## 3. Production (VPS Deployment)

### Server requirements

- Linux server (Ubuntu 22.04+, Debian 12+, Fedora 39+, or openSUSE Leap 15.5+)
- PHP 8.3+ with required extensions
- MySQL 8.0+
- Composer 2.x
- Node.js 20+ (for asset building only)
- Nginx
- Supervisor (for queue workers)

### Step 1 — Install server dependencies

#### Ubuntu / Debian

```bash
# PHP & extensions
sudo apt update
sudo apt install php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring \
    php8.3-xml php8.3-bcmath php8.3-curl php8.3-zip php8.3-gd unzip

# MySQL
sudo apt install mysql-server
sudo mysql_secure_installation

# Nginx & Supervisor
sudo apt install nginx supervisor

# Node.js (for building assets)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install nodejs

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

#### Fedora

```bash
# PHP & extensions
sudo dnf install php-fpm php-cli php-mysqlnd php-mbstring \
    php-xml php-bcmath php-curl php-zip php-gd unzip

# MySQL
sudo dnf install mysql-server
sudo systemctl start mysqld
sudo systemctl enable mysqld
sudo mysql_secure_installation

# Nginx & Supervisor
sudo dnf install nginx supervisor
sudo systemctl enable nginx

# Node.js
sudo dnf install nodejs npm

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

#### openSUSE

```bash
# PHP & extensions
sudo zypper install php8-fpm php8-cli php8-mysql php8-mbstring \
    php8-xmlwriter php8-bcmath php8-curl php8-zip php8-gd unzip

# MySQL (MariaDB is default on openSUSE)
sudo zypper install mariadb mariadb-client
sudo systemctl start mariadb
sudo systemctl enable mariadb
sudo mysql_secure_installation

# Nginx & Supervisor
sudo zypper install nginx supervisor
sudo systemctl enable nginx

# Node.js
sudo zypper install nodejs20 npm20

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### Step 2 — Setup MySQL

```bash
sudo mysql
```

```sql
CREATE DATABASE bengkel_pro;
CREATE USER 'bengkel_user'@'localhost' IDENTIFIED BY 'your-strong-password';
GRANT ALL PRIVILEGES ON bengkel_pro.* TO 'bengkel_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### Step 3 — Deploy application

```bash
cd /var/www
sudo git clone <repository-url> bengkelpro
cd bengkelpro

# Install dependencies (production mode)
composer install --optimize-autoloader --no-dev
npm ci
npm run build

# Configure environment
cp .env.example .env
nano .env
```

Edit `.env` for production:

```env
APP_NAME=BengkelPro
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bengkel_pro
DB_USERNAME=bengkel_user
DB_PASSWORD=your-strong-password

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

### Step 4 — Initialize application

```bash
php artisan key:generate
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Step 5 — Set permissions

#### Ubuntu / Debian (web user: `www-data`)

```bash
sudo chown -R www-data:www-data /var/www/bengkelpro
sudo chmod -R 755 /var/www/bengkelpro/storage
sudo chmod -R 755 /var/www/bengkelpro/bootstrap/cache
```

#### Fedora (web user: `nginx`)

```bash
sudo chown -R nginx:nginx /var/www/bengkelpro
sudo chmod -R 755 /var/www/bengkelpro/storage
sudo chmod -R 755 /var/www/bengkelpro/bootstrap/cache
# SELinux context (Fedora only)
sudo chcon -R -t httpd_sys_rw_content_t /var/www/bengkelpro/storage
sudo chcon -R -t httpd_sys_rw_content_t /var/www/bengkelpro/bootstrap/cache
```

#### openSUSE (web user: `nginx`)

```bash
sudo chown -R nginx:nginx /var/www/bengkelpro
sudo chmod -R 755 /var/www/bengkelpro/storage
sudo chmod -R 755 /var/www/bengkelpro/bootstrap/cache
```

### Step 6 — Nginx config

Create the Nginx config file:

| Distro | Config path |
|--------|-------------|
| Ubuntu/Debian | `/etc/nginx/sites-available/bengkelpro` |
| Fedora | `/etc/nginx/conf.d/bengkelpro.conf` |
| openSUSE | `/etc/nginx/conf.d/bengkelpro.conf` |

```nginx
server {
    listen 80;
    server_name yourdomain.com;
    root /var/www/bengkelpro/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        # Ubuntu/Debian:
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        # Fedora:
        # fastcgi_pass unix:/run/php-fpm/www.sock;
        # openSUSE:
        # fastcgi_pass unix:/run/php-fpm/php-fpm.sock;

        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable the site:

```bash
# Ubuntu/Debian
sudo ln -s /etc/nginx/sites-available/bengkelpro /etc/nginx/sites-enabled/

# Fedora / openSUSE — config is already in conf.d/, no symlink needed

# Test & reload (all distros)
sudo nginx -t
sudo systemctl reload nginx
```

### Step 7 — Supervisor for queue worker

| Distro | Config path |
|--------|-------------|
| Ubuntu/Debian | `/etc/supervisor/conf.d/bengkelpro-worker.conf` |
| Fedora | `/etc/supervisord.d/bengkelpro-worker.ini` |
| openSUSE | `/etc/supervisor.d/bengkelpro-worker.conf` |

```ini
[program:bengkelpro-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/bengkelpro/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data     ; Ubuntu/Debian: www-data | Fedora/openSUSE: nginx
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/bengkelpro/storage/logs/worker.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start bengkelpro-worker:*
```

---

## Troubleshooting

### Port 80 already in use

```bash
# Check what's using port 80
sudo lsof -i :80           # Ubuntu/Debian
sudo ss -tlnp | grep :80   # Fedora/openSUSE (if lsof not installed)

# Option 1: Stop the service using port 80
sudo systemctl stop apache2    # Ubuntu/Debian
sudo systemctl stop httpd      # Fedora
sudo systemctl stop apache2    # openSUSE

# Option 2: Change the app port in .env
APP_PORT=8080
sail down && sail up -d
# App available at http://localhost:8080
```

### Port 3306 already in use

```bash
# Change the forward port in .env
FORWARD_DB_PORT=33060
sail down && sail up -d
```

### Permission issues

```bash
# Fix file ownership after Docker creates files as root
sudo chown -R $USER:$USER vendor/ node_modules/ storage/ bootstrap/cache/
```

### SELinux blocking access (Fedora)

```bash
# Check if SELinux is causing issues
sudo ausearch -m avc -ts recent

# Fix: allow Nginx to serve the app
sudo chcon -R -t httpd_sys_content_t /var/www/bengkelpro
sudo chcon -R -t httpd_sys_rw_content_t /var/www/bengkelpro/storage
sudo chcon -R -t httpd_sys_rw_content_t /var/www/bengkelpro/bootstrap/cache
sudo setsebool -P httpd_can_network_connect 1
```

### Firewall blocking ports (Fedora/openSUSE)

```bash
# Fedora (firewalld)
sudo firewall-cmd --add-service=http --permanent
sudo firewall-cmd --add-service=https --permanent
sudo firewall-cmd --reload

# openSUSE (firewalld)
sudo firewall-cmd --add-service=http --permanent
sudo firewall-cmd --add-service=https --permanent
sudo firewall-cmd --reload
```

### MySQL connection refused

```bash
# Check if MySQL container is healthy
sail ps

# View MySQL logs
sail logs mysql

# Restart MySQL
sail restart mysql

# Wait ~30 seconds then retry migrations
sail artisan migrate
```

### Rebuild Docker image

```bash
sail build --no-cache
sail up -d
```

### Clear all caches

```bash
sail artisan optimize:clear
```

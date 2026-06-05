# Setup Guide — Windows

## Prerequisites

| Requirement | How to check | Install |
|-------------|-------------|---------|
| **WSL 2** | `wsl --version` | [Install WSL](https://learn.microsoft.com/en-us/windows/wsl/install) |
| **Docker Desktop** | Open Docker Desktop app | [Download Docker Desktop](https://www.docker.com/products/docker-desktop/) |
| **Git** | `git --version` | [Download Git for Windows](https://git-scm.com/download/win) |

> **Note:** You do NOT need PHP, Composer, Node.js, or MySQL installed locally. Everything runs inside Docker via Laravel Sail.

> **Important:** Laravel Sail on Windows requires **WSL 2** (Windows Subsystem for Linux). Docker Desktop must be configured to use the WSL 2 backend.

---

## WSL 2 Setup (One-Time)

If you haven't installed WSL 2 yet:

### Step 1 — Install WSL 2

Open **PowerShell as Administrator** and run:

```powershell
wsl --install
```

This installs Ubuntu by default. Restart your computer when prompted.

### Step 2 — Set WSL 2 as default

```powershell
wsl --set-default-version 2
```

### Step 3 — Configure Docker Desktop for WSL 2

1. Open **Docker Desktop**
2. Go to **Settings** > **General**
3. Check **Use the WSL 2 based engine**
4. Go to **Settings** > **Resources** > **WSL Integration**
5. Enable integration with your Ubuntu distribution
6. Click **Apply & Restart**

### Step 4 — Open WSL terminal

You can access WSL in several ways:
- Open **Windows Terminal** and select the Ubuntu tab
- Search for **Ubuntu** in the Start menu
- Type `wsl` in PowerShell or Command Prompt

> **All commands below should be run inside WSL (Ubuntu terminal), NOT in PowerShell or CMD.**

---

## 1. First Time Clone

Open your **WSL terminal (Ubuntu)** and run:

```bash
# 1. Navigate to your projects folder (inside WSL filesystem for best performance)
mkdir -p ~/projects
cd ~/projects

# 2. Clone the repository
git clone <repository-url>
cd laravelbengkel

# 3. Copy environment file
cp .env.example .env

# 4. Install Composer dependencies (using Docker — no local PHP needed)
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs

# 5. Start Docker containers
./vendor/bin/sail up -d

# 6. Generate application key
./vendor/bin/sail artisan key:generate

# 7. Run database migrations
./vendor/bin/sail artisan migrate

# 8. Install frontend dependencies
./vendor/bin/sail npm install

# 9. Build frontend assets
./vendor/bin/sail npm run build
```

Open **http://localhost** in your Windows browser — you should see the BengkelPro role selection page.

### Recommended: Add shell alias

Add this to your `~/.bashrc` inside WSL:

```bash
echo "alias sail='./vendor/bin/sail'" >> ~/.bashrc
source ~/.bashrc
```

Now you can use `sail` instead of `./vendor/bin/sail` everywhere.

---

## Important: File System Performance

> **Warning:** Always store your project inside the WSL filesystem (`~/projects/`), NOT on the Windows filesystem (`/mnt/c/...`).
>
> Projects stored on `/mnt/c/` (Windows drives) are **extremely slow** due to cross-filesystem I/O overhead. This affects:
> - Composer install (10x slower)
> - npm install (10x slower)
> - Vite hot reload (delayed)
> - Artisan commands (noticeably slower)

**Correct location:**
```
~/projects/laravelbengkel          # Fast (WSL native filesystem)
```

**Avoid:**
```
/mnt/c/Users/YourName/laravelbengkel   # Slow (Windows filesystem via WSL)
```

### Accessing WSL files from Windows

You can access your WSL files from Windows Explorer:
```
\\wsl$\Ubuntu\home\<your-username>\projects\laravelbengkel
```

Or open the project folder in VS Code / your editor:
```bash
# Inside WSL terminal
code .
```

---

## 2. Development

> All commands below are run inside WSL (Ubuntu terminal).

### Starting dev environment

```bash
# Start containers
sail up -d

# Start Vite dev server (hot reload)
sail npm run dev
```

Open **http://localhost** in your Windows browser. The Vite dev server provides HMR — CSS/JS changes reflect instantly.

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

Connect with TablePlus, DBeaver, HeidiSQL, or any MySQL client from Windows:

| Field | Value |
|-------|-------|
| Host | `127.0.0.1` |
| Port | `3306` |
| Database | `bengkel_pro` |
| Username | `sail` |
| Password | `password` |

### Using VS Code with WSL

For the best experience, use VS Code with the **WSL extension**:

1. Install [VS Code](https://code.visualstudio.com/)
2. Install the [WSL extension](https://marketplace.visualstudio.com/items?itemName=ms-vscode-remote.remote-wsl)
3. From WSL terminal, navigate to your project and run:
   ```bash
   code .
   ```
4. VS Code opens with full WSL integration — terminal, file editing, extensions all run inside WSL

### Stopping development

```bash
# Stop Vite: Ctrl+C in the terminal running npm run dev

# Stop all containers
sail down
```

---

## 3. Production

For production deployment on Windows Server or cloud VMs, we recommend deploying to a **Linux VPS** (Ubuntu). See [SETUP-LINUX.md](SETUP-LINUX.md) Section 3 for the full production deployment guide.

If you must deploy on Windows:
- Use **Docker Desktop** in production mode
- Or use **IIS with PHP** (not recommended for this project)
- Cloud options: **Laravel Forge**, **DigitalOcean App Platform**, **AWS Lightsail**

> **Recommendation:** Deploy to a cheap Indonesian VPS (IDCloudHost, Dewaweb, Niagahoster VPS) running Ubuntu. Prices start from Rp 50,000/month. See [SETUP-LINUX.md](SETUP-LINUX.md) for the full guide.

---

## Troubleshooting

### "Docker daemon is not running"

Make sure **Docker Desktop** is open and running. Check the system tray icon.

### WSL: "Cannot connect to the Docker daemon"

```powershell
# In PowerShell (as Admin):
wsl --shutdown
# Then reopen Docker Desktop and WSL terminal
```

### Port 80 already in use

Common culprits on Windows: **IIS**, **Skype**, **XAMPP**, **Apache**

```bash
# Option 1: Stop the conflicting service
# Open PowerShell as Admin:
# net stop W3SVC          # stops IIS
# net stop Apache2.4      # stops Apache

# Option 2: Change the app port in .env (inside WSL)
# Edit .env and set:
APP_PORT=8080
sail down && sail up -d
# App available at http://localhost:8080
```

### Port 3306 already in use (local MySQL/XAMPP)

```bash
# Edit .env inside WSL:
FORWARD_DB_PORT=33060
sail down && sail up -d
# Connect MySQL client to port 33060
```

### Slow file operations

This almost always means your project is on the Windows filesystem (`/mnt/c/`). Move it to the WSL filesystem:

```bash
# Inside WSL
cp -r /mnt/c/Users/YourName/projects/laravelbengkel ~/projects/laravelbengkel
cd ~/projects/laravelbengkel
```

### "Permission denied" on vendor/ or node_modules/

```bash
sudo chown -R $USER:$USER vendor/ node_modules/ storage/ bootstrap/cache/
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

### WSL memory usage too high

Create or edit `C:\Users\<YourName>\.wslconfig`:

```ini
[wsl2]
memory=4GB
processors=2
swap=2GB
```

Then restart WSL:
```powershell
wsl --shutdown
```

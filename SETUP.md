# Setup Guide — BengkelPro v2.0

Choose the guide for your operating system:

| OS | Guide |
|----|-------|
| **Linux** (Ubuntu, Debian, Fedora, openSUSE, Arch) | [SETUP-LINUX.md](SETUP-LINUX.md) |
| **Windows** (with WSL 2) | [SETUP-WINDOWS.md](SETUP-WINDOWS.md) |

Both guides cover:
1. **First Time Clone** — from `git clone` to running app
2. **Development** — daily workflow, Sail commands, database access
3. **Production** — deploying to a VPS server

## Prerequisites

- **[Docker](https://www.docker.com/products/docker-desktop/)** installed and running
- **[Git](https://git-scm.com/)** installed
- **4GB+ RAM** available for Docker containers

> You do NOT need PHP, Composer, Node.js, or MySQL installed locally. Everything runs inside Docker via Laravel Sail.

## Quick Reference

```bash
# Start containers
./vendor/bin/sail up -d

# Stop containers
./vendor/bin/sail down

# Run migrations
./vendor/bin/sail artisan migrate

# Start Vite dev server
./vendor/bin/sail npm run dev

# Open shell inside container
./vendor/bin/sail shell

# Open MySQL CLI
./vendor/bin/sail mysql
```

## Database Connection (for GUI clients)

| Field | Value |
|-------|-------|
| Host | `127.0.0.1` |
| Port | `3306` |
| Database | `bengkel_pro` |
| Username | `sail` |
| Password | `password` |

# Redis Manager for cPanel

Redis Manager is a lightweight cPanel plugin that gives every hosting account its own self-managed Redis service. Designed for shared hosting environments, it combines per-user isolation with a native cPanel experience so end users can launch or stop Redis with a single click.

---

## Highlights

- **Per-Account Instances** – Each cPanel user runs an isolated `redis-server` with a randomized password, dedicated port, and private data directory under `~/.cpanel/redis`.
- **cPanel-Native Interface** – Built with the Jupiter theme styles. Users get status alerts, connection details, and one-touch controls that mirror the experience of first-party cPanel tools.
- **Zero Manual Configuration** – When a user starts Redis for the first time, the plugin provisions a full `redis.conf` using sensible defaults (LRU eviction, 256 MB cap, 32 databases, etc.) and registers an automatic restart cron job.
- **Safe Shutdown & Logging** – Actions are logged per account, with graceful fallbacks when the POSIX extension is unavailable.

---

## Platform Compatibility

| Component          | Minimum | Tested Versions |
|--------------------|---------|-----------------|
| cPanel & WHM       | 120+    | 124.0.x (Jupiter theme) |
| OS                 | AlmaLinux / Rocky / CloudLinux 8+ | AlmaLinux 8 & 9, CloudLinux 8 & 9 |
| Redis binary       | 6.x+    | Distribution packages via `dnf` |

> **Tip:** When CloudLinux CageFS is enabled, ensure the Redis binary is available inside the cage (see the installation steps below).

---

## Repository Structure

```
redis-plugin-cpanel/
├── plugin/
│   ├── index.live.php      # UI controller rendered inside cPanel
│   ├── RedisManager.php    # Server-side orchestration (start/stop/status)
│   ├── install.sh          # Local deployment helper for root
│   ├── install.json        # cPanel integration metadata
│   └── redis_icon.svg      # Menu icon used by the plugin card
├── README.md               # You are here
└── LICENSE
```

At runtime each cPanel user receives:

```
~/.cpanel/redis/
├── redis.conf
├── redis.pid
├── redis.lock
└── dump.rdb (created when persistence is enabled)
```

---

## Installation

### 1. Prepare the server (root)

```bash
dnf install -y redis git unzip
systemctl enable --now redis
```

Secure the default Redis service (runs on port 6379) by assigning a strong password:

```bash
cp /etc/redis/redis.conf /etc/redis/redis.conf.bak
vi /etc/redis/redis.conf      # set requirepass <your_random_password>
systemctl restart redis
```

> Use your preferred editor (`vi`, `nano`, or the cPanel Terminal) to uncomment `requirepass` and replace it with a secret string. Restarting the service applies the new credential immediately.

If you run CloudLinux with CageFS:

```bash
cagefsctl --addrpm redis
cagefsctl --force-update
```

### 2. Deploy the plugin (root)

```bash
cd /usr/local/src
git clone https://github.com/candraoctavianr/redis-cpanel-plugin.git
cd redis-cpanel-plugin
sudo sh plugin/install.sh
```

The installer copies the repository contents into `/usr/local/cpanel/base/frontend/jupiter/redis_plugin`, registers the plugin with `install_plugin`, and fixes permissions.

### 3. Verify in WHM / cPanel

1. Log into a cPanel account.
2. In the **Software** section, open **Redis Manager**.
3. Press **Start Redis** and wait for the status to turn green.

The first launch may take a few seconds while the configuration and data directory are created.

---

## What the Plugin Configures

Each user’s `redis.conf` is generated from this template (key directives shown):

```
bind 127.0.0.1
protected-mode yes
port <random_free_port>
requirepass <random_hex_secret>
dir /home/<cpuser>/.cpanel/redis/
pidfile /home/<cpuser>/.cpanel/redis/redis.pid
maxmemory 256mb
maxmemory-policy allkeys-lfu
databases 32
... (see RedisManager.php for the complete list)
```

The plugin also writes a user cron entry that restarts Redis with `flock` protection if the daemon stops or the server reboots.

---

## Using Redis Manager

| Action | Result |
|--------|--------|
| **Start Redis** | Generates configuration (if absent), launches `redis-server`, and schedules the auto-restart cron job. |
| **Stop Redis** | Gracefully terminates the per-user process, removes the cron entry, and clears the PID file. |
| **Status panel** | Displays port, password, max memory, database count, and eviction policy. Contextual alerts guide the user when Redis is stopped. |

Connection details are scoped to the cPanel account; use them directly in application `.env` files or cache configurations.

---

## Uninstall

```bash
/usr/local/cpanel/scripts/uninstall_plugin /usr/local/cpanel/base/frontend/jupiter/redis_plugin --theme jupiter
rm -rf /usr/local/cpanel/base/frontend/jupiter/redis_plugin
```

Optionally remove `~/.cpanel/redis` directories from user accounts if you want to reclaim storage after uninstalling.

---

## Troubleshooting

- **Redis fails to start** – Check `/home/<user>/.cpanel/redis/log/<user>.log` for stderr output. Ensure `redis-server` exists in the user’s PATH (CageFS users need the package exposed).
- **Port conflicts** – The plugin selects a random free port each time it creates a configuration. If a port later becomes occupied, delete `redis.conf` to regenerate it or adjust the `port` directive manually.
- **Insufficient memory** – Edit `~/.cpanel/redis/redis.conf` and adjust `maxmemory`, then restart Redis via the UI.
- **Cron not firing** – Confirm `/usr/local/cpanel/scripts/install_plugin` succeeded and inspect the user’s cron list under _cPanel › Advanced › Cron Jobs_.

---

## Contributing

Contributions are welcome! Open an issue to discuss new ideas or submit a pull request with:

1. A clear description of the change.
2. Tests or manual validation notes if relevant.
3. Updates to documentation when functionality changes.

---

## License & Support

Licensed under the Apache License, Version 2.0. See `LICENSE` for details.

Need help? Open an issue on the GitHub repository. Please include cPanel, OS, and Redis versions along with any relevant logs to speed up triage.

> Deploy thoughtfully. Always validate in staging before rolling Redis Manager into production environments.

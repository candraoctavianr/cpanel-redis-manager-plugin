#!/usr/bin/env bash
# Installs, updates or removes Redis Manager for cPanel.
#   ./install.sh                asks whether to turn off the shared Redis on port 6379
#   ./install.sh --mask         turns it off without asking
#   ./install.sh --keep-shared  leaves it alone without asking
#   ./install.sh --update       no questions (used by the updater)
#   ./install.sh --uninstall    removes the plugin, and leaves the Redis of your users running
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

CP=/usr/local/cpanel
THEME=$CP/base/frontend/jupiter
HOME_DIR=/usr/local/redis-manager-plugin
CONFIG=/etc/redis-manager-plugin.conf
COMMAND=/usr/local/sbin/redis-manager-plugin
CRON=/etc/cron.d/redis-manager-plugin
stop() { echo "Error: $*" >&2; exit 1; }

mode=ask
case "${1:-}" in
    '') ;;
    --mask) mode=mask ;;
    --keep-shared|--update) mode=keep ;;
    --uninstall) mode=remove ;;
    -h|--help) sed -n '2,7s/^# \{0,1\}//p' "$0"; exit 0 ;;
    *) stop "unknown option $1" ;;
esac

[ "$(id -u)" = 0 ] || stop "run this as root"
[ -x "$CP/scripts/install_plugin" ] || stop "cPanel was not found on this server"
[ -d "$THEME" ] || stop "the Jupiter theme was not found"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
tar -czf "$work/plugin.tar.gz" -C src/plugin install.json redis_icon.svg

if [ "$mode" = remove ]; then
    "$CP/scripts/uninstall_plugin" --theme jupiter "$work/plugin.tar.gz" > /dev/null 2>&1 || echo "cPanel had no such plugin registered"
    # cPanel can leave these two behind, and the menu would still show the icon.
    rm -f "$THEME/dynamicui/dynamicui_redis.conf"
    ! cmp -s "$THEME/assets/application_icons/redis.svg" src/plugin/redis_icon.svg || rm -f "$THEME/assets/application_icons/redis.svg"
    rm -f "$CRON" "$CONFIG" "$COMMAND" /var/log/redis-manager-plugin.log
    rm -rf /usr/local/cpanel/base/frontend/jupiter/redis /usr/local/cpanel/base/frontend/jupiter/redis_plugin
    cd /
    rm -rf /usr/local/redis-manager-plugin
    echo "Redis Manager was removed."
    echo "Redis that your users started keeps running, because their websites use it. See Remove in the README to stop it too."
    exit 0
fi

# Look at everything before touching the server.
"$CP/3rdparty/bin/php" -l src/jupiter/index.live.php >/dev/null || stop "the page has a syntax error"
"$CP/3rdparty/bin/php" -l src/jupiter/RedisService.php >/dev/null || stop "the page has a syntax error"
bash -n src/redis-manager-plugin
if [ -z "$(ls /usr/bin/redis-server /usr/local/bin/redis-server /usr/bin/valkey-server /usr/local/bin/valkey-server /opt/cpanel/ea-redis*/root/usr/bin/redis-server 2>/dev/null || true)" ]; then
    echo "Redis is not installed. Install it first, then run this again:" >&2
    echo "  dnf install redis      (or: dnf install valkey)" >&2
    exit 1
fi

echo "Installing Redis Manager for cPanel $(head -1 VERSION)"
install -d -m 0755 "$THEME/redis"
install -m 0644 src/jupiter/index.live.php src/jupiter/RedisService.php src/jupiter/instrument-sans.woff2 "$THEME/redis/"
rm -f "$THEME/redis/install.json" "$THEME/redis/redis_icon.svg"
rm -rf /usr/local/cpanel/base/frontend/jupiter/redis_plugin
"$CP/scripts/install_plugin" --theme jupiter "$work/plugin.tar.gz" > "$work/log" 2>&1 || { cat "$work/log" >&2; stop "cPanel did not accept the plugin"; }

# A copy stays here, to repair the files after a cPanel update and to uninstall.
if [ "$(pwd -P)" != "$HOME_DIR" ]; then
    install -d -m 0755 "$HOME_DIR"
    cp -R install.sh VERSION src "$HOME_DIR/"
fi
install -m 0755 src/redis-manager-plugin "$COMMAND"

# Every user may read this one. It holds no secrets.
[ -f "$CONFIG" ] || printf 'default_memory=128\nmax_memory=512\ndatabases=16\nauto_update=on\n' > "$CONFIG"
chown root:root "$CONFIG"
chmod 0644 "$CONFIG"

# Every server asks at its own time of day.
if [ ! -f "$CRON" ]; then
    printf '# Redis Manager for cPanel: daily check for a stable release\nPATH=/usr/sbin:/usr/bin:/sbin:/bin\n%d %d * * * root %s update --cron >> /var/log/redis-manager-plugin.log 2>&1\n' \
        "$((RANDOM % 60))" "$((RANDOM % 24))" "$COMMAND" > "$CRON"
    chmod 0644 "$CRON"
fi

if [ "$mode" = mask ]; then "$COMMAND" mask
elif [ "$mode" = ask ] && "$COMMAND" status | grep -q 'not masked' && { : < /dev/tty; } 2>/dev/null; then
    echo
    echo "This server has a shared Redis service on port 6379. Every user on the server can reach that port."
    echo "Each user gets a private Redis from this plugin, so it is best turned off, unless something of yours uses it."
    read -rp "Turn the shared Redis off? [y/N]: " answer < /dev/tty || answer=n
    case "$answer" in [Yy]*) "$COMMAND" mask ;; *) echo "It stays on. Turn it off later with: redis-manager-plugin mask" ;; esac
fi

echo
"$COMMAND" status
echo
echo "Done. Your users find Redis Manager under Software in cPanel."
echo "Settings: redis-manager-plugin help"

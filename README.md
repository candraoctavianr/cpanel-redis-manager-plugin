# Redis Manager for cPanel

Every cPanel account gets a Redis of its own. Your customers open **Redis Manager** in cPanel, press Start and copy the details into WordPress, Laravel or their own code. Each Redis runs as that user, on a private socket that nobody else on the server can open.

## What you need

- cPanel & WHM with the Jupiter theme. Tested on version 140 with AlmaLinux 10
- Root access over SSH
- **Redis or Valkey, installed on the server first.** The plugin starts it for your users but does not install it
- The cron feature for your users, which starts Redis again after a reboot
- Outgoing HTTPS to `github.com` for updates

## Install

First install Redis itself:

```bash
dnf install -y redis        # or: dnf install -y valkey
```

Do not start or enable that service. The plugin only needs the program. Then:

```bash
curl -fsSL https://github.com/candraoctavianr/cpanel-redis-manager-plugin/releases/latest/download/cpanel-redis-manager-plugin.tar.gz | tar -xz
cd cpanel-redis-manager-plugin
bash install.sh
```

Redis Manager then stands under **Software** in cPanel. To offer it in some packages only, use WHM, Feature Manager.

Websites also need the `redis` extension for PHP. Install it for each PHP version in WHM, EasyApache 4.

## Turn off the shared Redis on port 6379

A normal Redis service listens on port 6379 for the whole server, and often has no password. Every user on the server can then read and empty the cache of the others. With this plugin nobody needs that service, so turn it off and mask it, so that nothing starts it again:

```bash
redis-manager-plugin mask
```

This is the same as `systemctl disable --now redis` followed by `systemctl mask redis`, also for Valkey. The installer asks about it when the service is not masked yet. First check that none of your own software uses port 6379.

## Socket or port

| | Socket | Port with a password |
| --- | --- | --- |
| Default | Yes | No |
| Who can reach it | Only the account itself, by file permissions | Every user on the server, who then needs the password |
| Network | Nothing listens | `127.0.0.1` on a random free port |
| Use it for | WordPress, Laravel, PHP and most clients | Apps that cannot use a socket |

The socket is `~/.cpanel/redis/redis.sock`. Users can switch in cPanel. Switching restarts Redis and empties the cache.

## Settings for the server

As root:

```bash
redis-manager-plugin status
redis-manager-plugin memory 512        # most memory a user can choose, in MB
redis-manager-plugin memory 512 64     # and what new users start with
redis-manager-plugin mask
```

Each Redis that runs can use its full limit, so keep the number of users in mind. A user who edits `redis.conf` by hand can go past the limit. Use CloudLinux LVE or cgroups when you need a hard one.

It is a cache: nothing is written to disk, and when the memory is full the least used items go first. A restart empties it.

## Updates

Once a day the server looks for a new stable release here. Pre-releases are left out. The download is compared with its checksum, and when an update fails the version before it is put back. Redis of your users keeps running.

```bash
redis-manager-plugin update --check     # only look
redis-manager-plugin update             # update now
redis-manager-plugin auto-update off    # update by hand from now on
```

The log is `/var/log/redis-manager-plugin.log`. An update runs as root, as every cPanel plugin does. Switch automatic updates off if you want to read each release first.

### From version 1

Run the installer over it. A Redis that already runs keeps its port and password, so websites keep working. Users can move to the socket when it suits them.

## Remove

```bash
redis-manager-plugin uninstall
```

or `bash install.sh --uninstall` from the package. This removes the page and the settings. Redis that your users started keeps running, because their websites use it. To stop those too:

```bash
for c in /home/*/.cpanel/redis/redis.conf; do
    u=$(stat -c %U "$c")
    crontab -u "$u" -l | grep -v '/.cpanel/redis/redis.lock' | crontab -u "$u" -
    pkill -u "$u" -F "${c%.conf}.pid"
done
```

## Where things are

| Path | What |
| --- | --- |
| `/usr/local/cpanel/base/frontend/jupiter/redis/` | The page in cPanel. It runs as the user, never as root |
| `~/.cpanel/redis/` | Settings, socket and log of one user |
| `/etc/redis-manager-plugin.conf` | Memory limits and update setting |
| `/etc/cron.d/redis-manager-plugin` | The daily check |
| `/usr/local/redis-manager-plugin/` | A copy for repairs after a cPanel update |

## Problems

- **"Redis is not installed on this server"**: install Redis or Valkey first. With CageFS, also make the program available inside the cage: `cagefsctl --addrpm redis && cagefsctl --force-update`.
- **"Redis did not start"**: look in `~/.cpanel/redis/redis.log`. A full disk quota is the usual cause.
- **A website cannot connect**: check that its PHP version has the `redis` extension, and that the website runs as the same cPanel user.
- **The page is missing in cPanel**: turn the feature on in WHM, Feature Manager, or run `redis-manager-plugin update`, which also puts missing files back.

Found something else? [Open an issue](https://github.com/candraoctavianr/cpanel-redis-manager-plugin/issues). Never post a password. Report a security problem privately at [candraoctavianr.com](https://candraoctavianr.com).

## License

[Apache License 2.0](LICENSE). The font Instrument Sans has its own license, the [SIL Open Font License](licenses/InstrumentSans-OFL.txt). Redis is a trademark of Redis Ltd. cPanel and WHM are trademarks of WebPros International. This plugin is not made or endorsed by them.

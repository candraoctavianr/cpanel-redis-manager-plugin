# Changelog

## 2.1.0 (26 December 2026)

- Improve the page layout
- Use the full width of cPanel

## 2.0.0 (26 December 2026)

- Redis listens on a private socket by default. A port with a password is still there for apps that need it. Redis that was already running keeps its port and password.
- Settings and password are readable by the account only.
- New page: status, memory in use, saved items, examples for WordPress, Laravel, PHP and the terminal, and a button to empty the cache.
- Users choose their memory limit, up to a maximum that the server owner sets.
- One line in cron starts Redis again after a crash or reboot. Older versions could leave several.
- Works with Redis and Valkey.
- One script installs, updates and removes the plugin. Updates come from the stable releases, once a day.

## 1.0.0

- First version.

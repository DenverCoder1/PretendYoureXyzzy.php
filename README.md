# Pretend You're Xyzzy — PHP

An in-memory, single-process multiplayer CAH-compatible game server with a native WebSocket protocol, PHP-FPM HTTP endpoints, JavaScript client, and MySQL card storage.

This is effectively a PHP port of ajanata's [Pretend You're Xyzzy](https://github.com/ajanata/PretendYoureXyzzy) with more modern styling, internationalization support, and a native WebSocket protocol for real-time gameplay.

<img width="1399" height="892" alt="image" src="https://github.com/user-attachments/assets/d5b4ba06-55d1-4877-ae7b-32aa696fa5cc" />

<img width="1426" height="889" alt="image" src="https://github.com/user-attachments/assets/8c6b88ef-71fe-40e1-acb3-662e769e56ee" />

## Requirements

- PHP 8.4 minimum with curl, mbstring, pcntl, PDO MySQL, and posix
- Composer
- MySQL 8.4
- Apache 2.4 for production

## Local development

```bash
composer install
cp .env.example .env.local
cp .env.admin.example .env.admin
# Edit database credentials, set APP_ENV=development, APP_URL=http://localhost:8000,
# WS_URL=ws://localhost:8080/ws, and generate APP_SECRET and ADMIN_PASSWORD.
php bin/migrate.php
php bin/import-deck.php /path/to/deck.json --base
php bin/server.php start
php -S localhost:8000 -t public public/router.php
```

Run tests with:

```bash
vendor/bin/phpunit
```

The daemon intentionally owns all live state in one process. Restarting it ends every session and game. See [the production deployment guide](docs/DEPLOYMENT.md).

Hosts can add card sets by code in the game lobby. A matching built-in set is used first; if none exists, the server looks up an alphanumeric code on crcast. crcast lookups require custom decks to be enabled and both crcast API URLs to match `ALLOWED_DECK_URLS`. Built-in codes must be unambiguous; resolve duplicate codes in the database before using them here.

To run the formatter, install prettier, @prettier/plugin-php with npm or yarn, and then use the command below.

```bash
npm run format
```

## Security boundary

Only `public/` is web-accessible. Apache proxies `/ws` to the loopback-only Workerman daemon, PHP-FPM serves the HTTP APIs, and the application database account is read-only. Secrets and administrative credentials stay outside `public/`.

## License

See [LICENSE](LICENSE).

# Pretend You're Xyzzy — PHP

An in-memory, single-process multiplayer CAH-compatible game server with a native WebSocket protocol, PHP-FPM HTTP endpoints, JavaScript client, and MySQL card storage.

This is effectively a PHP port of ajanata's [Pretend You're Xyzzy](https://github.com/ajanata/PretendYoureXyzzy) with more modern styling, internationalization support, and a native WebSocket protocol for real-time gameplay.

<img width="1327" height="862" alt="image" src="https://github.com/user-attachments/assets/99275312-f1fe-4ca4-9abf-2d13a21c393b" />

<img width="1373" height="881" alt="image" src="https://github.com/user-attachments/assets/52fa4cbe-9403-42a4-a244-a074bd172653" />

## Notable features

- Support for CrCast and ManyDecks custom deck lookups
- Support for adding decks with custom JSON payloads
- Core decks can be imported into the database using the provided import script
- Preset decks URLs can be configured in the environment to be fetched when requested
- Option to allow players to join during the game
- Clear instructions for players at all stages of the game
- Added internationalization support for multiple languages
- Added emoji reaction buttons in the chat (replaces /me emotes)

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

Hosts can add internal card sets from a dropdown in the game lobby. Custom deck forms provide separate CrCast and ManyDecks code tabs to avoid collisions. These lookups require custom decks to be enabled and the corresponding API URLs to match `ALLOWED_DECK_URLS`. CrCast uses separate metadata and card URLs; ManyDecks uses `https://decks.rereadgames.com/api/decks/{code}`.

To run the formatter, install prettier, @prettier/plugin-php with npm or yarn, and then use the command below.

```bash
npm run format
```

## Security boundary

Only `public/` is web-accessible. Apache proxies `/ws` to the loopback-only Workerman daemon, PHP-FPM serves the HTTP APIs, and the application database account is read-only. Secrets and administrative credentials stay outside `public/`.

## License

See [LICENSE](LICENSE).

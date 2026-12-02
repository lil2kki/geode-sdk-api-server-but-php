# geode-sdk-api-server-but-php
> the huge ai slop thingy

A PHP-based Geode SDK API server and mod index.

## Features

- Mod catalog and search
- Mod pages and version management
- Geode and Geometry Dash compatibility filtering
- GitHub OAuth authentication
- Developer profiles
- Comments, reactions and votes
- Notifications and private messaging
- Admin panel
- Markdown rendering with Geode-specific extensions
- JSON API under `/v1`
- File-based data storage

## Requirements

- PHP 8.0+
- PHP ZipArchive extension
- PHP OpenSSL extension
- Writable `data/` directory
- GitHub OAuth application
- Parsedown PHP library
- HTTPS-enabled web server

## Project Structure

- `index.php` — application entry point and request dispatcher
- `_config.php` — private configuration
- `Parsedown.php` — Markdown parser
- `data/` — application datasets and cache
- `app/` — application modules

### Application Modules

- `Auth/` — authentication and GitHub OAuth
- `Api/` — JSON API endpoints
- `Domain/` — mod metadata and compatibility logic
- `Files/` — Geode package inspection
- `Storage/` — file-based datasets
- `Support/` — HTTP, security, Markdown and utility functions
- `Upstream/` — external API integration
- `Views/` — website pages and layouts

## Configuration

Create `_config.php` in the project root.

Required configuration:

- `SITE_DESCRIPTION`
- `ICON_URL`
- `CLIENT_ID`
- `CLIENT_SECRET`
- `$ADMIN_USERS`

Optional configuration:

- `SITE_URL`
- `CALLBACK_URL`
- `UPSTREAM_URL`

Keep `_config.php` private. Never publish OAuth credentials or API tokens.

## API

The API is available under `/v1`.

Main endpoints:

- `/v1/mods`
- `/v1/mods/{modid}`
- `/v1/mods/{modid}/versions`
- `/v1/developers`
- `/v1/users/{username}`
- `/v1/me`
- `/v1/notifications`
- `/v1/messages`
- `/v1/tags`
- `/v1/stats`
- `/v1/loader/versions`
- `/health`

Most endpoints return JSON using the following structure:

{
    "error": null,
    "payload": {}
}

## GD Compatibility

The API supports filtering mods by Geometry Dash version.

Example:

`/v1/mods?gd=2.2091`

When a GD version is specified, only the newest compatible mod version is returned.

Mods without a compatible release are excluded.

Without the `gd` parameter, the full version list remains available.

## Markdown

The Markdown renderer supports:

- Standard Markdown
- Tables
- Geode color tags
- Underlined text
- Sprite-frame image syntax
- Sanitized HTML elements

Unsafe HTML, JavaScript and dangerous URL schemes are blocked.

## Data Storage

Application data is stored in PHP dataset files under `data/`.

The application uses file locks and atomic writes to reduce corruption and concurrent-write issues.

Back up the entire `data/` directory before updating the application.

## Deployment

1. Upload `index.php` and the complete `app/` directory.
2. Keep `_config.php` and `Parsedown.php` in the root.
3. Ensure `data/` exists and is writable.
4. Configure your web server to route application requests to `index.php`.
5. Protect private files and directories from direct HTTP access.
6. Configure GitHub OAuth with the correct callback URL.
7. Check `/health` after deployment.

## Security

- Session-based authentication
- Bearer API tokens
- CSRF protection
- Rate limiting
- Restricted remote HTTP requests
- Atomic dataset writes
- Security response headers

Server-level access restrictions are still required for private files.

## License

No license specified.
# [DocKeeper](https://dockeeper.site.je): File Storage Management Service

A small PHP 8.2+ / MySQL service that stores uploaded files on disk and their
metadata in MySQL. Metadata endpoints require a shared `secret_key`; the
browser-facing file route uses a signed per-file `access_url` returned by
`/v1/fetch`.

## Layout

```
index.php                    Landing page (http://localhost/dockeeper/)
assets/css/variables.css     Theme colors, type scale, spacing tokens
assets/css/styles.css        Landing page base styles
assets/css/responsive.css    Mobile/tablet/desktop overrides
assets/js/landing.js         Nav, workflow tabs, privacy drawer, support form
send-email.php               Support form JSON endpoint (mail())
.htaccess                    Denies direct access to private dirs/files
config/app.php               Server-side secret, storage root, limits, DB config
database/schema.sql          MySQL table for file metadata
public/index.php             API front controller (auth/token -> route -> controller)
src/Config/                  Config + lazy PDO connection
src/Exception/               HTTP-aware custom exceptions
src/Security/                Authenticator, path resolver, file validator
src/Storage/                 Upload DTOs + filesystem access
src/Repository/              MySQL metadata repository + record DTO
src/Controller/              /v1/store, /v1/fetch, /v1/file and /ping handlers
src/Http/                    Request, Response, FileResponse, Router, ErrorHandler
src/Support/                 Logger, signed download tokens, support form tokens
```

## Setup

1. Install PHP 8.2+ with `pdo_mysql`, `fileinfo`, and `json` extensions. Set
   `upload_max_filesize=2M` and `post_max_size=8M` in `php.ini` so a full
   2 MB upload is not rejected by PHP itself.
2. Create the database: `mysql -u root -p < database/schema.sql`
3. Set environment variables (or edit `config/app.php`):

   | Variable | Default | Purpose |
   | --- | --- | --- |
   | `DOCKEEPER_API_SECRET` | `change-this-to-a-strong-secret-key` | Shared secret |
   | `DOCKEEPER_ROOT_DIR` | `<project_root>/files` | Storage root (never client-controlled) |
   | `DOCKEEPER_DB_HOST` | `127.0.0.1` | MySQL host |
   | `DOCKEEPER_DB_PORT` | `3306` | MySQL port |
   | `DOCKEEPER_DB_NAME` | `dockeeper` | Database name |
   | `DOCKEEPER_DB_USER` | `root` | Database user |
   | `DOCKEEPER_DB_PASS` | empty | Database password |
   | `DOCKEEPER_SUPPORT_FORM_SECRET` | empty | Signs support-form tokens |
   | `DOCKEEPER_SUPPORT_ENDPOINT` | `/dockeeper/public/send-email.php` | Browser fetch target |
   | `DOCKEEPER_SUPPORT_EMAIL` | `support@codexsphere.com` | Support inbox |
   | `DOCKEEPER_SUPPORT_FROM_EMAIL` | `no-reply@localhost` | Outbound `From` address |

   The default root is `files` inside this project, for example
   `C:/wamp64/www/dockeeper/files`. `DOCKEEPER_ROOT_DIR` is only needed when you
   intentionally want a different absolute storage folder.

4. Start the server:

   ```bash
   composer install                    # optional; a fallback autoloader is included
   composer serve                      # php -S localhost:8000 -t public public/index.php
   ```

## Landing page

Visit `http://localhost/dockeeper/` for the DocKeeper landing page. It is plain
CSS and vanilla JavaScript; the REST API remains at
`http://localhost/dockeeper/public/index.php`.

The support form posts JSON to `send-email.php`. Set
`DOCKEEPER_SUPPORT_FORM_SECRET` so `index.php` can embed a short-lived derived
token; the real secret is never sent to the browser. Without it, a
session-bound random token is used for local development. Email delivery uses
PHP `mail()`, so configure SMTP/`sendmail` for real messages. Failed sends are
logged to `logs/dockeeper.log` and return a JSON error without exposing mail
server details.

`.htaccess` denies direct HTTP access to `config/`, `src/`, `database/`,
`logs/`, `files/`, `vendor/`, `composer.json`, `API_DOCS.md`, `README.md`, and
`.env*` while leaving the landing page, assets, support endpoint, and `public/`
reachable.

## API

`/v1/store` and `/v1/fetch` are `POST` and return `application/json`.
`secret_key` is checked first, before routing and before any database call.
Missing keys return
`401 {"status":"error","message":"Unauthorized: secret_key is required."}`,
wrong keys return `401 ... "Unauthorized: invalid secret_key."`.

`/v1/file` is a `GET` route that streams the binary. It accepts either the
signed `token` from `access_url` (best for browsers) or the shared secret as a
`secret_key` query parameter / `Authorization: Bearer <secret>` header.

### Health check

```bash
curl -i http://localhost:8000/ping
```

Returns `200` with the plain-text body `pong`. This endpoint is unauthenticated
and does not connect to MySQL.

### Store a file

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "secret_key=change-this-to-a-strong-secret-key" \
  -F "target_dir=/recipt" \
  -F "file=@/path/to/receipt.pdf"
```

Only `jpg`, `jpeg`, `png`, `gif`, `webp`, `pdf`, `doc`, `docx`, `pptx`, `txt`
and `zip` are accepted (extension **and** detected MIME type). The maximum
size is 2,097,152 bytes. `target_dir` may not contain `..`, backslashes,
colons, URL schemes, or any characters outside `A-Za-z0-9._/-`.

### Fetch a file

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"change-this-to-a-strong-secret-key","target_dir":"/recipt","file_id":12}'
```

`filename` (the `stored_filename` from `/v1/store`) may be used instead of
`file_id`. Results are scoped to `target_dir`. Responses include all metadata
and an `access_url`, but no longer embed the file as `content_base64`:

```json
{
  "status": "success",
  "data": {
    "id": 1,
    "target_dir": "/test",
    "stored_filename": "20261128_161933_a404781fc08f.jpg",
    "original_filename": "admin-dp.jpg",
    "mime_type": "image/jpeg",
    "extension": "jpg",
    "file_size": 26651,
    "created_at": "2026-11-28 16:19:34",
    "access_url": "http://localhost:8000/v1/file?id=1&token=<signed-token>"
  }
}
```

`access_url` is built from the current request scheme, host, and base path. It
becomes `http://localhost/dockeeper/public/v1/file?...` when the app runs in a
subfolder, and `http://localhost:8000/v1/file?...` behind a VirtualHost. An
HTTPS proxy is detected via `X-Forwarded-Proto: https`.

### Stream a file

Open the `access_url` in a browser, or call it directly:

```bash
curl -i "http://localhost:8000/v1/file?id=1&token=<signed-token>"
```

For Postman you can also skip the token and authenticate explicitly:

```bash
curl -i "http://localhost:8000/v1/file?id=1&secret_key=change-this-to-a-strong-secret-key"
# or
curl -i -H "Authorization: Bearer change-this-to-a-strong-secret-key" \
  "http://localhost:8000/v1/file?id=1"
```

| Parameter | Required | Purpose |
| --- | --- | --- |
| `id` | yes | Positive metadata id returned by `/v1/fetch` |
| `token` | one of `token` / secret | Signed token from `access_url` |
| `secret_key` | one of `token` / secret | Shared secret (query parameter) |
| `Authorization: Bearer ...` | one of `token` / secret | Shared secret (header) |
| `download=1` | no | Forces `Content-Disposition: attachment` instead of `inline` |

Responses stream from disk with `Content-Type`, `Content-Length`, and a
sanitized `Content-Disposition`. Internal filesystem paths are never returned.
The resolved path is re-checked with `PathResolver` before opening the file.

### Common errors

| Situation | Status | Message |
| --- | --- | --- |
| Wrong method on a POST route | 405 | `Only POST requests are allowed.` |
| Wrong method on `/v1/file` | 405 | `Only GET requests are allowed.` |
| Unknown endpoint | 404 | `Endpoint not found.` |
| Missing/invalid file token or secret | 401 | `Unauthorized: valid access token or secret_key required.` |
| Unhandled/DB error | 500 | `Internal server error.` |

All validation failures return 422 with the specific message described in the
API specification; unexpected exceptions are logged server-side only.

## Logging

`DocKeeper\Support\Logger` appends timestamped `INFO`, `WARN`, and `ERROR` lines
to `logs/dockeeper.log` (created on first write). The entry point logs each
request, controllers log actions, and `ErrorHandler` logs rejected requests and
exceptions.

Credential-like context keys (`secret_key`, passwords, tokens, `Authorization`,
API keys, cookies, ...) are replaced with `[REDACTED]`. Request bodies, query
strings, signed download tokens, file contents, and raw database driver
messages are never logged.

# [DocKeeper](https://dockeeper.site.je): File Storage Management Service

A small PHP 8.2+ / PostgreSQL service that stores uploaded files on disk and their
metadata in PostgreSQL. Metadata endpoints require a shared `secret_key`; the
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
database/schema.sql          PostgreSQL table, constraints and indexes
public/index.php             API front controller (auth/token -> route -> controller)
src/Config/                  Config + lazy PostgreSQL PDO connection
src/Exception/               HTTP-aware custom exceptions
src/Security/                Authenticator, path resolver, file validator
src/Storage/                 Upload DTOs + filesystem access
src/Repository/              PostgreSQL metadata repository + record DTO
src/Controller/              /v1/store, /v1/fetch, /v1/delete, /v1/file and /ping handlers
src/Http/                    Request, Response, FileResponse, Router, ErrorHandler
src/Support/                 Logger, signed download tokens, support form tokens
```

## Setup

1. Install PHP 8.2+ with `pdo_pgsql`, `fileinfo`, and `json` extensions. On
   Windows, enable `extension=pdo_pgsql` in `php.ini` and **restart Apache/WAMP**
   afterwards; a running web server keeps the old extension list until it is
   restarted, and uploads will fail with a PDO driver error (`500`) before then.
   Set `upload_max_filesize=2M` and `post_max_size=8M` so a full 2 MB upload is
   not rejected by PHP itself.
2. Create the database and apply the schema:

   ```bash
   createdb -h 127.0.0.1 -p 5432 -U postgres -E UTF8 dockeeper
   psql -h 127.0.0.1 -p 5432 -U postgres -d dockeeper -f database/schema.sql
   ```

3. Edit the hardcoded values in `config/app.php`. This file is the single
   source of configuration: no `.env` file and no environment variables are
   used.

   | Config key | Purpose |
   | --- | --- |
   | `api_secret_key` | Shared `secret_key` and access-token signing secret |
   | `root_dir` | Storage root; defaults to `<project_root>/files` |
   | `max_file_size` | Strict 2 MB upload limit in bytes |
   | `allowed_types` | Allowed extensions and their detected MIME types |
   | `database.connection` | PDO driver; only `pgsql` is supported |
   | `database.host` | PostgreSQL host |
   | `database.port` | PostgreSQL port |
   | `database.dbname` | Database name |
   | `database.username` | Database user |
   | `database.password` | Database password |
   | `database.sslmode` | PostgreSQL SSL mode |
   | `support.form_secret` | Signs support-form tokens |
   | `support.endpoint` | Browser fetch target for the support form |
   | `support.to_email` | Support inbox |
   | `support.from_email` | Outbound `From` address |

   The default root is `files` inside this project, for example
   `C:/wamp64/www/dockeeper/files`. Change `root_dir` in `config/app.php` if you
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

The support form posts JSON to `send-email.php`. Set `support.form_secret` in
`config/app.php` so `index.php` can embed a short-lived derived token; the real
secret is never sent to the browser. Without it, a
session-bound random token is used for local development. Email delivery uses
PHP `mail()`, so configure SMTP/`sendmail` for real messages. Failed sends are
logged to `logs/dockeeper.log` and return a JSON error without exposing mail
server details.

`.htaccess` denies direct HTTP access to `config/`, `src/`, `database/`,
`logs/`, `files/`, `vendor/`, `composer.json`, `API_DOCS.md`, and `README.md`
while leaving the landing page, assets, support endpoint, and `public/`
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
and does not connect to PostgreSQL.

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

`/v1/store` also returns a `file_url` and saves it in PostgreSQL. For a request
to `http://localhost/dockeeper-git/DocKeeper/public/v1/store`, the API takes the
base URL before `/public` (`http://localhost/dockeeper-git/DocKeeper`) and builds:

```text
http://localhost/dockeeper-git/DocKeeper/files/<target_dir>/<stored_filename>
```

`/v1/fetch` rebuilds the same URL from its own request URL, so it follows the
host and subfolder the client is actually using.

### Fetch a file

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"change-this-to-a-strong-secret-key","target_dir":"/recipt","file_id":12}'
```

`filename` (the `stored_filename` from `/v1/store`) may be used instead of
`file_id`. Results are scoped to `target_dir`. Responses include all metadata,
the directly servable `file_url`, the stored absolute `file_path`, and an
`access_url`, but no longer embed the file as `content_base64`:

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
    "file_url": "http://localhost/dockeeper-git/DocKeeper/files/test/20261128_161933_a404781fc08f.jpg",
    "file_path": "C:/wamp64/www/dockeeper-git/DocKeeper/files/test/20261128_161933_a404781fc08f.jpg",
    "access_url": "http://localhost:8000/v1/file?id=1&token=<signed-token>"
  }
}
```

`access_url` is built from the current request scheme, host, and base path. It
becomes `http://localhost/dockeeper/public/v1/file?...` when the app runs in a
subfolder, and `http://localhost:8000/v1/file?...` behind a VirtualHost. An
HTTPS proxy is detected via `X-Forwarded-Proto: https`.

### Delete a file

```bash
curl -i -X DELETE http://localhost:8000/v1/delete \
  -H "Content-Type: application/json" \
  -d '{
        "secret_key": "change-this-to-a-strong-secret-key",
        "file_url": "https://dockeeper.brajesh.cyou/files/niti/profile/20261129_144433_20c720a81e16.jpeg"
      }'
```

`/v1/delete` checks `secret_key` against `config/app.php` first, parses the URL
into a safe `/files/<dir>/<filename>` path, and deletes both the disk file and
the PostgreSQL row. Unknown URLs return `200` with `"deleted": false` so the
call is safely repeatable.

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

## Migrating existing MySQL data

No code changes are needed in the controllers for data migration, but the
metadata rows must be moved manually:

1. Stop writes to the old service and make a MySQL backup.
2. Export `stored_files` to CSV with columns in this order:
   `id, stored_filename, original_filename, target_dir, full_path, file_url,
   mime_type, extension, file_size, created_at`. Use `YYYY-MM-DD HH:MI:SS` for
   `created_at`; the PostgreSQL column is `TIMESTAMP` (no timezone conversion).
   For rows without a saved URL, apply
   `database/migrations/001_add_file_url.sql` after import to backfill it.
3. Apply `database/schema.sql` to the new PostgreSQL database, then import:

   ```bash
   psql -h 127.0.0.1 -U postgres -d dockeeper -c "\copy stored_files (id, stored_filename, original_filename, target_dir, full_path, file_url, mime_type, extension, file_size, created_at) FROM 'stored_files.csv' WITH (FORMAT csv, HEADER false)"
   ```

4. Advance the identity sequence after importing explicit ids:

   ```sql
   SELECT setval(
       pg_get_serial_sequence('stored_files', 'id'),
       GREATEST(COALESCE((SELECT MAX(id) FROM stored_files), 1), 1),
       EXISTS (SELECT 1 FROM stored_files)
   );
   ```

5. If the storage root changed, move the binaries and update `full_path` (and
   `target_dir` where needed) so every path resolves inside the configured
   `root_dir`. Old rows pointing outside the root will return a generic `500`
   when fetched.
6. Verify with `/v1/fetch` and `/v1/file` before re-enabling writes.

The identity is `GENERATED BY DEFAULT AS IDENTITY`, so imported ids are kept.
There are no MySQL-specific SQLSTATE checks in the PHP code; all database
failures still resolve to the same generic `500` response. The prebuilt
`dockeeper.zip` is not regenerated by this migration; rebuild it before
redistributing.

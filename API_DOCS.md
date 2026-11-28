# DocKeeper API Documentation

**DocKeeper** is a CodexSphere product: a small PHP 8.2+ / MySQL microservice that accepts file uploads, stores the binary on disk, and keeps searchable metadata in MySQL.

This document describes the API as implemented in this repository: `public/index.php`, the controllers under `src/Controller/`, request/response handling under `src/Http/`, validation and path resolution under `src/Security/`, filesystem access under `src/Storage/`, metadata persistence under `src/Repository/`, and the schema in `database/schema.sql`.

---

## Table of contents

- [1. Overview & Architecture](#1-overview--architecture)
- [2. Authentication & Common Conventions](#2-authentication--common-conventions)
- [3. All API Endpoints](#3-all-api-endpoints)
  - [`GET /ping`](#get-ping)
  - [`POST /v1/store`](#post-v1store)
  - [`POST /v1/fetch`](#post-v1fetch)
  - [`GET /v1/file`](#get-v1file)
- [4. Consolidated Error Reference](#4-consolidated-error-reference)
- [5. Deployment & Environment Notes](#5-deployment--environment-notes)

---

## 1. Overview & Architecture

### What DocKeeper does

DocKeeper provides four HTTP endpoints:

| Method | Route | Purpose | Auth |
| --- | --- | --- | --- |
| `GET` | `/ping` | Lightweight health check | None |
| `POST` | `/v1/store` | Validate and store an uploaded file | `secret_key` in body |
| `POST` | `/v1/fetch` | Look up metadata and return a signed file URL | `secret_key` in body |
| `GET` | `/v1/file` | Stream the stored binary | Signed `token`, `secret_key` query, or Bearer secret |

Core capabilities:

- Upload a binary file with `multipart/form-data`.
- Enforce extension and detected-content MIME type rules, plus a 2 MB size limit.
- Generate an opaque server-side filename; never trust the client filename for disk storage.
- Store metadata in MySQL (`stored_files`) and the binary inside the configured local storage root.
- Resolve file access by `file_id` or `stored_filename`, scoped to `target_dir`.
- Return a signed `access_url` instead of embedding file content as base64.
- Stream files with correct `Content-Type`, `Content-Length`, and sanitized `Content-Disposition`.
- Keep path traversal protection on every filesystem operation.
- Log timestamped `INFO`, `WARN`, and `ERROR` events to `logs/dockeeper.log`, with credential redaction.

### Request lifecycle

```text
HTTP request
  -> public/index.php (front controller)
  -> Request::create() (method, path, query, body, upload, scheme/host/base path)
  -> /ping short-circuit OR global secret_key authentication
  -> PathResolver / LocalStorage / Config / lazy PDO wiring
  -> Router (POST routes + GET routes)
  -> Controller
  -> Response / FileResponse -> client
```

Important ordering details from the entry point:

- `/ping` is handled before config, auth, routing, and database access.
- `/v1/file` skips the global `secret_key` check and authenticates itself per file.
- All other paths run `Authenticator::authenticate()` before routing and before any PDO connection is created.
- The PDO connection is lazy, so authentication failures return `401` even when MySQL is unavailable.

### Storage & metadata model

Only metadata is stored in MySQL. The binary stays on disk.

Table: `stored_files` (`database/schema.sql`)

| Column | Type | Purpose |
| --- | --- | --- |
| `id` | `BIGINT UNSIGNED AUTO_INCREMENT` | Primary key; returned as `id` |
| `stored_filename` | `VARCHAR(255)` | Server-generated disk filename |
| `original_filename` | `VARCHAR(255)` | Basename supplied by the client |
| `target_dir` | `VARCHAR(255)` | Normalized directory, e.g. `/invoices/2026` |
| `full_path` | `VARCHAR(1024)` | Absolute path inside the storage root; never exposed by the API |
| `mime_type` | `VARCHAR(127)` | MIME type detected from file content |
| `extension` | `VARCHAR(16)` | Lowercase extension |
| `file_size` | `INT UNSIGNED` | Size in bytes |
| `created_at` | `TIMESTAMP` | `Y-m-d H:i:s` value returned by `/v1/fetch` |

The table has a unique key on `(target_dir, stored_filename)`, so stored filenames must be unique inside a target directory. The server-generated name is `Ymd_His_<12-hex-chars>.<extension>`, making collisions extremely unlikely.

Default storage root:

```text
<project_root>/files
```

For this checkout:

```text
C:/wamp64/www/dockeeper/files
```

`DOCKEEPER_ROOT_DIR` can override it. Relative values such as `files` and the legacy `/files` are treated as project-root-relative on Windows, so uploads do not land at the drive root.

### Base URL / environment notes

The API routes are app-relative. The actual URL depends on how `public/index.php` is exposed.

| Deployment | Document root / script | Base URL example | `access_url` example |
| --- | --- | --- | --- |
| PHP dev server | `public/index.php` | `http://localhost:8000` | `http://localhost:8000/v1/file?id=1&token=...` |
| VirtualHost | `public/` | `http://localhost:8000` | `http://localhost:8000/v1/file?id=1&token=...` |
| Shared hosting subfolder | `public/` inside `/dockeeper/` | `http://example.com/dockeeper/public` | `http://example.com/dockeeper/public/v1/file?id=1&token=...` |
| HTTPS proxy | Any of the above | `https://example.com` | `https://example.com/v1/file?id=1&token=...` |

`Request::create()` strips the subfolder prefix (and, on servers that leave it in `PATH_INFO`, the script filename) from `SCRIPT_NAME` before routing, and `Request::url()` puts the base path back when generating `access_url`. The scheme is taken from the first `X-Forwarded-Proto` value, then `HTTPS`, then defaults to `http`. The host comes from `HTTP_HOST`, then `SERVER_NAME`, then `localhost`.

---

## 2. Authentication & Common Conventions

### Shared secret authentication

For `/v1/store` and `/v1/fetch`, send `secret_key` in the **request body**, not in the query string.

```php
$provided = $request->input('secret_key');
```

The value must be a non-empty string and must match the configured secret using `hash_equals()`.

| Condition | Status | Response message |
| --- | --- | --- |
| `secret_key` missing, `null`, non-string, or empty | `401` | `Unauthorized: secret_key is required.` |
| `secret_key` does not match | `401` | `Unauthorized: invalid secret_key.` |

Example JSON request:

```json
{
  "secret_key": "<shared-secret>",
  "target_dir": "/invoices/2026",
  "file_id": 12
}
```

Example form-data request:

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "secret_key=<shared-secret>" \
  -F "target_dir=/invoices/2026" \
  -F "file=@./receipt.pdf"
```

Important: a query parameter `?secret_key=...` is **not** accepted by the global authenticator. It is accepted only by `GET /v1/file`.

### File-route authentication

`GET /v1/file` is intentionally public at the front-controller level, then requires one of:

1. `token` — the signed token from `/v1/fetch` → `data.access_url`.
2. `secret_key` — the shared secret as a query parameter.
3. `Authorization: Bearer <shared-secret>` — the shared secret as a header.

The token is:

```text
hash_hmac(
  'sha256',
  '<id>|<target_dir>|<stored_filename>',
  '<api_secret_key>'
)
```

It is bound to the database record and the server secret. It has no expiry. It becomes invalid if the secret is rotated or if `target_dir` / `stored_filename` changes in the database. The shared secret itself is never placed in `access_url`.

### Content types and parameter sources

| Content type | How fields are read | Files | Typical endpoint |
| --- | --- | --- | --- |
| `application/json` | `php://input` decoded to an associative array | No | `/v1/fetch` |
| `multipart/form-data` | `$_POST` fields plus `$_FILES['file']` | Yes | `/v1/store` |
| `application/x-www-form-urlencoded` | `$_POST` fields | No | `/v1/fetch` |
| Query string | `$_GET` | No | `/v1/file` |

Notes:

- JSON requests cannot carry binary uploads. `/v1/store` must use `multipart/form-data`.
- Malformed JSON is decoded as an empty body. If `secret_key` is therefore absent, the response is `401`; if a secret is present but other fields are missing, normal `422` validation applies.
- `Request::input()` reads only the parsed body. `Request::query()` reads only the query string.
- `Authorization` is read from `HTTP_AUTHORIZATION`.

### Response envelopes

Successful JSON responses use:

```json
{
  "status": "success",
  "data": {
    "...": "..."
  }
}
```

Errors use:

```json
{
  "status": "error",
  "message": "Human-readable error message."
}
```

There is **no** top-level `error` field in the current implementation.

Non-JSON responses:

| Endpoint | Content-Type | Body |
| --- | --- | --- |
| `GET /ping` | `text/plain; charset=utf-8` | `pong` |
| `GET /v1/file` success | Record MIME type, e.g. `image/png` | Streamed binary |

JSON responses use `application/json; charset=utf-8`.

### Status codes used by this implementation

| Status | Used for |
| --- | --- |
| `200` | All successful endpoints. No endpoint returns `201`. |
| `401` | Missing/invalid `secret_key`; missing/invalid `token` or secret on `/v1/file`. |
| `404` | Unknown endpoint path when the request method is `POST` and global auth has passed. |
| `405` | Wrong HTTP method for a known route, or an unknown path with a non-`POST` method. |
| `422` | All client validation failures, including oversized files and missing records. |
| `500` | Storage, database, configuration, or unexpected server errors. |

`400`, `403`, and `413` are **not** emitted by the current handlers. Oversized files return `422`, and authorization failures return `401`.

Global authentication runs before routing. Therefore, a wrong-method or unknown-path request to a non-`/ping`, non-`/v1/file` route returns `401` unless it also carries a valid `secret_key` in the body. The examples below include that secret so the router-level `404` / `405` responses are visible.

### Logging

`src/Support/Logger.php` appends lines like:

```text
[2026-11-28 16:59:05] INFO File stored {"id":2,"target_dir":"/request_dir",...}
```

to `logs/dockeeper.log`. The entry point logs each request, controllers log actions, and `ErrorHandler` logs rejected requests (`WARN`) and server exceptions (`ERROR`). Credential-like keys and assignments (`secret_key`, passwords, tokens, `Authorization`, API keys, cookies, etc.) are redacted. Request bodies, query strings, signed tokens, file contents, and raw database driver messages are not logged.

---

## 3. All API Endpoints

## `GET /ping`

### Description

Health check. Returns the plain-text body `pong`. It is public, needs no configuration, no authentication, and no database connection.

The handler is short-circuited in `public/index.php` before the router; therefore, the current implementation returns `pong` for any HTTP method sent to `/ping`, although `GET` is the intended usage.

### Request

```http
GET /ping HTTP/1.1
Host: localhost:8000
```

```bash
curl -i http://localhost:8000/ping
```

### Parameters

No headers, query parameters, body fields, or form fields are required.

### Scenarios

#### Success — `200`

```http
HTTP/1.1 200 OK
Content-Type: text/plain; charset=utf-8

pong
```

#### Authentication, validation, not found, server errors

None. `/ping` does not authenticate, validate input, query the database, or touch storage. Logger write failures are suppressed so they cannot break the response.

---

## `POST /v1/store`

### Description

Validates an uploaded file, writes it under `<root_dir>/<target_dir>/`, inserts metadata into MySQL, and returns the generated metadata. The response does **not** include an `access_url`; call `/v1/fetch` to obtain one.

### Request requirements

| Item | Requirement |
| --- | --- |
| Method | `POST` |
| Content-Type | `multipart/form-data` is required for the binary file |
| Global auth | `secret_key` required in the body |
| Database | MySQL connection required after validation and disk write |

Fields:

| Field | Location | Type | Required | Validation |
| --- | --- | --- | --- | --- |
| `secret_key` | Body (`$_POST`) | string | Yes | Must equal configured `DOCKEEPER_API_SECRET` |
| `target_dir` | Body (`$_POST`) | string | Yes | Normalized path rules below |
| `file` | Multipart file | binary | Yes | Size, extension, and detected MIME rules below |

### `target_dir` rules

`PathResolver::normalizeTargetDir()` applies:

- Must be a non-empty string.
- Only `A-Za-z0-9._/-` are allowed.
- Rejects `..`, backslashes, colons, URL schemes, NUL bytes, and `.` / `..` segments.
- Repeated slashes are collapsed; a leading `/` is added if absent.
- Must contain at least one segment.

Examples:

| Input | Normalized value |
| --- | --- |
| `invoices/2026` | `/invoices/2026` |
| `/invoices//2026` | `/invoices/2026` |
| `/test` | `/test` |
| `../etc` | `422 Invalid target_dir: path traversal is not allowed.` |
| `C:/files` | `422 Invalid target_dir: path traversal is not allowed.` |

### File validation rules

| Rule | Value |
| --- | --- |
| Size | `> 0` and `<= 2,097,152` bytes (2 MB), checked against both uploaded and actual on-disk size |
| Extension | Must be in the configured allowlist |
| MIME | Must be detected from file content and match the extension allowlist |
| Client MIME | Ignored; `finfo` / `mime_content_type` is used instead |
| Stored filename | `Ymd_His_<12-hex>.<extension>` |
| Original filename | `basename()` of the client name, stored as metadata |

Allowed extension → detected MIME map from `config/app.php`:

| Extension | Accepted MIME type(s) |
| --- | --- |
| `jpg`, `jpeg` | `image/jpeg` |
| `png` | `image/png` |
| `gif` | `image/gif` |
| `webp` | `image/webp` |
| `pdf` | `application/pdf` |
| `doc` | `application/msword` |
| `docx` | `application/vnd.openxmlformats-officedocument.wordprocessingml.document` |
| `pptx` | `application/vnd.openxmlformats-officedocument.presentationml.presentation` |
| `txt` | `text/plain` |
| `zip` | `application/zip`, `application/x-zip-compressed` |

`config/app.php` also lists `text/plain; charset=utf-8` for `txt`, but `FileValidator` strips parameters after `;`, so the effective detected value is `text/plain`.

PHP itself should allow a 2 MB upload (`upload_max_filesize=2M`, `post_max_size=8M`). If PHP rejects the upload before the app sees it, the request usually fails with a `422` file-field/upload error below.

### Success scenario — `200`

Request:

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "secret_key=<shared-secret>" \
  -F "target_dir=/invoices/2026" \
  -F "file=@./receipt.png"
```

Response:

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8
```

```json
{
  "status": "success",
  "data": {
    "id": 12,
    "target_dir": "/invoices/2026",
    "stored_filename": "20261128_165905_6c502edfb151.png",
    "original_filename": "receipt.png",
    "mime_type": "image/png",
    "extension": "png",
    "file_size": 68
  }
}
```

### Authentication scenarios — `401`

Missing `secret_key`:

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "target_dir=/invoices/2026" \
  -F "file=@./receipt.png"
```

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Unauthorized: secret_key is required."}
```

Invalid `secret_key`:

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "secret_key=wrong-secret" \
  -F "target_dir=/invoices/2026" \
  -F "file=@./receipt.png"
```

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Unauthorized: invalid secret_key."}
```

Authentication runs before validation and before any database call.

### Validation scenarios — `422`

| Trigger | Exact message |
| --- | --- |
| `target_dir` missing or empty | `Field "target_dir" is required.` |
| Unsafe `target_dir` | `Invalid target_dir: path traversal is not allowed.` |
| No `file` part / `UPLOAD_ERR_NO_FILE` | `Form field "file" is required.` |
| Other upload error or unreadable temp file | `File upload failed.` |
| Size `<= 0` or `> 2 MB` | `File size must be greater than 0 and at most 2 MB.` |
| Extension not allowed | `Unsupported file type. Allowed: image, pdf, docx, pptx, word (doc), txt, zip.` |
| Detected MIME does not match extension | `File content MIME type (text/plain) does not match .png extension.` |
| MIME type cannot be detected | `Unable to determine file content type.` |

Example — missing `target_dir`:

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "secret_key=<shared-secret>" \
  -F "file=@./receipt.png"
```

```http
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Field \"target_dir\" is required."}
```

Example — oversized file:

```bash
curl -i -X POST http://localhost:8000/v1/store \
  -F "secret_key=<shared-secret>" \
  -F "target_dir=/invoices/2026" \
  -F "file=@./very-large.zip"
```

```http
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json; charset=utf-8

{"status":"error","message":"File size must be greater than 0 and at most 2 MB."}
```

Note: the application does not return `413` for oversized files.

### Not found / method scenarios

Unknown route with a valid body secret:

```bash
curl -i -X POST http://localhost:8000/v1/unknown \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>"}'
```

```http
HTTP/1.1 404 Not Found
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Endpoint not found."}
```

Wrong method on `/v1/store`, again with a valid body secret so auth passes before routing:

```bash
curl -i -X GET http://localhost:8000/v1/store \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>"}'
```

```http
HTTP/1.1 405 Method Not Allowed
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Only POST requests are allowed."}
```

Without that secret, either request above returns `401` before the router sees it. `/v1/store` has no per-record lookup, so it has no “record not found” scenario.

### Server / storage / database scenarios — `500`

All server-side failures return the same generic envelope; details go only to `logs/dockeeper.log`.

Possible causes:

- `LocalStorage::save()` cannot create `<root_dir>/<target_dir>`.
- `LocalStorage::save()` cannot move the uploaded file into place.
- `PathResolver::assertInsideRoot()` detects a path escaping the storage root.
- MySQL insert fails; the controller attempts to delete the just-written file, then rethrows.
- Configuration is missing or invalid.

Response:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Internal server error."}
```

---

## `POST /v1/fetch`

### Description

Finds one metadata record by `file_id` or `stored_filename`, scoped to `target_dir`, verifies the file still exists inside the storage root, and returns metadata plus a signed `access_url`. It no longer returns `content_base64`.

### Request requirements

| Item | Requirement |
| --- | --- |
| Method | `POST` |
| Content-Type | `application/json` or `application/x-www-form-urlencoded` |
| Global auth | `secret_key` required in the body |
| Upload | None |

Fields:

| Field | Location | Type | Required | Validation |
| --- | --- | --- | --- | --- |
| `secret_key` | Body | string | Yes | Must equal configured shared secret |
| `target_dir` | Body | string | Yes | Same normalization rules as `/v1/store` |
| `file_id` | Body | int or numeric string | One of `file_id` / `filename` | Must be a positive integer; wins when both are supplied |
| `filename` | Body | string | One of `file_id` / `filename` | Must be a valid basename; compared to `stored_filename` |

`filename` must not be empty, contain `..`, contain `/` or `\`, or contain `:`. `FetchController` trims it before sanitizing.

### Success scenario — `200`

Request by `file_id`:

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{
        "secret_key": "<shared-secret>",
        "target_dir": "/invoices/2026",
        "file_id": 12
      }'
```

Request by `filename`:

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -F "secret_key=<shared-secret>" \
  -F "target_dir=/invoices/2026" \
  -F "filename=20261128_165905_6c502edfb151.png"
```

Response:

```http
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8
```

```json
{
  "status": "success",
  "data": {
    "id": 12,
    "target_dir": "/invoices/2026",
    "stored_filename": "20261128_165905_6c502edfb151.png",
    "original_filename": "receipt.png",
    "mime_type": "image/png",
    "extension": "png",
    "file_size": 68,
    "created_at": "2026-11-28 16:59:05",
    "access_url": "http://localhost:8000/v1/file?id=12&token=<signed-token>"
  }
}
```

`access_url` is built from the current request scheme, host, and base path:

```text
<base URL>/v1/file?id=<id>&token=<signed-token>
```

Subfolder example:

```json
{
  "access_url": "http://example.com/dockeeper/public/v1/file?id=12&token=<signed-token>"
}
```

### Authentication scenarios — `401`

Missing `secret_key`:

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{"target_dir":"/invoices/2026","file_id":12}'
```

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Unauthorized: secret_key is required."}
```

Invalid `secret_key`:

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Unauthorized: invalid secret_key."}
```

### Validation scenarios — `422`

| Trigger | Exact message |
| --- | --- |
| `target_dir` missing or empty | `Field "target_dir" is required.` |
| Unsafe `target_dir` | `Invalid target_dir: path traversal is not allowed.` |
| Neither `file_id` nor `filename` supplied | `Provide either file_id or filename.` |
| `file_id` non-numeric, `0`, or negative | `file_id must be a positive integer.` |
| Invalid `filename` | `Invalid filename.` |
| No matching row for `target_dir` + lookup key | `File record not found in database for the given target_dir.` |
| Metadata row exists but file is missing on disk | `File is missing on disk.` |

Example — no lookup key:

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>","target_dir":"/invoices/2026"}'
```

```http
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Provide either file_id or filename."}
```

Example — record not found in this directory:

```bash
curl -i -X POST http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>","target_dir":"/other-dir","file_id":12}'
```

```http
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json; charset=utf-8

{"status":"error","message":"File record not found in database for the given target_dir."}
```

A missing record is `422`, not `404`. `404` is reserved for an unknown route.

### Not found / method scenarios

Unknown route with a valid body secret:

```bash
curl -i -X POST http://localhost:8000/v1/unknown \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>"}'
```

```http
HTTP/1.1 404 Not Found
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Endpoint not found."}
```

Wrong method with a valid body secret:

```bash
curl -i -X GET http://localhost:8000/v1/fetch \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>"}'
```

```http
HTTP/1.1 405 Method Not Allowed
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Only POST requests are allowed."}
```

A non-`POST` unknown path with a valid body secret returns `405` with the same `Only POST requests are allowed.` message.

### Server / storage / database scenarios — `500`

Possible causes:

- MySQL connection or metadata read fails (`RepositoryException`).
- The stored `full_path` escapes the configured storage root (`StorageException`).
- Configuration is missing or invalid.
- Any unexpected exception occurs.

Response:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Internal server error."}
```

Legacy rows that point outside the current root, for example `C:/files/...`, produce this generic `500` after the containment check rejects the path.

---

## `GET /v1/file`

### Description

Looks up the metadata record by `id`, authorizes the request, re-checks that `full_path` is inside the storage root, and streams the binary in 8 KB chunks. Internal filesystem paths are never returned.

This route bypasses the global `secret_key` check in `public/index.php` and performs its own per-file authorization.

### Request parameters

| Parameter | Location | Type | Required | Purpose |
| --- | --- | --- | --- | --- |
| `id` | Query | positive integer | Yes | Metadata id from `/v1/fetch`; code also falls back to a body field if present |
| `token` | Query | hex string | One of `token` / secret | Signed token from `access_url` |
| `secret_key` | Query | string | One of `token` / secret | Shared secret, convenient for Postman |
| `Authorization` | Header | `Bearer <secret>` | One of `token` / secret | Shared secret as a header |
| `download` | Query | boolean-like | No | `1`, `true`, `on`, or `yes` forces `attachment` instead of `inline` |

### Success scenario — `200` with signed token

Use the `access_url` returned by `/v1/fetch`:

```bash
curl -i "http://localhost:8000/v1/file?id=12&token=<signed-token>"
```

```http
GET /v1/file?id=12&token=<signed-token> HTTP/1.1
Host: localhost:8000
```

```http
HTTP/1.1 200 OK
Content-Type: image/png
Content-Length: 68
Content-Disposition: inline; filename="receipt.png"; filename*=UTF-8''receipt.png
X-Content-Type-Options: nosniff
Cache-Control: private, max-age=0

<binary PNG bytes>
```

### Success scenario — `200` with explicit secret

Query parameter:

```bash
curl -i "http://localhost:8000/v1/file?id=12&secret_key=<shared-secret>"
```

Bearer header:

```bash
curl -i -H "Authorization: Bearer <shared-secret>" \
  "http://localhost:8000/v1/file?id=12"
```

### Success scenario — forced download

```bash
curl -i "http://localhost:8000/v1/file?id=12&token=<signed-token>&download=1"
```

```http
HTTP/1.1 200 OK
Content-Type: image/png
Content-Length: 68
Content-Disposition: attachment; filename="receipt.png"; filename*=UTF-8''receipt.png
X-Content-Type-Options: nosniff
Cache-Control: private, max-age=0

<binary PNG bytes>
```

`download` is not part of the token payload, so adding it does not invalidate a signed URL.

### Authentication scenarios — `401`

Missing token and secret:

```bash
curl -i "http://localhost:8000/v1/file?id=12"
```

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Unauthorized: valid access token or secret_key required."}
```

Invalid token or invalid secret produces the same response. The message intentionally does not reveal which credential failed.

### Validation scenarios — `422`

| Trigger | Exact message |
| --- | --- |
| `id` missing, non-numeric, `0`, or negative | `Query parameter "id" must be a positive integer.` |
| No row with that `id` | `File record not found.` |
| Metadata row exists but file is unreadable/missing on disk | `File is missing on disk.` |

Example — invalid `id`:

```bash
curl -i "http://localhost:8000/v1/file?id=abc&token=<signed-token>"
```

```http
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Query parameter \"id\" must be a positive integer."}
```

Example — unknown `id`:

```bash
curl -i "http://localhost:8000/v1/file?id=999999&token=<signed-token>"
```

```http
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json; charset=utf-8

{"status":"error","message":"File record not found."}
```

A missing record is `422`, not `404`.

### Not found / method scenarios

Unknown route with a valid body secret (global auth still applies to paths other than `/ping` and `/v1/file`):

```bash
curl -i -X POST http://localhost:8000/v1/unknown \
  -H "Content-Type: application/json" \
  -d '{"secret_key":"<shared-secret>"}'
```

```http
HTTP/1.1 404 Not Found
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Endpoint not found."}
```

An unknown path with a non-`POST` method returns `405` with `Only POST requests are allowed.` once auth has passed.

Wrong method on `/v1/file` (no global auth for this exact path):

```bash
curl -i -X POST "http://localhost:8000/v1/file?id=12&token=<signed-token>"
```

```http
HTTP/1.1 405 Method Not Allowed
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Only GET requests are allowed."}
```

### Server / storage / database scenarios — `500`

Possible causes:

- MySQL connection or lookup fails.
- The record's `full_path` escapes the configured root.
- Configuration is missing or invalid.
- Any unexpected exception occurs before streaming starts.

Response:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: application/json; charset=utf-8

{"status":"error","message":"Internal server error."}
```

---

## 4. Consolidated Error Reference

| Situation | Status | Exact response message | Applies to |
| --- | ---: | --- | --- |
| Missing `secret_key` | `401` | `Unauthorized: secret_key is required.` | `/v1/store`, `/v1/fetch` |
| Invalid `secret_key` | `401` | `Unauthorized: invalid secret_key.` | `/v1/store`, `/v1/fetch` |
| Missing/invalid file token or secret | `401` | `Unauthorized: valid access token or secret_key required.` | `/v1/file` |
| Unknown endpoint with `POST` and valid body secret | `404` | `Endpoint not found.` | All except `/ping` |
| Unknown endpoint with non-`POST` method and valid body secret | `405` | `Only POST requests are allowed.` | All except `/ping` and `/v1/file` |
| Wrong method on POST route with valid body secret | `405` | `Only POST requests are allowed.` | `/v1/store`, `/v1/fetch` |
| Wrong method on file route | `405` | `Only GET requests are allowed.` | `/v1/file` |
| Wrong method / unknown path without a valid body secret | `401` | `Unauthorized: secret_key is required.` / `Unauthorized: invalid secret_key.` | All except `/ping` and `/v1/file` |
| Missing/unsafe `target_dir` | `422` | `Field "target_dir" is required.` / `Invalid target_dir: path traversal is not allowed.` | `/v1/store`, `/v1/fetch` |
| Missing upload | `422` | `Form field "file" is required.` | `/v1/store` |
| Upload failure | `422` | `File upload failed.` | `/v1/store` |
| Oversized/empty file | `422` | `File size must be greater than 0 and at most 2 MB.` | `/v1/store` |
| Unsupported extension | `422` | `Unsupported file type. Allowed: image, pdf, docx, pptx, word (doc), txt, zip.` | `/v1/store` |
| MIME/extension mismatch | `422` | `File content MIME type (<mime>) does not match .<ext> extension.` | `/v1/store` |
| Undetectable MIME | `422` | `Unable to determine file content type.` | `/v1/store` |
| Missing lookup key | `422` | `Provide either file_id or filename.` | `/v1/fetch` |
| Invalid `file_id` | `422` | `file_id must be a positive integer.` | `/v1/fetch` |
| Invalid `filename` | `422` | `Invalid filename.` | `/v1/fetch` |
| No metadata row for lookup | `422` | `File record not found in database for the given target_dir.` / `File record not found.` | `/v1/fetch`, `/v1/file` |
| File missing on disk | `422` | `File is missing on disk.` | `/v1/fetch`, `/v1/file` |
| Invalid file `id` | `422` | `Query parameter "id" must be a positive integer.` | `/v1/file` |
| Storage/DB/config/unexpected error | `500` | `Internal server error.` | All except `/ping` |

Error envelope for every row above:

```json
{
  "status": "error",
  "message": "<message from table>"
}
```

The `500` message is deliberately generic. Server logs receive the exception class, file basename, line, status, and previous exception class; raw driver messages are not returned to clients.

---

## 5. Deployment & Environment Notes

### Running locally

```bash
composer install                    # optional; fallback autoloader is included
composer serve                      # php -S localhost:8000 -t public public/index.php
```

Then:

```bash
curl -i http://localhost:8000/ping
```

### Configuration

Configuration is loaded from `config/app.php`. Environment variables take precedence.

| Variable | Purpose |
| --- | --- |
| `DOCKEEPER_API_SECRET` | Shared `secret_key`; also used to sign `access_url` tokens |
| `DOCKEEPER_ROOT_DIR` | Absolute storage root override; defaults to `<project_root>/files` |
| `DOCKEEPER_DB_HOST` | MySQL host |
| `DOCKEEPER_DB_PORT` | MySQL port |
| `DOCKEEPER_DB_NAME` | MySQL database name |
| `DOCKEEPER_DB_USER` | MySQL username |
| `DOCKEEPER_DB_PASS` | MySQL password |

Create the schema with:

```bash
mysql -u root -p < database/schema.sql
```

### Shared hosting / subfolder deployment

Point the document root at `public/` if possible. If the app must live in a subfolder, keep `public/index.php` as the front controller and route requests through it. Generated `access_url` values automatically include the `SCRIPT_NAME` base path, for example:

```text
http://example.com/dockeeper/public/v1/file?id=12&token=<signed-token>
```

Behind an HTTPS reverse proxy, forward the original scheme so generated links use `https`:

```http
X-Forwarded-Proto: https
```

### Legacy paths

Older installations may have metadata rows whose `full_path` points outside the current root, such as:

```text
C:/files/request_dir/...
```

Those paths are rejected by `PathResolver::assertInsideRoot()` and produce a generic `500`. Move the files under the configured root and update `stored_files.full_path` if legacy records must remain accessible.

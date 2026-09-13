# Gallery Vault — Technical Documentation

**Version:** 2.7.1  
**Author:** Rexdevai  
**Stack:** PHP 7.4+ · WordPress 6.0+ · jQuery · CSS

---

## Architecture overview

Gallery Vault uses two parallel operation modes:

- **Admin mode** — `manage_options` users create and manage galleries from the WP dashboard
- **Shortcode mode** — public-facing `[gallery_vault]` embed; any visitor can create galleries, controlled by rate limiting and edit tokens

Both modes share the same database layer (`GV_Database`) and chunked upload engine (`GV_Chunked_Upload`). The public gallery view and downloads are handled through WordPress rewrite rules pointing to `/g/{token}`.

No external dependencies. No Composer. No REST API — all server communication goes through `admin-ajax.php`.

---

## Database schema

Two custom tables, created on activation via `dbDelta()`.

### `{prefix}_gv_galleries`

| Column | Type | Description |
|--------|------|-------------|
| `id` | bigint UNSIGNED PK | Auto-increment |
| `title` | varchar(255) | Gallery title |
| `slug` | varchar(300) UNIQUE | URL-safe slug with 7-digit random suffix |
| `share_token` | varchar(16) UNIQUE | 8-char alphanumeric public access token |
| `edit_token` | varchar(32) | 32-char secret for owner operations |
| `folder_path` | varchar(600) | Absolute server path to gallery folder |
| `created_at` | datetime | Creation timestamp |

### `{prefix}_gv_images`

| Column | Type | Description |
|--------|------|-------------|
| `id` | bigint UNSIGNED PK | Auto-increment |
| `gallery_id` | bigint UNSIGNED FK | References `gv_galleries.id` |
| `filename` | varchar(300) | Stored filename (sanitized + random suffix) |
| `original_name` | varchar(300) | Original filename as uploaded |
| `file_size` | bigint UNSIGNED | File size in bytes |
| `mime_type` | varchar(120) | MIME type from upload |
| `uploaded_at` | datetime | Upload timestamp |

No foreign key constraints (WP standard). Cascading deletes are handled manually in `GV_Database::delete_gallery()` and `delete_image()`.

### Migration

`GV_Database::maybe_migrate()` runs on `admin_init` and adds `edit_token` to pre-v2.6.0 installs that lack the column, back-filling existing rows with random tokens.

---

## File map

```
gallery-vault/
├── gallery-vault.php                 Constants, require_once loader, activation/deactivation hooks
├── includes/
│   ├── class-gv-database.php         All DB operations + slug/token generation + rewrite rules
│   ├── class-gv-chunked-upload.php   Chunk storage, assembly, resume, orphan cleanup
│   ├── class-gv-uploader.php         Admin AJAX: create gallery, upload single, chunked upload
│   ├── class-gv-admin.php            Admin menu/pages, asset enqueue, delete AJAX, settings handler
│   ├── class-gv-frontend.php         Intercepts /g/{token} requests and renders gallery view
│   ├── class-gv-download.php         Handles /g/{token}/download/{id} and /g/{token}/download-all
│   ├── class-gv-settings.php         wp_options wrapper for image_max_mb / video_max_mb
│   └── class-gv-shortcode.php        [gallery_vault] shortcode + all public AJAX handlers
├── templates/
│   ├── admin-gallery-list.php
│   ├── admin-gallery-detail.php
│   ├── admin-new-gallery.php
│   ├── admin-settings.php
│   ├── frontend-gallery.php
│   └── shortcode.php
└── assets/
    ├── css/{admin,frontend,shortcode}.css
    └── js/{admin,frontend,shortcode}.js
```

---

## Constants

Defined in `gallery-vault.php`:

| Constant | Value | Description |
|----------|-------|-------------|
| `GV_VERSION` | `'2.7.1'` | Used for asset versioning and migration checks |
| `GV_PLUGIN_DIR` | `plugin_dir_path(__FILE__)` | Absolute path with trailing slash |
| `GV_PLUGIN_URL` | `plugin_dir_url(__FILE__)` | URL with trailing slash |
| `GV_UPLOAD_SUBDIR` | `'gallery'` | Subfolder inside `wp-content/uploads/` |

---

## WordPress options

| Option key | Type | Description |
|------------|------|-------------|
| `gv_version` | string | Set on activation |
| `gv_flushed_version` | string | Tracks last rewrite flush (prevents double-flush) |
| `gv_settings` | array | `{ image_max_mb: int, video_max_mb: int }` |

---

## URL / Rewrite system

Registered in `GV_Database::add_rewrite_rule()`, called from:
- `GV_Database::install()` (activation)
- `GV_Frontend::register_rewrite()` (on `init`)
- `GV_Download::register_rewrite()` (on `init`)
- `GV_Admin::maybe_flush_rules()` (on `admin_init`, only when version changes)

### Rules

| Pattern | Query vars | Handler |
|---------|-----------|---------|
| `^g/([token])/?$` | `gv_token` | `GV_Frontend` |
| `^g/([token])/download/([id])/?$` | `gv_token`, `gv_image_id` | `GV_Download` |
| `^g/([token])/download-all/?$` | `gv_token`, `gv_zip=1` | `GV_Download` |

`GV_Download` runs at `template_redirect` priority 5; `GV_Frontend` at priority 10. Download requests are detected by the presence of `gv_image_id` or `gv_zip`, so Frontend skips them cleanly.

**CRITICAL:** Any change to rewrite rules requires `flush_rewrite_rules()`. If galleries 404 after a code change, save Settings → Permalinks to flush manually, or bump `GV_VERSION` to trigger `maybe_flush_rules()`.

---

## AJAX endpoints

### Admin (`manage_options` + nonce `gv_nonce`)

| Action | Class | Description |
|--------|-------|-------------|
| `gv_create_gallery` | GV_Uploader | Create gallery record + folder |
| `gv_upload_image` | GV_Uploader | Upload single file (small files / fallback) |
| `gv_upload_chunk` | GV_Uploader | Upload one chunk |
| `gv_check_upload` | GV_Uploader | Query which chunks exist (resume) |
| `gv_cancel_upload` | GV_Uploader | Delete all chunks for an upload_id |
| `gv_delete_gallery` | GV_Admin | Delete gallery + images + folder |
| `gv_delete_image` | GV_Admin | Delete single image |
| `gv_bulk_delete_images` | GV_Admin | Bulk delete; auto-deletes gallery if empty |

### Public (`wp_ajax_nopriv_*` + nonce `gv_pub_nonce`)

All routed through `GV_Shortcode::route_ajax()`.

| Action | Auth | Description |
|--------|------|-------------|
| `gv_pub_create_gallery` | nonce + rate limit | Create gallery (public) |
| `gv_pub_upload_image` | nonce + gallery_id | Upload single file (public) |
| `gv_pub_upload_chunk` | nonce + gallery_id + edit_token | Upload chunk (public) |
| `gv_pub_check_upload` | nonce + edit_token | Resume check (public) |
| `gv_pub_cancel_upload` | nonce + edit_token | Cancel upload (public) |
| `gv_pub_bulk_delete_images` | nonce + edit_token | Delete images (public, token-gated) |
| `gv_pub_gallery_data` | nonce + share_token | Fetch gallery JSON |

---

## Chunked upload system (GV_Chunked_Upload)

Chunks are stored in `wp-content/uploads/gv-chunks/{upload_id}/` instead of `/tmp`. Reason: shared LiteSpeed hosts impose a per-user `/tmp` quota (~100 MB) that caused silent failures on large uploads.

### Flow

```
JS splits file into N chunks (default: 2 MB each)
  → gv_pub_upload_chunk (chunk 0): cleanup_orphans() runs
  → save_chunk(): move_uploaded_file() to gv-chunks/{upload_id}/{index}
  → repeat for chunks 1..N-1
  → last chunk: assemble() called
       → validates all chunks exist
       → fopen dest, loop fread/fwrite 512KB at a time
       → fclose, delete chunk dir
       → GV_Database::add_image()
```

### Resume

`gv_pub_check_upload` scans existing chunk files for an `upload_id` and returns the next missing index. JS retries from there.

### Orphan cleanup

`cleanup_orphans()` runs on every `chunk_index === 0`. Deletes chunk dirs older than `ORPHAN_MAX_AGE` (3600 seconds). Logs count when `WP_DEBUG` is on.

### Allowed MIME types

```php
'image/jpeg', 'image/png', 'image/gif', 'image/webp',
'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'
```

SVG was intentionally removed — it can contain embedded JavaScript and is an XSS risk when served from the same origin.

---

## Settings (GV_Settings)

Thin wrapper over a single `wp_options` key (`gv_settings`).

```php
GV_Settings::get('image_max_mb')     // int, default 10
GV_Settings::get('video_max_mb')     // int, default 200
GV_Settings::image_max_bytes()       // int (MB * 1024 * 1024)
GV_Settings::video_max_bytes()       // int
GV_Settings::save(['image_max_mb' => 20])
```

Bounds enforced on save: 1–2048 MB.

---

## Token system

### share_token (8 chars)
- Generated by `GV_Database::generate_unique_token()`
- Uniqueness verified against DB in a do-while loop
- Public — appears in every share URL

### edit_token (32 chars)
- Generated by `GV_Database::random_string(32)`
- Never appears in a URL — only returned at gallery creation time
- Stored in the visitor's browser (shortcode mode) or accessible only to admin
- `hash_equals()` used for comparison (timing-safe)
- Ownership fallback: pre-v2.6.0 galleries with empty `edit_token` can be accessed via `share_token` (backwards compatibility only)

### Token character set
`abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789`  
Uses `wp_rand()` (cryptographically adequate for this use case).

---

## Rate limiting (shortcode / public)

Applied only to `gv_pub_create_gallery`.

```php
const RATE_LIMIT = 20; // galleries per IP per hour
```

Key: `gv_rl_{md5(IP)}` stored as a transient with 1-hour expiry.

IP detection order: `HTTP_CF_CONNECTING_IP` → `HTTP_X_FORWARDED_FOR` → `REMOTE_ADDR`.  
Takes the first IP from comma-separated lists (handles Cloudflare correctly).

---

## Download serving

`GV_Download` streams files via PHP. Direct URL access to `wp-content/uploads/gallery/` is blocked by `.htaccess`.

### Single file
- Validates `image_id` belongs to the gallery identified by `gv_token`
- Outputs `Content-Disposition: attachment` with original filename (sanitized via `sanitize_file_name()`)
- MIME type sanitized via `sanitize_mime_type()`

### ZIP
- Built in `get_temp_dir()` as `gv-{share_token}-{timestamp}.zip`
- Uses `ZipArchive` (check availability with `class_exists('ZipArchive')`)
- Temp file is deleted with `unlink()` immediately after `readfile()`
- Returns 500 if ZipArchive unavailable

---

## Known gotchas

**1. Plugin header vs constant version mismatch (fixed in v2.7.1)**  
The plugin header `Version:` was `1.0.0` while `GV_VERSION` was `2.7.1`. Both now read `2.7.1`. Always keep them in sync — WordPress reads the header for update checks.

**2. SVG removed from allowed types**  
`image/svg+xml` was in `GV_Chunked_Upload::allowed_types()`. SVG files can contain `<script>` tags and are served from the same origin as the site. Removed to prevent stored XSS.

**3. Rewrite flush is version-gated**  
`GV_Admin::maybe_flush_rules()` only flushes when `gv_flushed_version !== GV_VERSION`. Bump `GV_VERSION` to trigger a flush on all installations.

**4. Public upload nonce is `gv_pub_nonce`; admin nonce is `gv_nonce`**  
They are different. Mixing them up in JS is the most common cause of "Invalid nonce" errors.

**5. `ajax_bulk_delete_images` (public) validates ownership via edit_token**  
It also checks that each `image_id` in the request actually belongs to the gallery before deleting. Don't remove that check — it prevents cross-gallery deletion by guessing image IDs.

**6. Chunk dir protection**  
Base chunk dir (`gv-chunks/`) has both `.htaccess` (Deny from all) and an `index.php` stub. Per-session subdirs have no `.htaccess`. If the base dir exists but lacks `.htaccess` (e.g. manually deleted), it won't be re-created. Handle in a future `maybe_repair()` routine if needed.

**7. `[gallery_vault]` shortcode config via `data-*` attributes**  
`ajax_url` and `gv_pub_nonce` are passed as `data-*` attributes in `shortcode.php` instead of `wp_localize_script()`. This avoids timing issues when the shortcode is rendered after scripts are registered. JS reads them from the container element.

---

## Version history

| Version | Notes |
|---------|-------|
| 2.7.1 | Fixed plugin header version, removed SVG, sanitized download headers |
| 2.7.0 | Shortcode mode, public AJAX, rate limiting, edit_token for public ownership |
| 2.6.0 | edit_token system, `maybe_migrate()` for existing installs |
| 2.x | Chunked upload engine, resume support, orphan cleanup |
| 1.x | Initial admin-only gallery with single-file uploads |

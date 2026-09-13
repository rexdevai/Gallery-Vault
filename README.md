# Gallery Vault

> WordPress plugin — Private image and video galleries with masked shareable links, chunked parallel uploads, and full admin management.

**Author:** Rexdevai  
**Version:** 2.7.1  
**Requires:** WordPress 6.0+ · PHP 7.4+  
**License:** GPL v2 or later

---

## What it does

Gallery Vault lets you create private media galleries that are shared through short, masked URLs — no WordPress login required for visitors. The creator gets a secret edit token to manage or delete files later. Every gallery lives behind a random token like `/g/aX7kPm2q`, keeping the real storage path completely hidden.

---

## Key features

**Galleries**
- Create unlimited private galleries from the WordPress admin
- Each gallery gets a unique masked share URL (`/g/{token}`) — no direct file paths exposed
- Secret edit token for post-upload management (delete/add files without an account)
- Auto-generated slugs with accent transliteration support

**Uploads**
- Chunked parallel upload system for large files (bypasses PHP `upload_max_filesize` limits)
- Resume support — interrupted uploads continue from the last successful chunk
- Automatic orphan cleanup for failed upload sessions
- Configurable size limits for images and videos (set from admin)
- Supported types: JPEG, PNG, GIF, WebP · MP4, WebM, OGG, QuickTime

**Downloads**
- Individual file download with original filename preserved
- Bulk ZIP download of the entire gallery
- Downloads served through PHP (files are never directly accessible by URL)

**Shortcode mode**
- `[gallery_vault]` embeds a full upload + gallery management interface on any page
- Public-facing upload with IP-based rate limiting (20 galleries/hour per IP)
- Edit token stored in the browser to allow managing your own gallery later
- No login required for visitors

**Admin panel**
- Gallery list with image counts and share links
- Gallery detail view with per-image delete and bulk delete
- Settings page for image/video size limits

---

## Installation

1. Upload the `gallery-vault/` folder to `/wp-content/plugins/`.
2. Activate from **WordPress → Plugins**.
3. Go to **Gallery Vault → New Gallery** to create your first gallery.

**Optional shortcode:**  
Add `[gallery_vault]` to any page for a public-facing upload form.

---

## Shortcode

```
[gallery_vault]
[gallery_vault title="My Gallery" max_files="50" max_size_mb="10"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `title` | (empty) | Pre-filled gallery title |
| `max_files` | `50` | Max files per gallery |
| `max_size_mb` | `10` | Max file size in MB (display only — server limit applies) |

---

## URL structure

| URL | Description |
|-----|-------------|
| `/g/{token}` | Public gallery view |
| `/g/{token}/download/{image_id}` | Forced download of one file |
| `/g/{token}/download-all` | Bulk ZIP download of all files |

---

## Security

- Gallery folders have directory listing disabled (`.htaccess: Options -Indexes`)
- Chunk temporary folders are protected (`Deny from all`)
- Downloads are served via PHP — file storage paths are never exposed to the browser
- Edit operations require a 32-character secret token (stored only in the browser at creation time)
- Upload MIME types are validated server-side against a strict allowlist
- Download filenames are sanitized to prevent header injection
- Admin actions require `manage_options` capability and nonce verification
- Public actions use nonce + IP-based rate limiting

---

## File structure

```
gallery-vault/
├── gallery-vault.php                 Main plugin file (constants, loader, hooks)
├── includes/
│   ├── class-gv-database.php         Custom tables, CRUD, slug/token generation
│   ├── class-gv-chunked-upload.php   Chunk save/assemble/resume/cleanup logic
│   ├── class-gv-uploader.php         Admin upload AJAX handlers
│   ├── class-gv-admin.php            Admin menu, pages, asset enqueue, delete handlers
│   ├── class-gv-frontend.php         Public gallery view via /g/{token} rewrite
│   ├── class-gv-download.php         Individual and ZIP download handler
│   ├── class-gv-settings.php         Settings wrapper (image/video size limits)
│   └── class-gv-shortcode.php        [gallery_vault] shortcode + public AJAX
├── templates/
│   ├── admin-gallery-list.php        Admin: all galleries list with pagination
│   ├── admin-gallery-detail.php      Admin: single gallery with image grid
│   ├── admin-new-gallery.php         Admin: new gallery creation + upload UI
│   ├── admin-settings.php            Admin: size limit settings form
│   ├── frontend-gallery.php          Public gallery view template
│   └── shortcode.php                 [gallery_vault] embedded UI
└── assets/
    ├── css/admin.css                 Admin styles
    ├── css/frontend.css              Public gallery styles
    ├── css/shortcode.css             Shortcode embed styles
    ├── js/admin.js                   Admin upload JS (chunked, parallel, resume)
    ├── js/frontend.js                Public gallery lightbox and download UI
    └── js/shortcode.js               Shortcode upload and gallery management JS
```

---

## Compatibility

- WordPress 6.0+
- PHP 7.4+ with `ZipArchive` extension (for bulk ZIP downloads)
- No Gutenberg or page builders required
- Compatible with Cloudflare and reverse proxies (IP detection handles `HTTP_CF_CONNECTING_IP`)

---

## Credits

Developed by **Rexdevai** using WordPress best practices and AI-assisted development workflows. All product decisions, architecture, and feature design were defined by the author.

---

*[ES] Versión en español disponible en [README.es.md](./README.es.md)*

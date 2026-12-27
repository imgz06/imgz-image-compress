=== ImgZ Image Compress ===
Contributors: imgzio
Tags: image compression, optimize images, jpeg, png, webp
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight local image compression for JPEG, PNG, and WebP. No signup, no API key, no external uploads required.

== Description ==

**ImgZ Image Compress** optimizes JPEG, PNG, and WebP images directly on your WordPress server using PHP Imagick (with automatic GD fallback). Your image files never leave your hosting account.

* **3 Quality Presets** — High Quality (Q=95, near-lossless), Smart Balanced (Q=88, default), and Compact (Q=78).
* **ICC Color Profile Preservation** — Strips bloated EXIF/GPS metadata while preserving accurate color profiles and orientation.
* **Animated & Oversized Safety** — Detects and skips animated WebP/APNG files and enforces megapixel/file-size limits.
* **Strict >= 3% Size Guard & Atomic Replace** — Validates every generated image with `getimagesize()` before replacing the original.
* **Optional Original Backup & Restore** — Store originals in a protected folder (`wp-content/uploads/imgz-ic-backups/`) and restore anytime.
* **Bulk Optimizer** — Processes the entire Media Library in paginated AJAX batches under **ImgZ Compress > Overview & Bulk**.
* **Media Library & Dashboard Integration** — Per-image `Compression` column (`Compress`, `Restore`, `Mark as Compressed`, `Details`), bulk action dropdown, and Dashboard status widget.
* **3-Way Automatic Compression** — Background WP-Cron (with locking & exponential backoff retries), synchronous upload, or manual.

== External services ==

By default, **ImgZ Image Compress makes zero external network requests**. Local image compression works completely offline with no registration, API key, subscription, or cloud credits.

If an Administrator **explicitly connects an ImgZ.io account** and checks the consent box under **ImgZ Compress > Settings & Account**, the plugin communicates with:

* **Service**: ImgZ.io API (`https://imgz.io`)
* **Endpoints**:
  * `GET https://imgz.io/api/v2/me` — verifies your API key and retrieves plan name, masked email, monthly upload quota, and credit balance.
  * `POST https://imgz.io/api/v2/wp-sites/stats` — sends summary compression totals (`site_url`, `plugin_version`, `compressed_count`, `compressed_saved_bytes`) at most once every 5 minutes when totals change.
* **What is NOT sent**: Your image files, Media Library filenames, post content, or user data are never uploaded to ImgZ.io.
* **When**: Only after explicit Administrator consent and API key entry. Stops immediately when you click **Disconnect**.
* **Terms of Service**: https://imgz.io/terms
* **Privacy Policy**: https://imgz.io/privacy

== Installation ==

1. Upload `imgz-image-compress.zip` via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin from **Plugins**.
3. Open **ImgZ Compress** in the left WP Admin menu for **Overview & Bulk** or **Settings & Account**.

== Notes ==

* **Use one ImgZ plugin**: If you already use **ImgZ Cloud Media**, you do not need this standalone plugin.
* **Backups**: Original backups are opt-in under **Settings & Account** so disk space is not consumed unexpectedly. Enable it before bulk optimization if you want one-click Restore.

== Changelog ==

= 1.1.4 =
* **Security**: Enforced attachment-level authorization (`current_user_can('edit_post', $id)`), restricted account/API controls to Administrators (`manage_options`), added canonical uploads path containment & symlink rejection, hardened outbound HTTPS requests (`sslverify`, `redirection: 0`, response size cap), added explicit sync consent checkbox, fixed DOM XSS escaping in JS, and added prepared SQL queries.
* **Performance**: Eliminated full Media Library filesystem scans on page load via cached SQL aggregates, added cursor-paginated bulk loops (processes entire library beyond 200 images), added per-attachment locking with exponential backoff retries, raised stats sync throttle to 5 minutes with change-signature dedup, and added negative backoff caching when ImgZ.io is unreachable.
* **Reliability**: Added animated WebP/APNG detection, megapixel/file-size safety caps, `getimagesize()` validation before atomic replace, explicit `compressed` / `already_optimized` / `skipped` / `failed` states, optional original backup & restore, accurate `High Quality (Q=95 · Near-Lossless)` label, `uninstall.php`, and complete `External services` documentation.

= 1.1.3 =
* **Updated**: Plugin URI and documentation links now point to `github.com/imgz06/imgz-image-compress`.

= 1.1.2 =
* **Improved**: Added official ImgZ app icon to WP Admin **ImgZ Compress** sidebar menu, page header, and Dashboard widget.

= 1.1.1 =
* **Added**: Dedicated top-level **ImgZ Compress** sidebar menu with **Overview & Bulk** and **Settings & Account**.

= 1.1.0 =
* **Added**: Optional ImgZ.io account connection, live quota sidebar card, and Studio stats sync.

= 1.0.0 =
* Initial open-source release.

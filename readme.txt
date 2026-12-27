=== ImgZ Image Compress ===
Contributors: imgzio
Tags: image compression, optimize images, jpeg, png, webp
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight, 100% local image compression for JPEG, PNG, and WebP. No signup, no API key, no external network requests.

== Description ==

**ImgZ Image Compress** optimizes JPEG, PNG, and WebP images directly on your WordPress server using PHP Imagick (with automatic GD fallback). It makes **zero external network requests** — no signup, no API key, and your files never leave your hosting account.

* **3 Quality Presets** — High Quality (Q=95, near-lossless), Smart Balanced (Q=88, default), and Compact (Q=78).
* **ICC Color Profile Preservation** — Strips bloated EXIF/GPS metadata while preserving accurate color profiles and orientation.
* **Animated & Oversized Safety** — Detects and skips animated WebP/APNG files and enforces megapixel/file-size limits (40 MP / 25 MB).
* **Strict >= 3% Size Guard & Atomic Replace** — Validates every generated image with `getimagesize()` before replacing the original.
* **Optional Original Backup & Restore** — Store originals in a protected folder (`wp-content/uploads/imgz-ic-backups/`) and restore anytime.
* **Bulk Optimizer** — Processes the entire Media Library in paginated AJAX batches under **ImgZ Compress > Overview & Bulk**.
* **Media Library & Dashboard Integration** — Per-image `Compression` column (`Compress`, `Restore`, `Mark as Compressed`, `Details`), bulk action dropdown, and Dashboard status widget.
* **3-Way Automatic Compression** — Background WP-Cron (with locking & exponential backoff retries), synchronous upload, or manual.

== Privacy ==

This plugin performs **zero external HTTP/API requests**. No images, filenames, statistics, or site details ever leave your WordPress server.

== Installation ==

1. Upload `imgz-image-compress.zip` via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin from **Plugins**.
3. Open **ImgZ Compress** in the left WP Admin menu for **Overview & Bulk** or **Settings**.

== Notes ==

* **Use one ImgZ plugin**: If you already use **ImgZ Cloud Media** (Cloud CDN offload + WebP/AVIF delivery), you do not need this standalone plugin.
* **Backups**: Original backups are opt-in under **Settings** so disk space is not consumed unexpectedly. Enable it before bulk optimization if you want one-click Restore.

== Changelog ==

= 1.3.0 =
* **Added**: Clean, non-blocking **Pro Cloud & Image Optimizer Features** preview in **Settings** and updated sidebar CTA directing Pro users to download **ImgZ Cloud Media** (`imgz.io/en/wordpress`) and connect their ImgZ.io Pro account (unlocks automatically with zero license keys).
* **Maintained**: 100% pure offline local compression — zero external network requests, zero API keys, and all local features (Auto WP-Cron, Bulk Optimizer, Backup & Restore) remain completely free forever.

= 1.2.2 =
* **Improved**: Clarified **Free vs Pro** comparison copy for `Automated Background Compress & Optimize` (Free local WP-Cron CPU vs Pro 10,000/mo zero-CPU Cloud Auto AVIF/WebP) and `Customer Support SLA`.

= 1.2.1 =
* **Improved**: Added `Original backups` counter in the Statistics sidebar with a clear tip to enable Backup originals in Settings (so the 1-click `Restore` button appears for newly compressed images).
* **Improved**: Updated the optional Cloud Pro sidebar card to highlight `Automated Background Cloud Upload` and `Customer Support SLA` (24h Priority Ticket).

= 1.2.0 =
* **Simplified & Hardened**: Removed all external API calls, API key forms, and account sync code so this standalone plugin is **100% offline / zero network requests** by design.
* **Improved**: Added high-contrast white backing behind the active `ImgZ Compress` sidebar icon, fixed nested parentheses in the Overview subtitle, renamed **Settings & Account** to **Settings**, and replaced account cards with a clean optional link to **ImgZ Cloud Media**.

= 1.1.4 =
* **Security & Performance**: Enforced attachment-level authorization (`edit_post`), canonical path containment & symlink rejection, DOM XSS escaping, animated WebP/APNG guards, atomic `getimagesize()` validation, locking + backoff retries, cursor-paginated bulk loops, cached SQL stats, optional backup & restore, and multisite-safe `uninstall.php`.

= 1.1.3 =
* **Updated**: Plugin URI and documentation links point to `github.com/imgz06/imgz-image-compress`.

= 1.1.2 =
* **Improved**: Added official ImgZ app icon to WP Admin **ImgZ Compress** sidebar menu, page header, and Dashboard widget.

= 1.1.1 =
* **Added**: Dedicated top-level **ImgZ Compress** sidebar menu.

= 1.0.0 =
* Initial open-source release.

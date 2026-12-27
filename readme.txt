=== ImgZ Image Compress ===
Contributors: imgzio
Tags: image compression, optimize images, jpeg, png, webp
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight, visually lossless local image compression for JPEG, PNG, and WebP. No signup, no API key, no external uploads required.

== Description ==

**ImgZ Image Compress** optimizes JPEG, PNG, and WebP images directly on your WordPress server using PHP Imagick (with automatic GD fallback). Your files never leave your hosting account.

* **Visually Lossless Presets** — Lossless (Q=95), Smart Balanced (Q=88, default), and Compact (Q=78).
* **ICC Color Profile Preservation** — Strips bloat EXIF/GPS metadata while preserving accurate color profiles.
* **Strict >= 3% Size Guard** — Keeps the original file whenever compression does not save meaningful bytes.
* **Bulk Optimizer** — Optimize existing Media Library images cleanly in sequential AJAX batches under **ImgZ Compress > Overview & Bulk**.
* **Media Library & Dashboard Integration** — Per-image `Compression` column (`Compress`, `Mark as Compressed`, `Details`), bulk action dropdown, and Dashboard status widget.
* **3-Way Automatic Compression** — Run in the background (WP-Cron), synchronously during upload, or manually.

== Installation ==

1. Upload `imgz-image-compress.zip` via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin from **Plugins**.
3. Open **ImgZ Compress** in the left WP Admin menu for **Overview & Bulk** or **Settings & Account**.

== Changelog ==

= 1.1.3 =
* **Updated**: Plugin URI and documentation links now point to the official GitHub repository (`github.com/imgz06/imgz-image-compress`).
* **Docs**: Added note recommending a backup before initial bulk optimization and clarifying to use either this standalone plugin or ImgZ Cloud Media (not both).

= 1.1.2 =
* **Improved**: Added the official ImgZ app icon (`assets/images/imgz-icon.png`) to the WP Admin **ImgZ Compress** sidebar menu, plugin page header, and Dashboard widget.

= 1.1.1 =
* **Added**: Dedicated top-level **ImgZ Compress** sidebar menu in WP Admin with **Overview & Bulk** and **Settings & Account** submenus (positioned right below Media).
* **Updated**: All plugin action links, Dashboard widget shortcuts, and header buttons now point to the new top-level menu pages.

= 1.1.0 =
* **Added**: Dedicated **Settings > ImgZ Image Compress** page with optional ImgZ.io account connection (`X-API-Key`).
* **Added**: Live **ImgZ Account** sidebar card showing monthly quota, non-expiring API credit balance, and direct links to buy credit bundles or upgrade to Pro.
* **Added**: Automatic compression stats sync (`POST /api/v2/wp-sites/stats`) to ImgZ Studio when connected.

= 1.0.0 =
* Initial open-source release: visually lossless JPEG/PNG/WebP compression, bulk optimizer, Media Library column, Dashboard widget, and 3-way automatic compression settings.

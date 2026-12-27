# ImgZ Image Compress (WordPress Plugin)

A lightweight, **open-source, 100% local** WordPress image compression plugin for **JPEG, PNG & WebP**.  
No signup, no API key, no external server uploads, and no daily limits.

Built by [ImgZ.io](https://imgz.io) — free forever under GPLv2+.

## Features

- **3 Quality Presets**
  - **JPEG**: Progressive scan (`INTERLACE_PLANE`), smart chroma sampling (`4:4:4` / `4:2:2` / `4:2:0`), subtle thumbnail sharpening (`unsharpMask`), auto-orientation, **ICC color profile preservation**.
  - **PNG**: Lossless zlib level 9 preserving alpha transparency (crisp logos, UI screenshots, and text).
  - **WebP**: High quality (`method=6`, `alpha-quality=95`) with GD fallback.
  - **Animated & Safety Guards**: Automatically skips animated WebP/APNG files and caps dimensions/file sizes (40 MP / 25 MB).
  - **Strict ≥ 3% Size Guard + Integrity Check**: Validates generated images with `getimagesize()` before atomic replacement.
- **Optional Original Backup & Restore**: Enable backups under **Settings & Account** to store originals inside a protected folder (`wp-content/uploads/imgz-ic-backups/`) and restore anytime.
- **3-Way Automatic Compression**
  - Compress new uploads in the background (WP-Cron, recommended)
  - Compress synchronously during upload
  - Manual only
- **Media Library Integration**
  - Dedicated `Compression` column with `Compress`, `Mark as Compressed`, expandable `Details`, and `Re-compress`
  - Bulk action: `Compress with ImgZ`
- **Bulk Optimizer Screen** (`ImgZ Compress → Overview & Bulk`)
  - Sequential AJAX processing (no PHP timeout issues on large libraries)
  - Live progress bar, total space saved, and recently compressed feed
- **Dashboard Widget**
  - Shows % compressed, total space saved, and pending items right on `wp-admin/index.php`

## Quality Presets

| Preset | JPEG / WebP Quality | Best For |
| :--- | :--- | :--- |
| **High Quality** | `95` (`4:4:4` chroma, near-lossless) | Photography portfolios, logos, crisp graphics |
| **Smart Balanced** *(Default)* | `88` | Everyday blogs, WooCommerce stores & landing pages |
| **Compact** | `78` | High-volume galleries prioritizing smallest file size |

## Requirements

- WordPress `6.0+`
- PHP `7.4+` (tested on PHP `8.3` / `8.5`)
- PHP `Imagick` (recommended) or `GD`

## Installation

1. Download `imgz-image-compress.zip` from [GitHub Releases](https://github.com/imgz06/imgz-image-compress/releases) or [imgz.io](https://imgz.io/downloads/imgz-image-compress.zip).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**.
3. Upload the `.zip`, click **Install Now**, then **Activate**.
4. Open **ImgZ Compress** in the left WP Admin sidebar for **Overview & Bulk** (bulk optimization) or **Settings & Account** (presets & optional ImgZ.io account connection for live quota, non-expiring credit balance & Studio stats sync).

## Notes

- **In-place optimization**: Files are replaced only when compression saves at least **3%**. To avoid bloating your hosting disk, originals are not duplicated — we recommend backing up your site before running Bulk Optimize for the first time (especially with the **Compact Q=78** preset).
- **Use one ImgZ plugin**: If you already use **[ImgZ Cloud Media](https://imgz.io/en/wordpress)**, you do not need to install this standalone plugin (ImgZ Cloud Media already includes image compression + Cloud CDN offload).

## Privacy & External Services

By default, **zero external network requests** are made. If an Administrator **explicitly connects an ImgZ.io account** and checks the consent box, only `site_url`, `plugin_version`, `compressed_count`, and `compressed_saved_bytes` are synced (at most once every 5 minutes when changed). Images are **never** uploaded to ImgZ.io.

## Optional: Cloud CDN Offload

Want to offload your Media Library to a global CDN with custom domains, dynamic AVIF/WebP transforms, and WooCommerce optimization?  
Check out **[ImgZ Cloud Media](https://imgz.io/en/wordpress)** (includes 200 free Cloud CDN uploads/month).

## License

GPLv2 or later — see [LICENSE](LICENSE).

# ImgZ Image Compress (WordPress Plugin)

A lightweight, **open-source (GPLv2+), 100% local** WordPress image compression plugin for **JPEG, PNG & WebP**.  
**No signup. No API key. Zero external network requests. Unlimited local compression.**

Built by [ImgZ.io](https://imgz.io) — free forever under GPLv2+.

## Screenshots

| Overview & Bulk Optimizer | Settings |
| :---: | :---: |
| ![Overview & Bulk](docs/overview-bulk.png) | ![Settings](docs/settings.png) |

| Media Library Column | Dashboard Widget |
| :---: | :---: |
| ![Media Library](docs/media-library.png) | ![Dashboard Widget](docs/dashboard-widget.png) |

## Features

- **100% Offline & Private** — Performs zero outbound HTTP/API requests. Images, filenames, and site data never leave your server.
- **3 Quality Presets**
  - **JPEG**: Progressive scan (`INTERLACE_PLANE`), smart chroma sampling (`4:4:4` / `4:2:2` / `4:2:0`), subtle thumbnail sharpening (`unsharpMask`), auto-orientation, **ICC color profile preservation**.
  - **PNG**: Lossless zlib level 9 preserving alpha transparency (crisp logos, UI screenshots, and text).
  - **WebP**: High quality (`method=6`, `alpha-quality=95`) with GD fallback.
- **Safety & Reliability**
  - **Animated & Oversized Guards**: Automatically skips animated WebP/APNG files and enforces `40 MP / 25 MB` safety caps.
  - **Strict ≥ 3% Size Guard + Integrity Check**: Validates generated images with `getimagesize()` before atomic replacement.
  - **Per-Attachment Locking & Retries**: Prevents duplicate concurrent jobs with exponential backoff WP-Cron retries (max 3).
  - **Optional Original Backup & Restore**: Opt-in backup inside a protected folder (`wp-content/uploads/imgz-ic-backups/`) with one-click Restore.
- **Fast at Scale**
  - Cached SQL stats (no full Media Library filesystem scans on page load)
  - Cursor-paginated Bulk Optimizer (processes libraries of any size cleanly beyond 200 images)
- **3-Way Automatic Compression**
  - Compress new uploads in the background (WP-Cron, recommended)
  - Compress synchronously during upload
  - Manual only
- **WP Admin Integration**
  - Dedicated **`ImgZ Compress`** sidebar menu (`Overview & Bulk` + `Settings`)
  - Media Library `Compression` column (`Compress`, `Restore`, `Mark as Compressed`, `Details`) & bulk action
  - Dashboard status widget showing optimization progress & total space saved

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

1. Download `imgz-image-compress.zip` from [GitHub Releases](https://github.com/imgz06/imgz-image-compress/releases/latest) or [imgz.io](https://imgz.io/downloads/imgz-image-compress.zip).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**.
3. Upload the `.zip`, click **Install Now**, then **Activate**.
4. Open **ImgZ Compress** in the left WP Admin menu for **Overview & Bulk** or **Settings**.

## Notes

- **In-place optimization**: Files are replaced only when compression saves at least **3%**. Enable **Backup originals before replacing** under **Settings** if you want one-click Restore.
- **Use one ImgZ plugin**: If you already use **[ImgZ Cloud Media](https://imgz.io/en/wordpress)**, you do not need to install this standalone plugin.

## Optional: Cloud CDN Offload

Want to offload your Media Library to a global CDN with custom domains, dynamic WebP/AVIF delivery, and WooCommerce optimization?  
Check out **[ImgZ Cloud Media](https://imgz.io/en/wordpress)** (includes 200 free Cloud CDN uploads/month).

## License

GPLv2 or later — see [LICENSE](LICENSE).

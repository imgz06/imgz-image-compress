<?php
/**
 * Plugin Name:       ImgZ Image Compress
 * Plugin URI:        https://github.com/imgz06/imgz-image-compress
 * Description:       Lightweight, 100% local image compression for WordPress (JPEG, PNG & WebP). No signup, no API key, no external network requests.
 * Version:           1.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ImgZ.io
 * Author URI:        https://imgz.io
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       imgz-image-compress
 *
 * @package ImgZ_Image_Compress
 */

defined( 'ABSPATH' ) || exit;

define( 'IMGZ_IC_VERSION', '1.3.0' );
define( 'IMGZ_IC_DIR', plugin_dir_path( __FILE__ ) );
define( 'IMGZ_IC_URL', plugin_dir_url( __FILE__ ) );
define( 'IMGZ_IC_OPTION', 'imgz_ic_settings' );
define( 'IMGZ_IC_STATS_CACHE_KEY', 'imgz_ic_stats_cache' );
define( 'IMGZ_IC_META_STATUS', '_imgz_ic_status' );
define( 'IMGZ_IC_META_DATA', '_imgz_ic_data' );
define( 'IMGZ_IC_META_SAVED', '_imgz_ic_saved' );
define( 'IMGZ_IC_META_RETRIES', '_imgz_ic_retries' );
define( 'IMGZ_IC_CRON_HOOK', 'imgz_ic_compress_single' );
define( 'IMGZ_IC_PAGE_SLUG', 'imgz-image-compress' );
define( 'IMGZ_IC_SETTINGS_SLUG', 'imgz-image-compress-settings' );
define( 'IMGZ_IC_NONCE', 'imgz_ic_nonce' );
define( 'IMGZ_IC_BACKUP_DIR', 'imgz-ic-backups' );
define( 'IMGZ_IC_MAX_PIXELS', 40000000 ); // 40 MP safety cap.
define( 'IMGZ_IC_MAX_FILE_BYTES', 26214400 ); // 25 MB safety cap.
define( 'IMGZ_IC_MAX_RETRIES', 3 );
define( 'IMGZ_IC_LOCK_TTL', 120 );

final class ImgZ_Image_Compress {

	public static function init() {
		add_action( IMGZ_IC_CRON_HOOK, array( __CLASS__, 'cron_compress_one' ), 10, 1 );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_generate_metadata' ), 20, 2 );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete_attachment' ), 10, 1 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
			add_action( 'admin_head', array( __CLASS__, 'render_menu_icon_css' ) );
			add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );

			add_filter( 'manage_media_columns', array( __CLASS__, 'add_column' ), 20 );
			add_action( 'manage_media_custom_column', array( __CLASS__, 'render_column' ), 20, 2 );
			add_filter( 'bulk_actions-upload', array( __CLASS__, 'register_bulk_action' ) );
			add_filter( 'handle_bulk_actions-upload', array( __CLASS__, 'handle_bulk_action' ), 10, 3 );

			add_action( 'wp_ajax_imgz_ic_single', array( __CLASS__, 'ajax_compress_single' ) );
			add_action( 'wp_ajax_imgz_ic_restore', array( __CLASS__, 'ajax_restore' ) );
			add_action( 'wp_ajax_imgz_ic_mark', array( __CLASS__, 'ajax_mark' ) );
			add_action( 'wp_ajax_imgz_ic_next_ids', array( __CLASS__, 'ajax_next_ids' ) );
			add_action( 'wp_ajax_imgz_ic_stats', array( __CLASS__, 'ajax_stats' ) );
			add_action( 'wp_ajax_imgz_ic_save', array( __CLASS__, 'ajax_save_settings' ) );
		}
	}

	public static function defaults() {
		return array(
			'auto_compress_mode' => 'background', // background | upload | manual
			'compression_preset' => 'balanced',   // lossless | balanced | aggressive
			'strip_exif'         => 1,
			'keep_icc'           => 1,
			'backup_originals'   => 0,
		);
	}

	public static function get_settings() {
		$saved = get_option( IMGZ_IC_OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function preset_profile( $preset = '' ) {
		if ( '' === $preset ) {
			$s      = self::get_settings();
			$preset = (string) $s['compression_preset'];
		}
		if ( 'lossless' === $preset ) {
			return array(
				'jpg_q'  => 95,
				'webp_q' => 95,
				'label'  => __( 'High Quality (Q=95 · Near-Lossless)', 'imgz-image-compress' ),
			);
		}
		if ( 'aggressive' === $preset ) {
			return array(
				'jpg_q'  => 78,
				'webp_q' => 78,
				'label'  => __( 'Compact (Q=78 · Smallest)', 'imgz-image-compress' ),
			);
		}
		return array(
			'jpg_q'  => 88,
			'webp_q' => 88,
			'label'  => __( 'Smart Balanced (Q=88 · Recommended)', 'imgz-image-compress' ),
		);
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_PAGE_SLUG ) ) . '">' . esc_html__( 'Overview & Bulk', 'imgz-image-compress' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ) . '">' . esc_html__( 'Settings', 'imgz-image-compress' ) . '</a>'
		);
		return $links;
	}

	public static function icon_url() {
		$path = IMGZ_IC_DIR . 'assets/images/imgz-icon.png';
		$ver  = is_readable( $path ) ? (string) filemtime( $path ) : IMGZ_IC_VERSION;
		return IMGZ_IC_URL . 'assets/images/imgz-icon.png?v=' . rawurlencode( $ver );
	}

	public static function render_menu_icon_css() {
		$sel = '#adminmenu .toplevel_page_' . esc_attr( IMGZ_IC_PAGE_SLUG );
		echo '<style>'
			. $sel . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1;border-radius:4px;object-fit:contain;box-sizing:content-box;}'
			. $sel . '.current .wp-menu-image img,' . $sel . '.wp-has-current-submenu .wp-menu-image img{background:rgba(255,255,255,.94);padding:2px;margin-top:6px;width:18px;height:18px;border-radius:5px;box-shadow:0 1px 2px rgba(15,23,42,.22);}'
			. '</style>' . "\n";
	}

	public static function register_menus() {
		$icon_url = self::icon_url();

		add_menu_page(
			__( 'ImgZ Image Compress', 'imgz-image-compress' ),
			__( 'ImgZ Compress', 'imgz-image-compress' ),
			'upload_files',
			IMGZ_IC_PAGE_SLUG,
			array( __CLASS__, 'render_bulk_page' ),
			$icon_url,
			12
		);
		add_submenu_page(
			IMGZ_IC_PAGE_SLUG,
			__( 'Overview & Bulk Optimizer', 'imgz-image-compress' ),
			__( 'Overview & Bulk', 'imgz-image-compress' ),
			'upload_files',
			IMGZ_IC_PAGE_SLUG,
			array( __CLASS__, 'render_bulk_page' )
		);
		add_submenu_page(
			IMGZ_IC_PAGE_SLUG,
			__( 'Settings', 'imgz-image-compress' ),
			__( 'Settings', 'imgz-image-compress' ),
			'manage_options',
			IMGZ_IC_SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Canonical uploads base directory (cached per blog/request for multisite safety).
	 */
	private static function upload_basedir_real() {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
			return '';
		}
		$real = realpath( (string) $up['basedir'] );
		return false !== $real ? wp_normalize_path( $real ) : '';
	}

	/**
	 * Strictly ensure a file path is inside the current site's uploads directory and is NOT a symlink.
	 *
	 * @param string $path File path to verify.
	 * @return string Canonical normalized path or empty string if unsafe.
	 */
	public static function safe_upload_path( $path ) {
		$path = (string) $path;
		if ( '' === $path || false !== strpos( $path, "\0" ) || is_link( $path ) ) {
			return '';
		}
		$base = self::upload_basedir_real();
		if ( '' === $base ) {
			return '';
		}
		$real = realpath( $path );
		if ( false === $real || ! is_file( $real ) ) {
			return '';
		}
		$norm = wp_normalize_path( $real );
		$pref = trailingslashit( $base );
		if ( 0 !== strpos( strtolower( $norm ), strtolower( $pref ) ) ) {
			return '';
		}
		// Never compress files stored inside our protected backup directory.
		$bk_pref = strtolower( trailingslashit( $base ) . IMGZ_IC_BACKUP_DIR . '/' );
		if ( 0 === strpos( strtolower( $norm ), $bk_pref ) ) {
			return '';
		}
		return $real;
	}

	private static function backup_dir_path() {
		$base = self::upload_basedir_real();
		if ( '' === $base ) {
			return '';
		}
		return trailingslashit( $base ) . IMGZ_IC_BACKUP_DIR;
	}

	private static function ensure_backup_dir() {
		$dir = self::backup_dir_path();
		if ( '' === $dir ) {
			return '';
		}
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$ht = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $ht ) ) {
			@file_put_contents( $ht, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$idx = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $idx ) ) {
			@file_put_contents( $idx, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	private static function backup_path_for( $safe_file ) {
		$base = self::upload_basedir_real();
		$bk   = self::backup_dir_path();
		if ( '' === $base || '' === $bk ) {
			return '';
		}
		$norm = wp_normalize_path( $safe_file );
		$rel  = ltrim( substr( $norm, strlen( trailingslashit( $base ) ) ), '/' );
		if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
			return '';
		}
		return trailingslashit( $bk ) . $rel;
	}

	private static function maybe_backup_file( $safe_file ) {
		$s = self::get_settings();
		if ( empty( $s['backup_originals'] ) ) {
			return true;
		}
		if ( '' === self::ensure_backup_dir() ) {
			return false;
		}
		$dst = self::backup_path_for( $safe_file );
		if ( '' === $dst ) {
			return false;
		}
		if ( file_exists( $dst ) ) {
			return true; // Preserve original first-ever backup.
		}
		wp_mkdir_p( dirname( $dst ) );
		return (bool) copy( $safe_file, $dst );
	}

	public static function has_backup( $attachment_id ) {
		$files = self::get_size_files( $attachment_id );
		foreach ( $files as $fpath ) {
			$bp = self::backup_path_for( $fpath );
			if ( '' !== $bp && is_file( $bp ) && ! is_link( $bp ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count saved backup files inside wp-content/uploads/imgz-ic-backups/ (bounded scan).
	 */
	public static function count_backup_files() {
		$dir = self::backup_dir_path();
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return 0;
		}
		$count = 0;
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $it as $fi ) {
				if ( $fi->isFile() ) {
					$bn = $fi->getFilename();
					if ( '.htaccess' !== $bn && 'index.php' !== $bn ) {
						$count++;
						if ( $count >= 9999 ) {
							break;
						}
					}
				}
			}
		} catch ( \Throwable $e ) {
			return 0;
		}
		return $count;
	}

	public static function is_compressible( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		$mime = strtolower( (string) get_post_mime_type( $attachment_id ) );
		return in_array( $mime, array( 'image/jpeg', 'image/pjpeg', 'image/png', 'image/webp' ), true );
	}

	/**
	 * Resolve canonical, symlink-free paths inside uploads/ for an attachment and its thumbnails.
	 *
	 * @return array<string,string>
	 */
	public static function get_size_files( $attachment_id, $meta = null ) {
		$files = array();
		$main  = self::safe_upload_path( (string) get_attached_file( $attachment_id ) );
		if ( '' !== $main ) {
			$files['full'] = $main;
		}
		if ( null === $meta ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
		}
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) && '' !== $main ) {
			$dir = trailingslashit( dirname( $main ) );
			foreach ( $meta['sizes'] as $size_key => $info ) {
				if ( empty( $info['file'] ) ) {
					continue;
				}
				$cand = self::safe_upload_path( $dir . wp_basename( (string) $info['file'] ) );
				if ( '' !== $cand && ! in_array( $cand, $files, true ) ) {
					$files[ sanitize_key( (string) $size_key ) ?: 'size' ] = $cand;
				}
			}
		}
		return $files;
	}

	/**
	 * Detect animated WebP (ANIM chunk or VP8X animation flag) using bounded read.
	 */
	private static function is_animated_webp( $path ) {
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$head = (string) fread( $fh, 65536 );
		fclose( $fh );
		if ( strlen( $head ) < 30 || 'RIFF' !== substr( $head, 0, 4 ) || 'WEBP' !== substr( $head, 8, 4 ) ) {
			return false;
		}
		if ( 'VP8X' === substr( $head, 12, 4 ) && ( ord( $head[20] ) & 0x02 ) !== 0 ) {
			return true;
		}
		return false !== strpos( $head, 'ANIM' );
	}

	/**
	 * Detect APNG (acTL chunk) using bounded read.
	 */
	private static function is_animated_png( $path ) {
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$head = (string) fread( $fh, 65536 );
		fclose( $fh );
		if ( strlen( $head ) < 33 || "\x89PNG\r\n\x1a\n" !== substr( $head, 0, 8 ) ) {
			return false;
		}
		$idat = strpos( $head, 'IDAT' );
		$actl = strpos( $head, 'acTL' );
		return false !== $actl && ( false === $idat || $actl < $idat );
	}

	/**
	 * Validate real image binary content & dimensions before processing or replacing.
	 *
	 * @return array{ok:bool,mime?:string,ext?:string,w?:int,h?:int,skip?:string,error?:string}
	 */
	private static function inspect_image( $path ) {
		$size = (int) filesize( $path );
		if ( $size <= 0 ) {
			return array( 'ok' => false, 'error' => __( 'File is empty.', 'imgz-image-compress' ) );
		}
		if ( $size > IMGZ_IC_MAX_FILE_BYTES ) {
			return array( 'ok' => false, 'skip' => 'file_too_large' );
		}
		$info = @getimagesize( $path );
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info['mime'] ) ) {
			return array( 'ok' => false, 'error' => __( 'Invalid or unreadable image data.', 'imgz-image-compress' ) );
		}
		$w    = (int) $info[0];
		$h    = (int) $info[1];
		$mime = strtolower( (string) $info['mime'] );
		if ( ( $w * $h ) > IMGZ_IC_MAX_PIXELS ) {
			return array( 'ok' => false, 'skip' => 'dimensions_too_large' );
		}
		$map = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		if ( ! isset( $map[ $mime ] ) ) {
			return array( 'ok' => false, 'skip' => 'unsupported_mime' );
		}
		if ( 'image/webp' === $mime && self::is_animated_webp( $path ) ) {
			return array( 'ok' => false, 'skip' => 'animated' );
		}
		if ( 'image/png' === $mime && self::is_animated_png( $path ) ) {
			return array( 'ok' => false, 'skip' => 'animated' );
		}
		return array(
			'ok'   => true,
			'mime' => $mime,
			'ext'  => $map[ $mime ],
			'w'    => $w,
			'h'    => $h,
		);
	}

	private static function acquire_lock( $attachment_id ) {
		$lock_key = 'imgz_ic_lock_' . absint( $attachment_id );
		$now      = time();
		if ( add_option( $lock_key, $now, '', false ) ) {
			return true;
		}
		$prev = (int) get_option( $lock_key, 0 );
		if ( $prev > 0 && ( $now - $prev ) > IMGZ_IC_LOCK_TTL ) {
			update_option( $lock_key, $now, false );
			return true;
		}
		return false;
	}

	private static function release_lock( $attachment_id ) {
		delete_option( 'imgz_ic_lock_' . absint( $attachment_id ) );
	}

	private static function invalidate_stats_cache() {
		delete_transient( IMGZ_IC_STATS_CACHE_KEY );
	}

	public static function on_delete_attachment( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		wp_clear_scheduled_hook( IMGZ_IC_CRON_HOOK, array( $attachment_id ) );
		self::release_lock( $attachment_id );
		$files = self::get_size_files( $attachment_id );
		foreach ( $files as $fpath ) {
			$bp = self::backup_path_for( $fpath );
			if ( '' !== $bp && is_file( $bp ) && ! is_link( $bp ) ) {
				wp_delete_file( $bp );
			}
		}
		self::invalidate_stats_cache();
	}

	public static function on_generate_metadata( $metadata, $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || ! self::is_compressible( $attachment_id ) ) {
			return $metadata;
		}
		self::invalidate_stats_cache();
		$mode = (string) self::get_settings()['auto_compress_mode'];
		if ( 'manual' === $mode ) {
			return $metadata;
		}
		if ( 'upload' === $mode ) {
			self::compress_attachment( $attachment_id, $metadata );
			return $metadata;
		}
		if ( ! wp_next_scheduled( IMGZ_IC_CRON_HOOK, array( $attachment_id ) ) ) {
			wp_schedule_single_event( time() + 10, IMGZ_IC_CRON_HOOK, array( $attachment_id ) );
		}
		return $metadata;
	}

	public static function cron_compress_one( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || ! self::is_compressible( $attachment_id ) ) {
			return;
		}
		$res = self::compress_attachment( $attachment_id );
		if ( empty( $res['ok'] ) && empty( $res['skipped'] ) && empty( $res['locked'] ) ) {
			$retries = (int) get_post_meta( $attachment_id, IMGZ_IC_META_RETRIES, true );
			if ( $retries < IMGZ_IC_MAX_RETRIES ) {
				$retries++;
				update_post_meta( $attachment_id, IMGZ_IC_META_RETRIES, $retries );
				$delays = array( 1 => 30, 2 => 120, 3 => 600 );
				$wait   = $delays[ $retries ] ?? 600;
				if ( ! wp_next_scheduled( IMGZ_IC_CRON_HOOK, array( $attachment_id ) ) ) {
					wp_schedule_single_event( time() + $wait, IMGZ_IC_CRON_HOOK, array( $attachment_id ) );
				}
			}
		} else {
			delete_post_meta( $attachment_id, IMGZ_IC_META_RETRIES );
		}
	}

	public static function compress_file( $path, $size_name = 'full', $preset = '' ) {
		$safe = self::safe_upload_path( $path );
		if ( '' === $safe || ! is_writable( $safe ) ) {
			return array( 'size' => $size_name, 'before' => 0, 'after' => 0, 'saved' => 0, 'ok' => false, 'error' => __( 'File not writable or outside uploads.', 'imgz-image-compress' ) );
		}

		$orig = (int) filesize( $safe );
		$info = self::inspect_image( $safe );
		if ( empty( $info['ok'] ) ) {
			if ( ! empty( $info['skip'] ) ) {
				return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => true, 'skipped' => (string) $info['skip'] );
			}
			return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false, 'error' => (string) ( $info['error'] ?? 'Invalid image' ) );
		}

		$s        = self::get_settings();
		$preset   = '' !== $preset ? $preset : (string) $s['compression_preset'];
		$prof     = self::preset_profile( $preset );
		$ext      = (string) $info['ext'];
		$keep_icc = ! empty( $s['keep_icc'] );
		$strip    = ! empty( $s['strip_exif'] );
		try {
			$rand = bin2hex( random_bytes( 8 ) );
		} catch ( \Throwable $e ) {
			$rand = (string) wp_rand( 100000, 999999 );
		}
		$tmp   = dirname( $safe ) . '/.imgzic-' . $rand . '.' . $ext;
		$wrote = false;

		try {
			if ( class_exists( 'Imagick' ) ) {
				try {
					$im = new Imagick();
					if ( method_exists( $im, 'setResourceLimit' ) ) {
						$im->setResourceLimit( Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024 );
						$im->setResourceLimit( Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024 );
						$im->setResourceLimit( Imagick::RESOURCETYPE_TIME, 20 );
					}
					$im->readImage( $safe );
					if ( method_exists( $im, 'autoOrient' ) ) {
						$im->autoOrient();
					}
					$icc = '';
					if ( $keep_icc ) {
						$profiles = $im->getImageProfiles( 'icc', true );
						if ( ! empty( $profiles['icc'] ) ) {
							$icc = (string) $profiles['icc'];
						}
					}
					if ( $strip ) {
						$im->stripImage();
						if ( '' !== $icc ) {
							$im->profileImage( 'icc', $icc );
						}
					}

					if ( 'jpg' === $ext ) {
						$im->setImageFormat( 'jpeg' );
						$im->setImageCompression( Imagick::COMPRESSION_JPEG );
						$im->setImageCompressionQuality( $prof['jpg_q'] );
						$im->setInterlaceScheme( Imagick::INTERLACE_PLANE );
						$sampling = ( $orig < 180000 || 'full' !== $size_name ) ? '4:2:2' : '4:2:0';
						if ( 'lossless' === $preset ) {
							$sampling = '4:4:4';
						}
						$im->setSamplingFactors( explode( ':', $sampling ) );
						if ( 'full' !== $size_name ) {
							$im->unsharpMaskImage( 0, 0.45, 0.35, 0.02 );
						}
						$wrote = $im->writeImage( $tmp );
					} elseif ( 'png' === $ext ) {
						$im->setImageFormat( 'png' );
						$im->setOption( 'png:compression-level', '9' );
						$im->setOption( 'png:compression-strategy', '1' );
						$im->setOption( 'png:exclude-chunks', 'date,time,tEXt,zTXt,iTXt' );
						$wrote = $im->writeImage( $tmp );
					} elseif ( 'webp' === $ext && in_array( 'WEBP', Imagick::queryFormats( 'WEBP' ), true ) ) {
						$im->setImageFormat( 'webp' );
						$im->setImageCompressionQuality( $prof['webp_q'] );
						$im->setOption( 'webp:method', '6' );
						$im->setOption( 'webp:alpha-quality', '95' );
						$wrote = $im->writeImage( $tmp );
					}
					$im->clear();
					$im->destroy();
				} catch ( \Throwable $e ) {
					$wrote = false;
				}
			}

			if ( ! $wrote ) {
				if ( 'jpg' === $ext && function_exists( 'imagecreatefromjpeg' ) ) {
					$gd = @imagecreatefromjpeg( $safe );
					if ( $gd ) {
						imageinterlace( $gd, true );
						$wrote = imagejpeg( $gd, $tmp, $prof['jpg_q'] );
						imagedestroy( $gd );
					}
				} elseif ( 'png' === $ext && function_exists( 'imagecreatefrompng' ) ) {
					$gd = @imagecreatefrompng( $safe );
					if ( $gd ) {
						imagealphablending( $gd, false );
						imagesavealpha( $gd, true );
						$wrote = imagepng( $gd, $tmp, 9 );
						imagedestroy( $gd );
					}
				} elseif ( 'webp' === $ext && function_exists( 'imagecreatefromwebp' ) && function_exists( 'imagewebp' ) ) {
					$gd = @imagecreatefromwebp( $safe );
					if ( $gd ) {
						imagealphablending( $gd, false );
						imagesavealpha( $gd, true );
						$wrote = imagewebp( $gd, $tmp, $prof['webp_q'] );
						imagedestroy( $gd );
					}
				} else {
					return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false, 'error' => __( 'No image encoder available.', 'imgz-image-compress' ) );
				}
			}

			if ( ! $wrote || ! is_file( $tmp ) ) {
				return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false, 'error' => __( 'Encoder failed to write output.', 'imgz-image-compress' ) );
			}

			// Verify output integrity BEFORE touching original file.
			$check = @getimagesize( $tmp );
			if ( ! is_array( $check ) || empty( $check[0] ) || empty( $check[1] ) || strtolower( (string) ( $check['mime'] ?? '' ) ) !== $info['mime'] ) {
				return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false, 'error' => __( 'Generated file failed integrity validation.', 'imgz-image-compress' ) );
			}

			$new_size = (int) filesize( $tmp );
			if ( $new_size > 0 && $new_size <= (int) floor( $orig * 0.97 ) ) {
				if ( ! self::maybe_backup_file( $safe ) ) {
					return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false, 'error' => __( 'Backup creation failed; original kept intact.', 'imgz-image-compress' ) );
				}
				if ( rename( $tmp, $safe ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					clearstatcache( true, $safe );
					return array( 'size' => $size_name, 'before' => $orig, 'after' => $new_size, 'saved' => $orig - $new_size, 'ok' => true, 'replaced' => true );
				}
				return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false, 'error' => __( 'Atomic file replace failed.', 'imgz-image-compress' ) );
			}

			return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => true, 'replaced' => false );
		} finally {
			if ( is_file( $tmp ) ) {
				wp_delete_file( $tmp );
			}
		}
	}

	public static function compress_attachment( $attachment_id, $meta = null, $force = false ) {
		$attachment_id = absint( $attachment_id );
		if ( ! self::is_compressible( $attachment_id ) ) {
			return array( 'ok' => false, 'error' => __( 'Unsupported file type.', 'imgz-image-compress' ) );
		}
		if ( ! $force ) {
			$cur = (string) get_post_meta( $attachment_id, IMGZ_IC_META_STATUS, true );
			if ( in_array( $cur, array( 'compressed', 'already_optimized', 'skipped' ), true ) ) {
				return array( 'ok' => true, 'data' => self::get_meta_data( $attachment_id ), 'status' => $cur );
			}
		}
		if ( ! self::acquire_lock( $attachment_id ) ) {
			return array( 'ok' => false, 'locked' => true, 'error' => __( 'Compression already in progress.', 'imgz-image-compress' ) );
		}

		try {
			$files = self::get_size_files( $attachment_id, $meta );
			if ( empty( $files ) ) {
				update_post_meta( $attachment_id, IMGZ_IC_META_STATUS, 'skipped' );
				update_post_meta( $attachment_id, IMGZ_IC_META_SAVED, 0 );
				self::invalidate_stats_cache();
				return array( 'ok' => true, 'skipped' => true, 'status' => 'skipped', 'data' => array( 'status' => 'skipped', 'sizes_count' => 0, 'saved' => 0, 'pct' => 0 ) );
			}

			$preset       = (string) self::get_settings()['compression_preset'];
			$total_before = 0;
			$total_after  = 0;
			$replaced_any = false;
			$failed_any   = false;
			$skipped_all  = true;
			$skip_reason  = '';
			$details      = array();
			$last_err     = '';

			foreach ( $files as $sname => $fpath ) {
				$res           = self::compress_file( $fpath, $sname, $preset );
				$total_before += (int) ( $res['before'] ?? 0 );
				$total_after  += (int) ( $res['after'] ?? 0 );
				if ( empty( $res['ok'] ) ) {
					$failed_any  = true;
					$skipped_all = false;
					$last_err    = (string) ( $res['error'] ?? '' );
				} elseif ( ! empty( $res['skipped'] ) ) {
					$skip_reason = (string) $res['skipped'];
				} else {
					$skipped_all = false;
					if ( ! empty( $res['replaced'] ) ) {
						$replaced_any = true;
					}
				}
				$details[] = $res;
			}

			$saved = max( 0, $total_before - $total_after );
			$pct   = $total_before > 0 ? round( ( $saved / $total_before ) * 100, 1 ) : 0.0;

			if ( $failed_any && ! $replaced_any ) {
				$status = 'failed';
			} elseif ( $skipped_all ) {
				$status = 'skipped';
			} elseif ( $saved > 0 ) {
				$status = 'compressed';
			} else {
				$status = 'already_optimized';
			}

			$data = array(
				'status'        => $status,
				'preset'        => $preset,
				'sizes_count'   => count( $files ),
				'before'        => $total_before,
				'after'         => $total_after,
				'saved'         => $saved,
				'pct'           => $pct,
				'skip_reason'   => $skip_reason,
				'error'         => $last_err,
				'details'       => $details,
				'compressed_at' => gmdate( 'Y-m-d H:i:s' ),
			);

			update_post_meta( $attachment_id, IMGZ_IC_META_STATUS, $status );
			update_post_meta( $attachment_id, IMGZ_IC_META_SAVED, $saved );
			update_post_meta( $attachment_id, IMGZ_IC_META_DATA, wp_json_encode( $data ) );
			self::invalidate_stats_cache();

			if ( 'failed' === $status ) {
				return array( 'ok' => false, 'status' => 'failed', 'error' => $last_err ?: __( 'Compression failed.', 'imgz-image-compress' ), 'data' => $data );
			}
			return array( 'ok' => true, 'status' => $status, 'skipped' => ( 'skipped' === $status ), 'data' => $data );
		} finally {
			self::release_lock( $attachment_id );
		}
	}

	public static function restore_attachment( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! self::is_compressible( $attachment_id ) ) {
			return array( 'ok' => false, 'error' => __( 'Unsupported file type.', 'imgz-image-compress' ) );
		}
		if ( ! self::acquire_lock( $attachment_id ) ) {
			return array( 'ok' => false, 'error' => __( 'Attachment is currently locked.', 'imgz-image-compress' ) );
		}
		try {
			$files    = self::get_size_files( $attachment_id );
			$restored = 0;
			foreach ( $files as $fpath ) {
				$bp = self::backup_path_for( $fpath );
				if ( '' !== $bp && is_file( $bp ) && ! is_link( $bp ) && is_writable( $fpath ) ) {
					if ( copy( $bp, $fpath ) ) {
						wp_delete_file( $bp );
						clearstatcache( true, $fpath );
						$restored++;
					}
				}
			}
			if ( 0 === $restored ) {
				return array( 'ok' => false, 'error' => __( 'No backup found for this image.', 'imgz-image-compress' ) );
			}
			delete_post_meta( $attachment_id, IMGZ_IC_META_STATUS );
			delete_post_meta( $attachment_id, IMGZ_IC_META_DATA );
			delete_post_meta( $attachment_id, IMGZ_IC_META_SAVED );
			delete_post_meta( $attachment_id, IMGZ_IC_META_RETRIES );
			self::invalidate_stats_cache();
			return array( 'ok' => true, 'restored' => $restored, 'count' => count( $files ) );
		} finally {
			self::release_lock( $attachment_id );
		}
	}

	public static function get_meta_data( $attachment_id ) {
		$raw = get_post_meta( $attachment_id, IMGZ_IC_META_DATA, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$d = json_decode( $raw, true );
			if ( is_array( $d ) ) {
				return $d;
			}
		}
		return array();
	}

	/**
	 * Cached SQL-only Media Library summary — zero full filesystem scan on page load.
	 */
	public static function get_stats( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( IMGZ_IC_STATS_CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		global $wpdb;
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			 WHERE post_type = 'attachment' AND post_status = 'inherit'
			   AND post_mime_type IN ('image/jpeg','image/pjpeg','image/png','image/webp')"
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS st, COUNT(*) AS cnt
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s
				   AND p.post_type = 'attachment' AND p.post_status = 'inherit'
				   AND p.post_mime_type IN ('image/jpeg','image/pjpeg','image/png','image/webp')
				 GROUP BY pm.meta_value",
				IMGZ_IC_META_STATUS
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$done    = 0;
		$failed  = 0;
		$skipped = 0;
		foreach ( (array) $rows as $r ) {
			$st_k = (string) ( $r['st'] ?? '' );
			$cnt  = (int) ( $r['cnt'] ?? 0 );
			if ( 'failed' === $st_k ) {
				$failed += $cnt;
			} elseif ( 'skipped' === $st_k ) {
				$skipped += $cnt;
				$done    += $cnt;
			} else {
				$done += $cnt;
			}
		}

		$saved_bytes = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0)
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s AND p.post_type = 'attachment'",
				IMGZ_IC_META_SAVED
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$recent_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s AND pm.meta_value IN ('compressed','already_optimized')
				   AND p.post_type = 'attachment' AND p.post_status = 'inherit'
				 ORDER BY pm.meta_id DESC LIMIT 8",
				IMGZ_IC_META_STATUS
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$recent = array();
		foreach ( (array) $recent_ids as $aid ) {
			$aid  = (int) $aid;
			$d    = self::get_meta_data( $aid );
			$file = (string) get_attached_file( $aid );
			if ( empty( $d ) ) {
				continue;
			}
			$recent[] = array(
				'id'     => $aid,
				'title'  => (string) ( get_the_title( $aid ) ?: wp_basename( $file ) ),
				'file'   => wp_basename( $file ),
				'sizes'  => (int) ( $d['sizes_count'] ?? 1 ),
				'after'  => size_format( (int) ( $d['after'] ?? 0 ), 1 ),
				'pct'    => (float) ( $d['pct'] ?? 0 ),
				'status' => (string) ( $d['status'] ?? 'compressed' ),
			);
		}

		$pending = max( 0, $total - $done - $failed );
		$pct     = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100;

		$out = array(
			'total'       => $total,
			'done'        => $done,
			'pending'     => $pending,
			'failed'      => $failed,
			'skipped'     => $skipped,
			'pct'         => min( 100, $pct ),
			'saved_bytes' => max( 0, $saved_bytes ),
			'saved_fmt'   => size_format( max( 0, $saved_bytes ), 1 ),
			'recent'      => $recent,
		);
		set_transient( IMGZ_IC_STATS_CACHE_KEY, $out, 60 );
		return $out;
	}

	public static function encoder_label() {
		if ( class_exists( 'Imagick' ) ) {
			return 'Imagick (ICC + Progressive)';
		}
		if ( function_exists( 'imagejpeg' ) ) {
			return 'PHP GD (Progressive)';
		}
		return 'Unavailable';
	}

	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'imgz_ic_dashboard_widget',
			__( 'ImgZ Image Compress — Optimizer', 'imgz-image-compress' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	public static function render_dashboard_widget() {
		$st       = self::get_stats();
		$is_admin = current_user_can( 'manage_options' );
		$all_done = ( 0 === $st['pending'] );
		?>
		<div class="imgz-ic-w">
			<div class="imgz-ic-w-top">
				<div>
					<span class="imgz-ic-pill <?php echo $all_done ? '' : 'is-pending'; ?>">
						<?php echo $all_done ? esc_html__( 'All done', 'imgz-image-compress' ) : esc_html( sprintf( __( '%d pending', 'imgz-image-compress' ), $st['pending'] ) ); ?>
					</span>
					<div class="imgz-ic-pct"><?php echo esc_html( (string) $st['pct'] ); ?>%</div>
					<div class="imgz-ic-sub"><?php esc_html_e( 'of your images are optimized', 'imgz-image-compress' ); ?></div>
				</div>
				<img src="<?php echo esc_url( self::icon_url() ); ?>" alt="ImgZ" style="width:44px;height:44px;border-radius:10px;display:block;flex:0 0 auto;">
			</div>
			<div class="imgz-ic-track"><div class="imgz-ic-fill" style="width:<?php echo esc_attr( (string) $st['pct'] ); ?>%;"></div></div>
			<div class="imgz-ic-w-stats">
				<span><i class="imgz-ic-dot"></i><strong><?php echo esc_html( number_format_i18n( $st['done'] ) ); ?></strong> <?php esc_html_e( 'processed', 'imgz-image-compress' ); ?></span>
				<span><strong><?php echo esc_html( $st['saved_fmt'] ); ?></strong> <?php esc_html_e( 'saved', 'imgz-image-compress' ); ?></span>
			</div>
			<div class="imgz-ic-w-foot">
				<div style="display:flex;gap:12px;">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_PAGE_SLUG ) ); ?>"><strong><?php esc_html_e( 'Overview & Bulk', 'imgz-image-compress' ); ?></strong></a>
					<?php if ( $is_admin ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ); ?>"><?php esc_html_e( 'Settings', 'imgz-image-compress' ); ?></a>
					<?php endif; ?>
				</div>
				<span style="color:#047857;font-weight:600;"><?php esc_html_e( '100% Local · Unlimited', 'imgz-image-compress' ); ?></span>
			</div>
		</div>
		<?php
	}

	public static function add_column( $cols ) {
		$cols['imgz_ic_col'] = __( 'Compression', 'imgz-image-compress' );
		return $cols;
	}

	public static function render_column( $col, $attachment_id ) {
		if ( 'imgz_ic_col' !== $col ) {
			return;
		}
		if ( ! self::is_compressible( $attachment_id ) ) {
			echo '<span style="color:#94a3b8;">—</span>';
			return;
		}
		$files = self::get_size_files( $attachment_id );
		if ( empty( $files ) ) {
			echo '<span style="color:#94a3b8;">' . esc_html__( 'File missing', 'imgz-image-compress' ) . '</span>';
			return;
		}
		$can_edit = current_user_can( 'edit_post', $attachment_id );
		$status   = (string) get_post_meta( $attachment_id, IMGZ_IC_META_STATUS, true );
		$data     = self::get_meta_data( $attachment_id );
		$count    = count( $files );
		$has_bk   = self::has_backup( $attachment_id );

		echo '<div class="imgz-ic-cell" data-id="' . esc_attr( (string) $attachment_id ) . '">';
		if ( in_array( $status, array( 'compressed', 'already_optimized' ), true ) && ! empty( $data ) ) {
			$pct   = (float) ( $data['pct'] ?? 0 );
			$saved = size_format( (int) ( $data['saved'] ?? 0 ), 1 );
			echo '<div><strong>' . esc_html( sprintf( _n( '%d size checked', '%d sizes checked', (int) ( $data['sizes_count'] ?? 1 ), 'imgz-image-compress' ), (int) ( $data['sizes_count'] ?? 1 ) ) ) . '</strong></div>';
			echo '<div style="color:#059669;font-weight:600;">' . ( $pct > 0 ? esc_html( $pct . '% smaller (' . $saved . ' saved)' ) : esc_html__( 'Already optimal', 'imgz-image-compress' ) ) . '</div>';
			echo '<div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-det-btn">' . esc_html__( 'Details', 'imgz-image-compress' ) . '</a>';
			if ( $can_edit ) {
				echo ' · <a href="#" class="imgz-ic-run" data-force="1">' . esc_html__( 'Re-compress', 'imgz-image-compress' ) . '</a>';
				if ( $has_bk ) {
					echo ' · <a href="#" class="imgz-ic-restore" style="color:#b45309;">' . esc_html__( 'Restore', 'imgz-image-compress' ) . '</a>';
				}
			}
			echo '</div>';
			if ( ! empty( $data['details'] ) && is_array( $data['details'] ) ) {
				echo '<div class="imgz-ic-det" style="display:none;">';
				foreach ( $data['details'] as $row ) {
					echo '<div><code>' . esc_html( (string) ( $row['size'] ?? '' ) ) . '</code>: ' . esc_html( size_format( (int) ( $row['before'] ?? 0 ), 1 ) ) . ' → <strong>' . esc_html( size_format( (int) ( $row['after'] ?? 0 ), 1 ) ) . '</strong></div>';
				}
				echo '</div>';
			}
		} elseif ( 'skipped' === $status ) {
			echo '<div style="color:#64748b;">' . esc_html__( 'Skipped', 'imgz-image-compress' ) . ( ! empty( $data['skip_reason'] ) ? ' (' . esc_html( (string) $data['skip_reason'] ) . ')' : '' ) . '</div>';
			if ( $can_edit ) {
				echo '<div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-run" data-force="1">' . esc_html__( 'Retry', 'imgz-image-compress' ) . '</a></div>';
			}
		} elseif ( 'failed' === $status ) {
			echo '<div style="color:#dc2626;font-weight:600;">' . esc_html__( 'Failed', 'imgz-image-compress' ) . '</div>';
			if ( ! empty( $data['error'] ) ) {
				echo '<div style="font-size:11.5px;color:#64748b;">' . esc_html( (string) $data['error'] ) . '</div>';
			}
			if ( $can_edit ) {
				echo '<div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-run" data-force="1">' . esc_html__( 'Retry', 'imgz-image-compress' ) . '</a></div>';
			}
		} elseif ( 'marked_skipped' === $status ) {
			echo '<div style="color:#64748b;">' . esc_html__( 'Marked as compressed', 'imgz-image-compress' ) . '</div>';
			if ( $can_edit ) {
				echo '<div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-unmark">' . esc_html__( 'Undo', 'imgz-image-compress' ) . '</a></div>';
			}
		} else {
			echo '<div>' . esc_html( sprintf( _n( '%d size to be compressed', '%d sizes to be compressed', $count, 'imgz-image-compress' ), $count ) ) . '</div>';
			if ( $can_edit ) {
				echo '<div style="margin-top:5px;display:flex;gap:4px;flex-wrap:wrap;">';
				echo '<button type="button" class="button button-primary button-small imgz-ic-run">' . esc_html__( 'Compress', 'imgz-image-compress' ) . '</button>';
				echo '<button type="button" class="button button-small imgz-ic-mark">' . esc_html__( 'Mark as Compressed', 'imgz-image-compress' ) . '</button>';
				echo '</div>';
			}
		}
		echo '</div>';
	}

	public static function register_bulk_action( $actions ) {
		$actions['imgz_ic_bulk'] = __( 'Compress with ImgZ', 'imgz-image-compress' );
		return $actions;
	}

	public static function handle_bulk_action( $redirect_url, $doaction, $post_ids ) {
		if ( 'imgz_ic_bulk' !== $doaction || ! current_user_can( 'upload_files' ) ) {
			return $redirect_url;
		}
		$done = 0;
		foreach ( (array) $post_ids as $pid ) {
			$pid = absint( $pid );
			if ( $pid <= 0 || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}
			$res = self::compress_attachment( $pid );
			if ( ! empty( $res['ok'] ) ) {
				$done++;
			}
		}
		return add_query_arg( 'imgz_ic_done', $done, $redirect_url );
	}

	/**
	 * Clean, offline sidebar cards: Statistics + optional ImgZ Cloud Media info link.
	 */
	private static function render_sidebar_cards( $st ) {
		$bk_on    = ! empty( self::get_settings()['backup_originals'] );
		$bk_count = self::count_backup_files();
		?>
		<aside>
			<div class="imgz-ic-card">
				<h3><?php esc_html_e( 'Statistics', 'imgz-image-compress' ); ?></h3>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Mode', 'imgz-image-compress' ); ?></span><strong style="color:#047857;"><?php esc_html_e( '100% Local', 'imgz-image-compress' ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Encoder', 'imgz-image-compress' ); ?></span><strong><?php echo esc_html( self::encoder_label() ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Images in library', 'imgz-image-compress' ); ?></span><strong id="imgzIcStatTot"><?php echo esc_html( number_format_i18n( $st['total'] ) ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Processed', 'imgz-image-compress' ); ?></span><strong id="imgzIcStatDone"><?php echo esc_html( number_format_i18n( $st['done'] ) ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Space saved', 'imgz-image-compress' ); ?></span><strong id="imgzIcStatSaved" style="color:#059669;"><?php echo esc_html( $st['saved_fmt'] ); ?></strong></div>
				<div class="imgz-ic-kv">
					<span><?php esc_html_e( 'Original backups', 'imgz-image-compress' ); ?></span>
					<strong><?php echo esc_html( $bk_count > 0 ? sprintf( __( '%s files', 'imgz-image-compress' ), number_format_i18n( $bk_count ) ) : ( $bk_on ? __( 'On (0 yet)', 'imgz-image-compress' ) : __( 'Off', 'imgz-image-compress' ) ) ); ?></strong>
				</div>
				<?php if ( ! $bk_on && 0 === $bk_count && current_user_can( 'manage_options' ) ) : ?>
					<p style="margin:8px 0 0;font-size:11.5px;color:#64748b;line-height:1.45;">
						<?php esc_html_e( 'To show the 1-click Restore button after compressing new images, enable Backup originals in', 'imgz-image-compress' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ); ?>"><?php esc_html_e( 'Settings', 'imgz-image-compress' ); ?></a>.
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $st['failed'] ) ) : ?>
					<div class="imgz-ic-kv"><span><?php esc_html_e( 'Failed', 'imgz-image-compress' ); ?></span><strong style="color:#dc2626;"><?php echo esc_html( number_format_i18n( (int) $st['failed'] ) ); ?></strong></div>
				<?php endif; ?>
			</div>

			<div class="imgz-ic-card" style="background:linear-gradient(180deg,#f8fbff 0%,#fff 100%);">
				<span class="imgz-ic-pill is-pending" style="margin-bottom:8px;"><?php esc_html_e( 'Unlock Pro Features', 'imgz-image-compress' ); ?></span>
				<h3 style="margin-bottom:6px;"><?php esc_html_e( 'Upgrade to ImgZ Pro', 'imgz-image-compress' ); ?></h3>
				<p style="font-size:12px;color:#475569;line-height:1.5;margin:0 0 10px;">
					<?php esc_html_e( 'Download the full ImgZ Cloud Media plugin and connect your ImgZ.io Pro account — all Pro features unlock automatically.', 'imgz-image-compress' ); ?>
				</p>
				<div style="font-size:12px;color:#334155;line-height:1.5;margin-bottom:12px;">
					<div style="padding:5px 0;border-bottom:1px solid #f1f5f9;">
						<strong><?php esc_html_e( 'Automated Background Compress & Optimize', 'imgz-image-compress' ); ?></strong> <span style="padding:1px 6px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:10px;font-weight:800;">PRO</span><br>
						<span style="color:#64748b;"><?php esc_html_e( '10,000/mo Cloud Auto (AVIF/WebP, zero host CPU)', 'imgz-image-compress' ); ?></span>
					</div>
					<div style="padding:5px 0;border-bottom:1px solid #f1f5f9;">
						<strong><?php esc_html_e( 'Dynamic AVIF · Retina @2x · Focal Crop', 'imgz-image-compress' ); ?></strong> <span style="padding:1px 6px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:10px;font-weight:800;">PRO</span>
					</div>
					<div style="padding:5px 0;border-bottom:1px solid #f1f5f9;">
						<strong><?php esc_html_e( 'Custom Domain · Watermark · WooCommerce', 'imgz-image-compress' ); ?></strong> <span style="padding:1px 6px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:10px;font-weight:800;">PRO</span>
					</div>
					<div style="padding:5px 0;">
						<strong><?php esc_html_e( 'Customer Support SLA', 'imgz-image-compress' ); ?></strong> <span style="padding:1px 6px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:10px;font-weight:800;">PRO</span><br>
						<span style="color:#64748b;"><?php esc_html_e( 'Priority Ticket (24h response guarantee)', 'imgz-image-compress' ); ?></span>
					</div>
				</div>
				<a href="https://imgz.io/en/wordpress" target="_blank" rel="noopener noreferrer" class="button button-primary" style="width:100%;text-align:center;margin-bottom:6px;">
					<?php esc_html_e( 'Upgrade to Pro — Get Full Plugin ↗', 'imgz-image-compress' ); ?>
				</a>
				<a href="https://imgz.io/downloads/imgz-cloud-media.zip" target="_blank" rel="noopener noreferrer" class="button" style="width:100%;text-align:center;">
					<?php esc_html_e( 'Download ImgZ Cloud Media (.zip) ↗', 'imgz-image-compress' ); ?>
				</a>
			</div>
		</aside>
		<?php
	}

	private static function render_header( $active ) {
		?>
		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:6px;">
			<h1 class="imgz-ic-title"><img src="<?php echo esc_url( self::icon_url() ); ?>" alt="ImgZ" style="width:28px;height:28px;border-radius:7px;display:inline-block;"> <?php esc_html_e( 'ImgZ Image Compress', 'imgz-image-compress' ); ?> <span class="imgz-ic-ver">v<?php echo esc_html( IMGZ_IC_VERSION ); ?></span></h1>
			<div style="display:flex;gap:8px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_PAGE_SLUG ) ); ?>" class="button <?php echo 'bulk' === $active ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Overview & Bulk', 'imgz-image-compress' ); ?></a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ); ?>" class="button <?php echo 'settings' === $active ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Settings', 'imgz-image-compress' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function render_bulk_page() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'imgz-image-compress' ) );
		}
		$st       = self::get_stats();
		$prof     = self::preset_profile();
		$all_done = ( 0 === $st['pending'] );
		?>
		<div class="wrap imgz-ic-wrap">
			<?php self::render_header( 'bulk' ); ?>
			<p class="imgz-ic-lead"><?php echo esc_html( sprintf( __( 'Visually optimized local compression for JPEG, PNG & WebP — %s. Runs 100%% on your server.', 'imgz-image-compress' ), $prof['label'] ) ); ?></p>

			<div class="imgz-ic-grid">
				<div>
					<div class="imgz-ic-card imgz-ic-hero">
						<span class="imgz-ic-pill <?php echo $all_done ? '' : 'is-pending'; ?>" id="imgzIcBadge">
							<?php echo $all_done ? esc_html__( 'All done', 'imgz-image-compress' ) : esc_html__( 'Ready to optimize', 'imgz-image-compress' ); ?>
						</span>
						<h2 id="imgzIcHead">
							<?php
							echo $all_done
								? esc_html( sprintf( __( 'All %s images are processed', 'imgz-image-compress' ), number_format_i18n( $st['total'] ) ) )
								: esc_html( sprintf( __( '%s images ready to compress', 'imgz-image-compress' ), number_format_i18n( $st['pending'] ) ) );
							?>
						</h2>
						<p id="imgzIcSub" style="color:#64748b;margin:0 0 16px;font-size:14px;"><?php echo esc_html( sprintf( __( 'Your library is %s smaller.', 'imgz-image-compress' ), $st['saved_fmt'] ) ); ?></p>
						<button type="button" id="imgzIcStart" class="button button-primary button-hero" <?php echo $all_done ? 'style="display:none;"' : ''; ?>>
							<?php esc_html_e( 'Compress All Images', 'imgz-image-compress' ); ?>
						</button>
						<div id="imgzIcBulkStatus" style="margin-top:10px;font-size:12.5px;color:#475569;"></div>
					</div>

					<div class="imgz-ic-card">
						<div class="imgz-ic-row">
							<strong><?php esc_html_e( 'Media Library', 'imgz-image-compress' ); ?></strong>
							<span id="imgzIcPctLbl"><?php echo esc_html( $st['pct'] . '% processed' ); ?></span>
						</div>
						<div class="imgz-ic-track lg"><div class="imgz-ic-fill" id="imgzIcBar" style="width:<?php echo esc_attr( (string) $st['pct'] ); ?>%;"></div></div>
						<div class="imgz-ic-row" style="font-size:12.5px;color:#475569;">
							<span><i class="imgz-ic-dot"></i><span id="imgzIcDoneLbl"><?php echo esc_html( $st['done'] . ' of ' . $st['total'] . ' processed' ); ?></span></span>
							<span id="imgzIcPendLbl"><?php echo esc_html( $st['pending'] . ' to compress' ); ?></span>
						</div>

						<h3 style="margin:20px 0 8px;font-size:14px;"><?php esc_html_e( 'Recently compressed', 'imgz-image-compress' ); ?></h3>
						<div id="imgzIcRecent">
							<?php if ( empty( $st['recent'] ) ) : ?>
								<div style="color:#64748b;font-size:13px;"><?php esc_html_e( 'No images compressed yet.', 'imgz-image-compress' ); ?></div>
							<?php else : ?>
								<?php foreach ( $st['recent'] as $it ) : ?>
									<div class="imgz-ic-recent-row">
										<div>
											<strong><?php echo esc_html( $it['title'] ); ?></strong>
											<div style="font-size:12px;color:#64748b;"><?php echo esc_html( $it['file'] . ' · ' . $it['sizes'] . ' sizes' ); ?></div>
										</div>
										<div><strong><?php echo esc_html( $it['after'] ); ?></strong><?php echo $it['pct'] > 0 ? ', <span style="color:#059669;font-weight:700;">' . esc_html( $it['pct'] . '% smaller' ) . '</span>' : ' <span style="color:#64748b;">(' . esc_html__( 'Already optimal', 'imgz-image-compress' ) . ')</span>'; ?></div>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<?php self::render_sidebar_cards( $st ); ?>
			</div>
		</div>
		<?php
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'imgz-image-compress' ) );
		}
		$st = self::get_stats();
		$s  = self::get_settings();
		?>
		<div class="wrap imgz-ic-wrap">
			<?php self::render_header( 'settings' ); ?>
			<p class="imgz-ic-lead"><?php esc_html_e( 'Configure automatic compression rules, quality presets, and optional original backups. Zero external network requests.', 'imgz-image-compress' ); ?></p>

			<div class="imgz-ic-grid">
				<div>
					<div class="imgz-ic-card">
						<h3><?php esc_html_e( 'Automatic compression', 'imgz-image-compress' ); ?></h3>
						<form id="imgzIcForm">
							<div style="display:flex;flex-direction:column;gap:12px;margin-bottom:16px;">
								<label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer;">
									<input type="radio" name="auto_compress_mode" value="background" <?php checked( 'background', $s['auto_compress_mode'] ); ?> style="margin-top:3px;" />
									<span><strong><?php esc_html_e( 'Compress new images in the background (Recommended)', 'imgz-image-compress' ); ?></strong><br><small style="color:#64748b;"><?php esc_html_e( 'Fastest uploads — queues compression via WP-Cron with locking & exponential backoff retries.', 'imgz-image-compress' ); ?></small></span>
								</label>
								<label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer;">
									<input type="radio" name="auto_compress_mode" value="upload" <?php checked( 'upload', $s['auto_compress_mode'] ); ?> style="margin-top:3px;" />
									<span><strong><?php esc_html_e( 'Compress new images during upload', 'imgz-image-compress' ); ?></strong><br><small style="color:#64748b;"><?php esc_html_e( 'Slightly slower uploads, highest compatibility with other plugins.', 'imgz-image-compress' ); ?></small></span>
								</label>
								<label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer;">
									<input type="radio" name="auto_compress_mode" value="manual" <?php checked( 'manual', $s['auto_compress_mode'] ); ?> style="margin-top:3px;" />
									<span><strong><?php esc_html_e( 'Do not compress new images automatically', 'imgz-image-compress' ); ?></strong><br><small style="color:#64748b;"><?php esc_html_e( 'Manually select images in Media Library or Bulk Optimizer.', 'imgz-image-compress' ); ?></small></span>
								</label>
							</div>
							<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;padding-top:14px;border-top:1px solid #f1f5f9;">
								<div>
									<label style="display:block;font-weight:700;font-size:12.5px;margin-bottom:4px;"><?php esc_html_e( 'Quality preset', 'imgz-image-compress' ); ?></label>
									<select name="compression_preset" style="width:100%;">
										<option value="lossless" <?php selected( 'lossless', $s['compression_preset'] ); ?>><?php esc_html_e( 'High Quality (Q=95 · Near-Lossless)', 'imgz-image-compress' ); ?></option>
										<option value="balanced" <?php selected( 'balanced', $s['compression_preset'] ); ?>><?php esc_html_e( 'Smart Balanced (Q=88 · Recommended)', 'imgz-image-compress' ); ?></option>
										<option value="aggressive" <?php selected( 'aggressive', $s['compression_preset'] ); ?>><?php esc_html_e( 'Compact (Q=78 · Smallest)', 'imgz-image-compress' ); ?></option>
									</select>
								</div>
								<div style="display:flex;flex-direction:column;justify-content:center;gap:7px;font-size:12.5px;">
									<label><input type="checkbox" name="keep_icc" value="1" <?php checked( 1, (int) $s['keep_icc'] ); ?> /> <?php esc_html_e( 'Preserve ICC color profile', 'imgz-image-compress' ); ?></label>
									<label><input type="checkbox" name="strip_exif" value="1" <?php checked( 1, (int) $s['strip_exif'] ); ?> /> <?php esc_html_e( 'Strip EXIF & GPS bloat', 'imgz-image-compress' ); ?></label>
									<label><input type="checkbox" name="backup_originals" value="1" <?php checked( 1, (int) $s['backup_originals'] ); ?> /> <?php esc_html_e( 'Backup originals before replacing (allows Restore)', 'imgz-image-compress' ); ?></label>
								</div>
							</div>
							<div style="margin-top:16px;display:flex;align-items:center;gap:10px;">
								<button type="submit" class="button button-primary" id="imgzIcSave"><?php esc_html_e( 'Save Settings', 'imgz-image-compress' ); ?></button>
								<span id="imgzIcSaveMsg" style="font-size:12.5px;color:#059669;font-weight:700;"></span>
							</div>
						</form>
					</div>

					<div class="imgz-ic-card" style="border-color:#c7d2fe;background:linear-gradient(180deg,#f8faff 0%,#fff 100%);">
						<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
							<h3 style="margin:0;"><?php esc_html_e( 'Pro Cloud & Image Optimizer Features', 'imgz-image-compress' ); ?> <span style="padding:2px 8px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:11px;font-weight:800;margin-left:4px;">PRO</span></h3>
							<a href="https://imgz.io/en/wordpress" target="_blank" rel="noopener noreferrer" class="button button-primary button-small"><?php esc_html_e( 'Upgrade to Pro →', 'imgz-image-compress' ); ?></a>
						</div>
						<p style="margin:0 0 12px;font-size:12.5px;color:#475569;line-height:1.5;">
							<?php esc_html_e( 'This free standalone plugin stays 100% offline with zero API keys. To unlock Pro features, install the full ImgZ Cloud Media plugin and connect your ImgZ.io Pro account — everything unlocks automatically.', 'imgz-image-compress' ); ?>
						</p>
						<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:8px;font-size:12.5px;color:#334155;">
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'Cloud Auto Compress & Optimize (10,000/mo)', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'Dynamic AVIF + WebP Auto-Negotiation', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'Retina @2x DPR & Smart Focal Crop (fx/fy)', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( '50 GB Global Cloud CDN (5 WP Sites)', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'Custom CDN Domains (up to 5 + Auto SSL)', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'Cloud Watermark & WooCommerce Galleries', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'In-Place Replace · Migrator · Multisite', 'imgz-image-compress' ); ?></span></label>
							<label style="display:flex;align-items:center;gap:6px;opacity:.75;cursor:not-allowed;"><input type="checkbox" disabled /> <span><?php esc_html_e( 'Priority Ticket Support (24h SLA)', 'imgz-image-compress' ); ?></span></label>
						</div>
						<div style="margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
							<a href="https://imgz.io/downloads/imgz-cloud-media.zip" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Download Full Plugin (ImgZ Cloud Media) ↗', 'imgz-image-compress' ); ?></a>
							<a href="https://imgz.io/en/pro" target="_blank" rel="noopener noreferrer" style="font-size:12.5px;font-weight:700;text-decoration:none;"><?php esc_html_e( 'See Pro Plans ($39/yr) →', 'imgz-image-compress' ); ?></a>
						</div>
					</div>

					<div class="imgz-ic-card" style="background:#f8fafc;">
						<h3><?php esc_html_e( 'Safety & Privacy Guarantees', 'imgz-image-compress' ); ?></h3>
						<ul style="margin:0;padding-left:18px;font-size:13px;color:#475569;line-height:1.65;">
							<li><?php esc_html_e( '100% local processing — images, filenames, and site data never leave your server.', 'imgz-image-compress' ); ?></li>
							<li><?php esc_html_e( 'Strict >= 3% size guard and binary integrity check before every atomic file replace.', 'imgz-image-compress' ); ?></li>
							<li><?php esc_html_e( 'Automatically skips animated WebP/APNG files and oversized images (40 MP / 25 MB cap).', 'imgz-image-compress' ); ?></li>
						</ul>
					</div>
				</div>

				<?php self::render_sidebar_cards( $st ); ?>
			</div>
		</div>
		<?php
	}

	public static function ajax_compress_single() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		$id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
		if ( $id <= 0 || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'imgz-image-compress' ) ), 403 );
		}
		$res = self::compress_attachment( $id, null, ! empty( $_POST['force'] ) );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) ( $res['error'] ?? __( 'Failed', 'imgz-image-compress' ) ) ) );
		}
		$d = $res['data'];
		wp_send_json_success(
			array(
				'status'     => (string) ( $res['status'] ?? $d['status'] ?? 'compressed' ),
				'sizes'      => (int) ( $d['sizes_count'] ?? 1 ),
				'pct'        => (float) ( $d['pct'] ?? 0 ),
				'saved_fmt'  => size_format( (int) ( $d['saved'] ?? 0 ), 1 ),
				'has_backup' => self::has_backup( $id ),
			)
		);
	}

	public static function ajax_restore() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		$id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
		if ( $id <= 0 || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'imgz-image-compress' ) ), 403 );
		}
		$res = self::restore_attachment( $id );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) ( $res['error'] ?? __( 'Restore failed.', 'imgz-image-compress' ) ) ) );
		}
		wp_send_json_success( $res );
	}

	public static function ajax_mark() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		$id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'imgz-image-compress' ) ), 403 );
		}
		$undo = ! empty( $_POST['undo'] );
		if ( $undo ) {
			delete_post_meta( $id, IMGZ_IC_META_STATUS );
			delete_post_meta( $id, IMGZ_IC_META_DATA );
			delete_post_meta( $id, IMGZ_IC_META_SAVED );
		} else {
			update_post_meta( $id, IMGZ_IC_META_STATUS, 'marked_skipped' );
			update_post_meta( $id, IMGZ_IC_META_SAVED, 0 );
		}
		self::invalidate_stats_cache();
		wp_send_json_success( array( 'count' => count( self::get_size_files( $id ) ) ) );
	}

	/**
	 * Cursor-paginated pending attachment IDs (processes entire library of any size).
	 */
	public static function ajax_next_ids() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		global $wpdb;
		$before_id = absint( wp_unslash( $_POST['before_id'] ?? 0 ) );
		$limit     = 25;
		if ( $before_id > 0 ) {
			$raw = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p
					 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
					 WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
					   AND p.post_mime_type IN ('image/jpeg','image/pjpeg','image/png','image/webp')
					   AND pm.meta_id IS NULL AND p.ID < %d
					 ORDER BY p.ID DESC LIMIT %d",
					IMGZ_IC_META_STATUS,
					$before_id,
					$limit
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$raw = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p
					 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
					 WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
					   AND p.post_mime_type IN ('image/jpeg','image/pjpeg','image/png','image/webp')
					   AND pm.meta_id IS NULL
					 ORDER BY p.ID DESC LIMIT %d",
					IMGZ_IC_META_STATUS,
					$limit
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$ids      = array();
		$last_raw = 0;
		foreach ( (array) $raw as $rid ) {
			$rid      = (int) $rid;
			$last_raw = $rid;
			if ( current_user_can( 'edit_post', $rid ) ) {
				$ids[] = $rid;
			}
		}
		$has_more = ( count( (array) $raw ) === $limit );
		wp_send_json_success(
			array(
				'ids'      => $ids,
				'next_cur' => $last_raw,
				'has_more' => $has_more,
			)
		);
	}

	public static function ajax_stats() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		wp_send_json_success( self::get_stats( ! empty( $_POST['fresh'] ) ) );
	}

	public static function ajax_save_settings() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$mode   = sanitize_key( wp_unslash( (string) ( $_POST['auto_compress_mode'] ?? 'background' ) ) );
		$preset = sanitize_key( wp_unslash( (string) ( $_POST['compression_preset'] ?? 'balanced' ) ) );
		$clean  = array(
			'auto_compress_mode' => in_array( $mode, array( 'background', 'upload', 'manual' ), true ) ? $mode : 'background',
			'compression_preset' => in_array( $preset, array( 'lossless', 'balanced', 'aggressive' ), true ) ? $preset : 'balanced',
			'keep_icc'           => ! empty( $_POST['keep_icc'] ) ? 1 : 0,
			'strip_exif'         => ! empty( $_POST['strip_exif'] ) ? 1 : 0,
			'backup_originals'   => ! empty( $_POST['backup_originals'] ) ? 1 : 0,
		);
		update_option( IMGZ_IC_OPTION, $clean, false );
		wp_send_json_success( array( 'saved' => true ) );
	}

	public static function enqueue_assets( $hook ) {
		if (
			false === strpos( (string) $hook, IMGZ_IC_PAGE_SLUG )
			&& false === strpos( (string) $hook, IMGZ_IC_SETTINGS_SLUG )
			&& ! in_array( $hook, array( 'upload.php', 'index.php' ), true )
		) {
			return;
		}
		wp_register_style( 'imgz-ic-css', false, array(), IMGZ_IC_VERSION );
		wp_enqueue_style( 'imgz-ic-css' );
		wp_add_inline_style(
			'imgz-ic-css',
			'.imgz-ic-wrap{max-width:1160px;margin:20px 20px 0 0;}'
			. '.imgz-ic-title{font-size:24px;font-weight:800;margin:0;display:flex;align-items:center;gap:8px;}'
			. '.imgz-ic-ver{font-size:12px;font-weight:700;padding:2px 8px;border-radius:999px;background:#eff6ff;color:#1d4ed8;}'
			. '.imgz-ic-lead{color:#64748b;margin:0 0 18px;font-size:14px;}'
			. '.imgz-ic-grid{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:18px;align-items:start;}'
			. '.imgz-ic-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px 22px;margin-bottom:16px;box-shadow:0 1px 2px rgba(15,23,42,.04);}'
			. '.imgz-ic-card h3{margin:0 0 12px;font-size:15px;font-weight:700;}'
			. '.imgz-ic-hero{text-align:center;padding:30px 24px;}'
			. '.imgz-ic-hero h2{font-size:24px;font-weight:800;margin:10px 0 4px;color:#0f172a;}'
			. '.imgz-ic-pill{display:inline-flex;padding:3px 10px;border-radius:999px;background:#dcfce7;color:#15803d;font-size:12px;font-weight:700;}'
			. '.imgz-ic-pill.is-pending{background:#eff6ff;color:#1d4ed8;}'
			. '.imgz-ic-track{width:100%;height:7px;background:#e2e8f0;border-radius:999px;overflow:hidden;margin:10px 0 8px;}'
			. '.imgz-ic-track.lg{height:9px;}'
			. '.imgz-ic-fill{height:100%;background:#22c55e;border-radius:999px;transition:width .3s ease;}'
			. '.imgz-ic-dot{display:inline-block;width:8px;height:8px;background:#22c55e;border-radius:2px;margin-right:6px;vertical-align:middle;}'
			. '.imgz-ic-row,.imgz-ic-kv{display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:13px;}'
			. '.imgz-ic-kv{padding:5px 0;}.imgz-ic-kv span{color:#64748b;}'
			. '.imgz-ic-recent-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-top:1px solid #f1f5f9;font-size:13px;gap:12px;}'
			. '.imgz-ic-det{margin-top:6px;padding:6px 8px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:11.5px;}'
			. '.imgz-ic-w-top{display:flex;justify-content:space-between;align-items:center;}'
			. '.imgz-ic-pct{font-size:32px;font-weight:800;line-height:1.1;margin-top:6px;color:#0f172a;}'
			. '.imgz-ic-sub{font-size:12.5px;color:#64748b;}'
			. '.imgz-ic-w-stats{display:flex;justify-content:space-between;font-size:12.5px;padding-bottom:10px;border-bottom:1px solid #f1f5f9;}'
			. '.imgz-ic-w-foot{display:flex;justify-content:space-between;padding-top:10px;font-size:12.5px;gap:8px;flex-wrap:wrap;}'
			. '@media(max-width:960px){.imgz-ic-grid{grid-template-columns:1fr;}}'
		);

		wp_register_script( 'imgz-ic-js', false, array(), IMGZ_IC_VERSION, true );
		wp_enqueue_script( 'imgz-ic-js' );
		wp_localize_script(
			'imgz-ic-js',
			'imgzIcCfg',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( IMGZ_IC_NONCE ),
			)
		);
		wp_add_inline_script(
			'imgz-ic-js',
			<<<'JS'
(function(){
  if(!window.imgzIcCfg) return;
  var cfg = window.imgzIcCfg;
  function escHtml(v){
    return String(v == null ? '' : v)
      .replace(/&/g,'&amp;')
      .replace(/</g,'&lt;')
      .replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;')
      .replace(/'/g,'&#039;');
  }
  function post(d){
    var fd = new FormData();
    Object.keys(d).forEach(function(k){ fd.append(k, d[k]); });
    fd.append('nonce', cfg.nonce);
    return fetch(cfg.ajaxUrl, { method:'POST', credentials:'same-origin', body:fd }).then(function(r){ return r.json(); });
  }
  function renderCellResult(cell, d){
    cell.textContent = '';
    var top = document.createElement('div');
    var strong = document.createElement('strong');
    strong.textContent = Number(d.sizes || 1) + ' sizes checked';
    top.appendChild(strong);
    cell.appendChild(top);
    var sub = document.createElement('div');
    if(d.status === 'skipped'){
      sub.style.color = '#64748b';
      sub.textContent = 'Skipped';
    } else {
      sub.style.color = '#059669';
      sub.style.fontWeight = '600';
      sub.textContent = Number(d.pct) > 0 ? (Number(d.pct) + '% smaller (' + String(d.saved_fmt || '') + ' saved)') : 'Already optimal';
    }
    cell.appendChild(sub);
    if(d.has_backup){
      var act = document.createElement('div');
      act.style.fontSize = '12px';
      act.style.marginTop = '3px';
      var rst = document.createElement('a');
      rst.href = '#';
      rst.className = 'imgz-ic-restore';
      rst.style.color = '#b45309';
      rst.textContent = 'Restore';
      act.appendChild(rst);
      cell.appendChild(act);
    }
  }
  document.addEventListener('click', function(ev){
    var det = ev.target.closest('.imgz-ic-det-btn');
    if(det){ ev.preventDefault(); var b = det.closest('.imgz-ic-cell').querySelector('.imgz-ic-det'); if(b) b.style.display = b.style.display === 'none' ? 'block' : 'none'; return; }
    var run = ev.target.closest('.imgz-ic-run');
    if(run){
      ev.preventDefault();
      var cell = run.closest('.imgz-ic-cell');
      run.disabled = true; run.textContent = 'Compressing...';
      post({ action:'imgz_ic_single', id:cell.getAttribute('data-id'), force:run.getAttribute('data-force') === '1' ? '1' : '' }).then(function(res){
        if(!res || !res.success){
          run.disabled = false; run.textContent = 'Retry';
          if(res && res.data && res.data.message){ run.title = String(res.data.message); }
          return;
        }
        renderCellResult(cell, res.data);
      }).catch(function(){ run.disabled = false; run.textContent = 'Retry'; });
      return;
    }
    var rst = ev.target.closest('.imgz-ic-restore');
    if(rst){
      ev.preventDefault();
      if(!confirm('Restore the original uncompressed file from backup?')) return;
      var rc = rst.closest('.imgz-ic-cell');
      rst.textContent = 'Restoring...';
      post({ action:'imgz_ic_restore', id:rc.getAttribute('data-id') }).then(function(res){
        if(res && res.success){
          rc.innerHTML = '<div>' + escHtml(res.data.count) + ' sizes to be compressed</div><div style="margin-top:5px;display:flex;gap:4px;"><button type="button" class="button button-primary button-small imgz-ic-run">Compress</button><button type="button" class="button button-small imgz-ic-mark">Mark as Compressed</button></div>';
        } else {
          rst.textContent = 'Restore failed';
        }
      });
      return;
    }
    var mk = ev.target.closest('.imgz-ic-mark, .imgz-ic-unmark');
    if(mk){
      ev.preventDefault();
      var c = mk.closest('.imgz-ic-cell'), undo = mk.classList.contains('imgz-ic-unmark');
      post({ action:'imgz_ic_mark', id:c.getAttribute('data-id'), undo:undo ? '1' : '' }).then(function(res){
        if(res && res.success){
          c.innerHTML = undo
            ? '<div>' + escHtml(res.data.count) + ' sizes to be compressed</div><div style="margin-top:5px;display:flex;gap:4px;"><button type="button" class="button button-primary button-small imgz-ic-run">Compress</button><button type="button" class="button button-small imgz-ic-mark">Mark as Compressed</button></div>'
            : '<div style="color:#64748b;">Marked as compressed</div><div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-unmark">Undo</a></div>';
        }
      });
    }
  });
  var form = document.getElementById('imgzIcForm');
  if(form){
    form.addEventListener('submit', function(ev){
      ev.preventDefault();
      var btn = document.getElementById('imgzIcSave'), msg = document.getElementById('imgzIcSaveMsg');
      btn.disabled = true;
      post({
        action:'imgz_ic_save',
        auto_compress_mode:(form.querySelector('input[name="auto_compress_mode"]:checked')||{}).value||'background',
        compression_preset:form.querySelector('select[name="compression_preset"]').value,
        keep_icc:form.querySelector('input[name="keep_icc"]').checked ? '1' : '',
        strip_exif:form.querySelector('input[name="strip_exif"]').checked ? '1' : '',
        backup_originals:form.querySelector('input[name="backup_originals"]').checked ? '1' : ''
      }).then(function(r){ btn.disabled = false; msg.textContent = (r && r.success) ? '✓ Saved' : 'Error'; setTimeout(function(){ msg.textContent = ''; }, 2400); });
    });
  }
  var startBtn = document.getElementById('imgzIcStart');
  if(!startBtn) return;
  var bulkStatus = document.getElementById('imgzIcBulkStatus');
  var running = false, stop = false, processedInRun = 0, failedInRun = 0;
  function refresh(fresh){
    return post({ action:'imgz_ic_stats', fresh:fresh ? '1' : '' }).then(function(res){
      if(!res || !res.success) return;
      var s = res.data;
      document.getElementById('imgzIcBar').style.width = Number(s.pct || 0) + '%';
      document.getElementById('imgzIcPctLbl').textContent = Number(s.pct || 0) + '% processed';
      document.getElementById('imgzIcDoneLbl').textContent = Number(s.done || 0) + ' of ' + Number(s.total || 0) + ' processed';
      document.getElementById('imgzIcPendLbl').textContent = Number(s.pending || 0) + ' to compress';
      document.getElementById('imgzIcStatTot').textContent = Number(s.total || 0);
      document.getElementById('imgzIcStatDone').textContent = Number(s.done || 0);
      document.getElementById('imgzIcStatSaved').textContent = String(s.saved_fmt || '0 B');
      document.getElementById('imgzIcSub').textContent = 'Your library is ' + String(s.saved_fmt || '0 B') + ' smaller.';
      if(Number(s.pending || 0) === 0){
        document.getElementById('imgzIcHead').textContent = 'All ' + Number(s.total || 0) + ' images are processed';
        var b = document.getElementById('imgzIcBadge'); b.textContent = 'All done'; b.classList.remove('is-pending');
        startBtn.style.display = 'none';
      }
      if(s.recent && s.recent.length){
        document.getElementById('imgzIcRecent').innerHTML = s.recent.map(function(it){
          var tail = Number(it.pct || 0) > 0
            ? ', <span style="color:#059669;font-weight:700;">' + escHtml(it.pct) + '% smaller</span>'
            : ' <span style="color:#64748b;">(Already optimal)</span>';
          return '<div class="imgz-ic-recent-row"><div><strong>' + escHtml(it.title) + '</strong><div style="font-size:12px;color:#64748b;">' + escHtml(it.file) + ' · ' + escHtml(it.sizes) + ' sizes</div></div><div><strong>' + escHtml(it.after) + '</strong>' + tail + '</div></div>';
        }).join('');
      }
    });
  }
  startBtn.addEventListener('click', function(){
    if(running){ stop = true; startBtn.disabled = true; if(bulkStatus) bulkStatus.textContent = 'Stopping after current image...'; return; }
    running = true; stop = false; processedInRun = 0; failedInRun = 0;
    startBtn.textContent = 'Stop';
    function finish(){
      running = false; startBtn.disabled = false; startBtn.textContent = 'Compress All Images';
      if(bulkStatus) bulkStatus.textContent = 'Run complete: ' + processedInRun + ' processed' + (failedInRun ? (', ' + failedInRun + ' failed') : '') + '.';
      refresh(true);
    }
    function runBatch(cursor){
      if(stop){ finish(); return; }
      post({ action:'imgz_ic_next_ids', before_id:cursor || 0 }).then(function(res){
        if(!res || !res.success){ finish(); return; }
        var ids = (res.data && Array.isArray(res.data.ids)) ? res.data.ids : [];
        var hasMore = !!(res.data && res.data.has_more);
        var nextCur = (res.data && res.data.next_cur) ? Number(res.data.next_cur) : 0;
        var idx = 0;
        function step(){
          if(stop){ finish(); return; }
          if(idx >= ids.length){
            refresh(true).then(function(){
              if(hasMore && nextCur > 0 && nextCur !== cursor){ runBatch(nextCur); }
              else { finish(); }
            });
            return;
          }
          var aid = ids[idx++];
          if(bulkStatus) bulkStatus.textContent = 'Processing image #' + aid + ' (' + (processedInRun + 1) + ' done)...';
          post({ action:'imgz_ic_single', id:aid }).then(function(r){
            processedInRun++;
            if(!r || !r.success){ failedInRun++; }
            if(processedInRun % 5 === 0){ refresh(true).then(step); }
            else { step(); }
          }).catch(function(){
            processedInRun++; failedInRun++;
            setTimeout(step, 500);
          });
        }
        step();
      }).catch(finish);
    }
    runBatch(0);
  });
})();
JS
		);
	}
}

register_activation_hook( __FILE__, static function () {
	if ( false === get_option( IMGZ_IC_OPTION ) ) {
		add_option( IMGZ_IC_OPTION, ImgZ_Image_Compress::defaults(), '', false );
	}
} );

register_deactivation_hook( __FILE__, static function () {
	wp_clear_scheduled_hook( IMGZ_IC_CRON_HOOK );
	delete_transient( IMGZ_IC_STATS_CACHE_KEY );
} );

ImgZ_Image_Compress::init();

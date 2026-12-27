<?php
/**
 * Plugin Name:       ImgZ Image Compress
 * Plugin URI:        https://github.com/imgz06/imgz-image-compress
 * Description:       Lightweight, visually lossless local image compression for WordPress (JPEG, PNG & WebP) with optional ImgZ.io account sync, live quota & credit tracking.
 * Version:           1.1.3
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

define( 'IMGZ_IC_VERSION', '1.1.3' );
define( 'IMGZ_IC_DIR', plugin_dir_path( __FILE__ ) );
define( 'IMGZ_IC_URL', plugin_dir_url( __FILE__ ) );
define( 'IMGZ_IC_API_BASE', 'https://imgz.io' );
define( 'IMGZ_IC_OPTION', 'imgz_ic_settings' );
define( 'IMGZ_IC_CACHE_KEY', 'imgz_ic_account_cache' );
define( 'IMGZ_IC_META_STATUS', '_imgz_ic_status' );
define( 'IMGZ_IC_META_DATA', '_imgz_ic_data' );
define( 'IMGZ_IC_CRON_HOOK', 'imgz_ic_compress_single' );
define( 'IMGZ_IC_PAGE_SLUG', 'imgz-image-compress' );
define( 'IMGZ_IC_SETTINGS_SLUG', 'imgz-image-compress-settings' );
define( 'IMGZ_IC_NONCE', 'imgz_ic_nonce' );

final class ImgZ_Image_Compress {

	public static function init() {
		add_action( IMGZ_IC_CRON_HOOK, array( __CLASS__, 'cron_compress_one' ), 10, 1 );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_generate_metadata' ), 20, 2 );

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
			add_action( 'wp_ajax_imgz_ic_mark', array( __CLASS__, 'ajax_mark' ) );
			add_action( 'wp_ajax_imgz_ic_next_ids', array( __CLASS__, 'ajax_next_ids' ) );
			add_action( 'wp_ajax_imgz_ic_stats', array( __CLASS__, 'ajax_stats' ) );
			add_action( 'wp_ajax_imgz_ic_save', array( __CLASS__, 'ajax_save_settings' ) );
			add_action( 'wp_ajax_imgz_ic_connect', array( __CLASS__, 'ajax_connect' ) );
			add_action( 'wp_ajax_imgz_ic_disconnect', array( __CLASS__, 'ajax_disconnect' ) );
			add_action( 'wp_ajax_imgz_ic_refresh_account', array( __CLASS__, 'ajax_refresh_account' ) );
		}
	}

	public static function defaults() {
		return array(
			'auto_compress_mode' => 'background', // background | upload | manual
			'compression_preset' => 'balanced',   // lossless | balanced | aggressive
			'strip_exif'         => 1,
			'keep_icc'           => 1,
			'api_key'            => '',
			'connected_user'     => '',
			'connected_plan'     => '',
		);
	}

	public static function get_settings() {
		$saved = get_option( IMGZ_IC_OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function is_connected() {
		return '' !== trim( (string) self::get_settings()['api_key'] );
	}

	public static function preset_profile( $preset = '' ) {
		if ( '' === $preset ) {
			$s      = self::get_settings();
			$preset = (string) $s['compression_preset'];
		}
		if ( 'lossless' === $preset ) {
			return array( 'jpg_q' => 95, 'webp_q' => 95, 'label' => __( 'Lossless (Q=95 · Sharpest)', 'imgz-image-compress' ) );
		}
		if ( 'aggressive' === $preset ) {
			return array( 'jpg_q' => 78, 'webp_q' => 78, 'label' => __( 'Compact (Q=78 · Smallest)', 'imgz-image-compress' ) );
		}
		return array( 'jpg_q' => 88, 'webp_q' => 88, 'label' => __( 'Smart Balanced (Q=88 · Recommended)', 'imgz-image-compress' ) );
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_PAGE_SLUG ) ) . '">' . esc_html__( 'Overview & Bulk', 'imgz-image-compress' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ) . '">' . esc_html__( 'Settings & Account', 'imgz-image-compress' ) . '</a>'
		);
		return $links;
	}

	public static function icon_url() {
		$path = IMGZ_IC_DIR . 'assets/images/imgz-icon.png';
		$ver  = file_exists( $path ) ? (int) @filemtime( $path ) : IMGZ_IC_VERSION;
		return IMGZ_IC_URL . 'assets/images/imgz-icon.png?v=' . $ver;
	}

	public static function render_menu_icon_css() {
		echo '<style>#adminmenu .toplevel_page_' . esc_attr( IMGZ_IC_PAGE_SLUG ) . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1;border-radius:0;object-fit:contain;}</style>' . "\n";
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
			__( 'Settings & Account', 'imgz-image-compress' ),
			__( 'Settings & Account', 'imgz-image-compress' ),
			'manage_options',
			IMGZ_IC_SETTINGS_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Fetch live account quota & API credit balance from https://imgz.io/api/v2/me.
	 *
	 * @param bool   $force_refresh Bypass 5-minute transient cache.
	 * @param string $override_key  Optional key to test before saving.
	 * @return array<string,mixed>
	 */
	public static function fetch_account( $force_refresh = false, $override_key = '' ) {
		$s   = self::get_settings();
		$key = '' !== $override_key ? trim( $override_key ) : trim( (string) $s['api_key'] );
		if ( '' === $key ) {
			return array( 'connected' => false, 'ok' => false );
		}
		if ( ! $force_refresh && '' === $override_key ) {
			$cached = get_transient( IMGZ_IC_CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$resp = wp_remote_get(
			IMGZ_IC_API_BASE . '/api/v2/me',
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept'        => 'application/json',
					'X-API-Key'     => $key,
					'X-ImgZ-Client' => 'wp-image-compress',
					'X-ImgZ-Site'   => home_url(),
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array( 'connected' => true, 'ok' => false, 'error' => $resp->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( 200 !== $code || ! is_array( $body ) || empty( $body['ok'] ) ) {
			$msg = is_array( $body ) ? (string) ( $body['detail'] ?? $body['title'] ?? ( 'HTTP ' . $code ) ) : ( 'HTTP ' . $code );
			return array( 'connected' => ( '' === $override_key ), 'ok' => false, 'error' => $msg );
		}

		$u   = is_array( $body['user'] ?? null ) ? $body['user'] : array();
		$q   = is_array( $body['quota'] ?? null ) ? $body['quota'] : array();
		$lim = max( 1, (int) ( $q['api_monthly_limit'] ?? 200 ) );
		$rem = max( 0, (int) ( $q['api_remaining'] ?? $lim ) );
		$ext = max( 0, (int) ( $q['api_credits_balance'] ?? 0 ) );
		$pl  = strtolower( (string) ( $u['plan'] ?? 'free' ) );

		$out = array(
			'connected'   => true,
			'ok'          => true,
			'username'    => (string) ( $u['username'] ?? '' ),
			'email'       => (string) ( $u['email'] ?? '' ),
			'plan'        => 'pro' === $pl ? 'Pro' : 'Free',
			'is_pro'      => 'pro' === $pl,
			'limit'       => $lim,
			'used'        => max( 0, (int) ( $q['api_used'] ?? 0 ) ),
			'monthly_rem' => $rem,
			'extra'       => $ext,
			'left'        => $rem + $ext,
		);
		if ( '' === $override_key ) {
			set_transient( IMGZ_IC_CACHE_KEY, $out, 300 );
		}
		return $out;
	}

	/**
	 * Push local compression totals to ImgZ Studio (/api/v2/wp-sites/stats), throttled 1x/30s.
	 */
	public static function maybe_sync_stats( $force = false ) {
		if ( ! self::is_connected() ) {
			return;
		}
		if ( ! $force && false !== get_transient( 'imgz_ic_sync_lock' ) ) {
			return;
		}
		set_transient( 'imgz_ic_sync_lock', 1, 30 );
		$st  = self::get_stats();
		$key = trim( (string) self::get_settings()['api_key'] );
		wp_remote_post(
			IMGZ_IC_API_BASE . '/api/v2/wp-sites/stats',
			array(
				'timeout'  => 8,
				'blocking' => false,
				'headers'  => array(
					'Content-Type'  => 'application/json',
					'X-API-Key'     => $key,
					'X-ImgZ-Client' => 'wp-image-compress',
					'X-ImgZ-Site'   => home_url(),
				),
				'body'     => wp_json_encode(
					array(
						'site_url'               => home_url(),
						'plugin_version'         => IMGZ_IC_VERSION,
						'compressed_count'       => (int) $st['done'],
						'compressed_saved_bytes' => (int) $st['saved_bytes'],
					)
				),
			)
		);
	}

	public static function is_compressible( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		$mime = strtolower( (string) get_post_mime_type( $attachment_id ) );
		return in_array( $mime, array( 'image/jpeg', 'image/pjpeg', 'image/png', 'image/webp' ), true );
	}

	public static function get_size_files( $attachment_id, $meta = null ) {
		$files = array();
		$main  = (string) get_attached_file( $attachment_id );
		if ( '' !== $main && file_exists( $main ) ) {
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
				$p = $dir . wp_basename( (string) $info['file'] );
				if ( file_exists( $p ) && ! in_array( $p, $files, true ) ) {
					$files[ (string) $size_key ] = $p;
				}
			}
		}
		return $files;
	}

	public static function on_generate_metadata( $metadata, $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || ! self::is_compressible( $attachment_id ) ) {
			return $metadata;
		}
		$mode = (string) self::get_settings()['auto_compress_mode'];
		if ( 'manual' === $mode ) {
			return $metadata;
		}
		if ( 'upload' === $mode ) {
			self::compress_attachment( $attachment_id, $metadata );
			return $metadata;
		}
		if ( ! wp_next_scheduled( IMGZ_IC_CRON_HOOK, array( $attachment_id ) ) ) {
			wp_schedule_single_event( time() + 5, IMGZ_IC_CRON_HOOK, array( $attachment_id ) );
		}
		return $metadata;
	}

	public static function cron_compress_one( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id > 0 && self::is_compressible( $attachment_id ) ) {
			self::compress_attachment( $attachment_id );
		}
	}

	public static function compress_file( $path, $size_name = 'full', $preset = '' ) {
		$orig = file_exists( $path ) ? (int) @filesize( $path ) : 0;
		if ( $orig <= 0 || ! is_writable( $path ) ) {
			return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => false );
		}

		$s        = self::get_settings();
		$preset   = '' !== $preset ? $preset : (string) $s['compression_preset'];
		$prof     = self::preset_profile( $preset );
		$ext      = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		$keep_icc = ! empty( $s['keep_icc'] );
		$strip    = ! empty( $s['strip_exif'] );
		$tmp      = $path . '.imgzictmp.' . wp_rand( 1000, 9999 ) . '.' . $ext;
		$wrote    = false;

		if ( class_exists( 'Imagick' ) ) {
			try {
				$im  = new Imagick( $path );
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

				if ( 'jpg' === $ext || 'jpeg' === $ext ) {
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
			if ( ( 'jpg' === $ext || 'jpeg' === $ext ) && function_exists( 'imagecreatefromjpeg' ) ) {
				$gd = @imagecreatefromjpeg( $path );
				if ( $gd ) {
					@imageinterlace( $gd, true );
					$wrote = @imagejpeg( $gd, $tmp, $prof['jpg_q'] );
					@imagedestroy( $gd );
				}
			} elseif ( 'png' === $ext && function_exists( 'imagecreatefrompng' ) ) {
				$gd = @imagecreatefrompng( $path );
				if ( $gd ) {
					@imagealphablending( $gd, false );
					@imagesavealpha( $gd, true );
					$wrote = @imagepng( $gd, $tmp, 9 );
					@imagedestroy( $gd );
				}
			} elseif ( 'webp' === $ext && function_exists( 'imagecreatefromwebp' ) && function_exists( 'imagewebp' ) ) {
				$gd = @imagecreatefromwebp( $path );
				if ( $gd ) {
					@imagealphablending( $gd, false );
					@imagesavealpha( $gd, true );
					$wrote = @imagewebp( $gd, $tmp, $prof['webp_q'] );
					@imagedestroy( $gd );
				}
			}
		}

		if ( $wrote && file_exists( $tmp ) ) {
			$new_size = (int) @filesize( $tmp );
			if ( $new_size > 0 && $new_size <= (int) floor( $orig * 0.97 ) ) {
				if ( @rename( $tmp, $path ) ) {
					clearstatcache( true, $path );
					return array( 'size' => $size_name, 'before' => $orig, 'after' => $new_size, 'saved' => $orig - $new_size, 'ok' => true );
				}
			}
			@wp_delete_file( $tmp );
		}

		return array( 'size' => $size_name, 'before' => $orig, 'after' => $orig, 'saved' => 0, 'ok' => true );
	}

	public static function compress_attachment( $attachment_id, $meta = null, $force = false ) {
		$attachment_id = absint( $attachment_id );
		if ( ! self::is_compressible( $attachment_id ) ) {
			return array( 'ok' => false, 'error' => __( 'Unsupported file type.', 'imgz-image-compress' ) );
		}
		if ( ! $force && 'compressed' === get_post_meta( $attachment_id, IMGZ_IC_META_STATUS, true ) ) {
			return array( 'ok' => true, 'data' => self::get_meta_data( $attachment_id ) );
		}

		$files        = self::get_size_files( $attachment_id, $meta );
		$preset       = (string) self::get_settings()['compression_preset'];
		$total_before = 0;
		$total_after  = 0;
		$details      = array();

		foreach ( $files as $sname => $fpath ) {
			$res           = self::compress_file( $fpath, $sname, $preset );
			$total_before += (int) $res['before'];
			$total_after  += (int) $res['after'];
			$details[]     = $res;
		}

		$saved = max( 0, $total_before - $total_after );
		$pct   = $total_before > 0 ? round( ( $saved / $total_before ) * 100, 1 ) : 0.0;
		$data  = array(
			'status'        => 'compressed',
			'preset'        => $preset,
			'sizes_count'   => count( $files ),
			'before'        => $total_before,
			'after'         => $total_after,
			'saved'         => $saved,
			'pct'           => $pct,
			'details'       => $details,
			'compressed_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		update_post_meta( $attachment_id, IMGZ_IC_META_STATUS, 'compressed' );
		update_post_meta( $attachment_id, IMGZ_IC_META_DATA, wp_json_encode( $data ) );
		self::maybe_sync_stats();

		return array( 'ok' => true, 'data' => $data );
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

	public static function get_stats() {
		global $wpdb;
		$mimes       = "'image/jpeg','image/pjpeg','image/png','image/webp'";
		$all_ids     = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ({$mimes}) ORDER BY ID DESC" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		$total       = 0;
		$done        = 0;
		$saved_bytes = 0;
		$recent      = array();

		foreach ( (array) $all_ids as $aid ) {
			$aid   = (int) $aid;
			$files = self::get_size_files( $aid );
			if ( empty( $files ) ) {
				continue;
			}
			$total++;
			$status = (string) get_post_meta( $aid, IMGZ_IC_META_STATUS, true );
			if ( '' !== $status ) {
				$done++;
				$d = self::get_meta_data( $aid );
				if ( ! empty( $d ) ) {
					$saved_bytes += (int) ( $d['saved'] ?? 0 );
					if ( count( $recent ) < 8 && 'compressed' === $status ) {
						$file     = (string) get_attached_file( $aid );
						$recent[] = array(
							'id'    => $aid,
							'title' => (string) ( get_the_title( $aid ) ?: wp_basename( $file ) ),
							'file'  => wp_basename( $file ),
							'sizes' => (int) ( $d['sizes_count'] ?? 1 ),
							'after' => size_format( (int) ( $d['after'] ?? 0 ), 1 ),
							'pct'   => (float) ( $d['pct'] ?? 0 ),
							'ts'    => (string) ( $d['compressed_at'] ?? '' ),
						);
					}
				}
			}
		}

		usort(
			$recent,
			static function ( $a, $b ) {
				return strcmp( (string) $b['ts'], (string) $a['ts'] );
			}
		);

		$pending = max( 0, $total - $done );
		$pct     = $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 100;

		return array(
			'total'       => $total,
			'done'        => $done,
			'pending'     => $pending,
			'pct'         => $pct,
			'saved_bytes' => $saved_bytes,
			'saved_fmt'   => size_format( max( 0, $saved_bytes ), 1 ),
			'recent'      => $recent,
		);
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
		$acc      = self::fetch_account();
		$all_done = ( 0 === $st['pending'] );
		?>
		<div class="imgz-ic-w">
			<div class="imgz-ic-w-top">
				<div>
					<span class="imgz-ic-pill <?php echo $all_done ? '' : 'is-pending'; ?>">
						<?php echo $all_done ? esc_html__( 'All done', 'imgz-image-compress' ) : esc_html( sprintf( __( '%d pending', 'imgz-image-compress' ), $st['pending'] ) ); ?>
					</span>
					<div class="imgz-ic-pct"><?php echo esc_html( (string) $st['pct'] ); ?>%</div>
					<div class="imgz-ic-sub"><?php esc_html_e( 'of your images are compressed', 'imgz-image-compress' ); ?></div>
				</div>
				<img src="<?php echo esc_url( self::icon_url() ); ?>" alt="ImgZ" style="width:44px;height:44px;border-radius:10px;display:block;flex:0 0 auto;">
			</div>
			<div class="imgz-ic-track"><div class="imgz-ic-fill" style="width:<?php echo esc_attr( (string) $st['pct'] ); ?>%;"></div></div>
			<div class="imgz-ic-w-stats">
				<span><i class="imgz-ic-dot"></i><strong><?php echo esc_html( number_format_i18n( $st['done'] ) ); ?></strong> <?php esc_html_e( 'compressed', 'imgz-image-compress' ); ?></span>
				<span><strong><?php echo esc_html( $st['saved_fmt'] ); ?></strong> <?php esc_html_e( 'saved', 'imgz-image-compress' ); ?></span>
			</div>
			<div class="imgz-ic-w-foot">
				<div style="display:flex;gap:12px;">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_PAGE_SLUG ) ); ?>"><strong><?php esc_html_e( 'Overview & Bulk', 'imgz-image-compress' ); ?></strong></a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ); ?>"><?php esc_html_e( 'Settings & Account', 'imgz-image-compress' ); ?></a>
				</div>
				<span style="color:#64748b;font-weight:600;">
					<?php
					if ( ! empty( $acc['ok'] ) ) {
						echo esc_html( sprintf( __( '%1$s of %2$s credits left', 'imgz-image-compress' ), number_format_i18n( (int) $acc['left'] ), number_format_i18n( (int) $acc['limit'] ) ) );
					} else {
						esc_html_e( 'Local Unlimited', 'imgz-image-compress' );
					}
					?>
				</span>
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
		$status = (string) get_post_meta( $attachment_id, IMGZ_IC_META_STATUS, true );
		$data   = self::get_meta_data( $attachment_id );
		$count  = count( $files );

		echo '<div class="imgz-ic-cell" data-id="' . esc_attr( (string) $attachment_id ) . '">';
		if ( 'compressed' === $status && ! empty( $data ) ) {
			$pct   = (float) ( $data['pct'] ?? 0 );
			$saved = size_format( (int) ( $data['saved'] ?? 0 ), 1 );
			echo '<div><strong>' . esc_html( sprintf( _n( '%d size compressed', '%d sizes compressed', (int) ( $data['sizes_count'] ?? 1 ), 'imgz-image-compress' ), (int) ( $data['sizes_count'] ?? 1 ) ) ) . '</strong></div>';
			echo '<div style="color:#059669;font-weight:600;">' . ( $pct > 0 ? esc_html( $pct . '% smaller (' . $saved . ' saved)' ) : esc_html__( 'Already optimal', 'imgz-image-compress' ) ) . '</div>';
			echo '<div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-det-btn">' . esc_html__( 'Details', 'imgz-image-compress' ) . '</a> · <a href="#" class="imgz-ic-run" data-force="1">' . esc_html__( 'Re-compress', 'imgz-image-compress' ) . '</a></div>';
			if ( ! empty( $data['details'] ) && is_array( $data['details'] ) ) {
				echo '<div class="imgz-ic-det" style="display:none;">';
				foreach ( $data['details'] as $row ) {
					echo '<div><code>' . esc_html( (string) $row['size'] ) . '</code>: ' . esc_html( size_format( (int) $row['before'], 1 ) ) . ' → <strong>' . esc_html( size_format( (int) $row['after'], 1 ) ) . '</strong></div>';
				}
				echo '</div>';
			}
		} elseif ( 'marked_skipped' === $status ) {
			echo '<div style="color:#64748b;">' . esc_html__( 'Marked as compressed', 'imgz-image-compress' ) . '</div>';
			echo '<div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-unmark">' . esc_html__( 'Undo', 'imgz-image-compress' ) . '</a></div>';
		} else {
			echo '<div>' . esc_html( sprintf( _n( '%d size to be compressed', '%d sizes to be compressed', $count, 'imgz-image-compress' ), $count ) ) . '</div>';
			echo '<div style="margin-top:5px;display:flex;gap:4px;flex-wrap:wrap;">';
			echo '<button type="button" class="button button-primary button-small imgz-ic-run">' . esc_html__( 'Compress', 'imgz-image-compress' ) . '</button>';
			echo '<button type="button" class="button button-small imgz-ic-mark">' . esc_html__( 'Mark as Compressed', 'imgz-image-compress' ) . '</button>';
			echo '</div>';
		}
		echo '</div>';
	}

	public static function register_bulk_action( $actions ) {
		$actions['imgz_ic_bulk'] = __( 'Compress with ImgZ', 'imgz-image-compress' );
		return $actions;
	}

	public static function handle_bulk_action( $redirect_url, $doaction, $post_ids ) {
		if ( 'imgz_ic_bulk' !== $doaction ) {
			return $redirect_url;
		}
		$done = 0;
		foreach ( $post_ids as $pid ) {
			$res = self::compress_attachment( (int) $pid );
			if ( ! empty( $res['ok'] ) ) {
				$done++;
			}
		}
		return add_query_arg( 'imgz_ic_done', $done, $redirect_url );
	}

	/**
	 * Shared Account & Quota Sidebar Card.
	 */
	private static function render_sidebar_cards( $st, $acc ) {
		$c_pct = ! empty( $acc['ok'] ) ? min( 100, (int) round( ( (int) $acc['left'] / max( 1, (int) $acc['limit'] ) ) * 100 ) ) : 100;
		?>
		<aside>
			<div class="imgz-ic-card">
				<div class="imgz-ic-row" style="margin-bottom:8px;">
					<h3 style="margin:0;"><?php esc_html_e( 'ImgZ Account', 'imgz-image-compress' ); ?></h3>
					<?php if ( ! empty( $acc['ok'] ) ) : ?>
						<button type="button" class="button button-small" id="imgzIcRefreshAcc"><?php esc_html_e( 'Refresh', 'imgz-image-compress' ); ?></button>
					<?php endif; ?>
				</div>
				<?php if ( ! empty( $acc['ok'] ) ) : ?>
					<div class="imgz-ic-kv"><span><?php esc_html_e( 'Account', 'imgz-image-compress' ); ?></span><strong><?php echo esc_html( $acc['email'] ?: ( '@' . $acc['username'] ) ); ?></strong></div>
					<div class="imgz-ic-kv"><span><?php esc_html_e( 'Plan', 'imgz-image-compress' ); ?></span><strong><?php echo esc_html( $acc['plan'] ); ?></strong></div>
					<div style="margin:10px 0 4px;display:flex;align-items:baseline;gap:6px;">
						<strong style="font-size:28px;font-weight:800;color:#0f172a;"><?php echo esc_html( number_format_i18n( (int) $acc['left'] ) ); ?></strong>
						<span style="font-size:12.5px;color:#64748b;"><?php esc_html_e( 'cloud credits left', 'imgz-image-compress' ); ?></span>
					</div>
					<div class="imgz-ic-track"><div class="imgz-ic-fill" style="width:<?php echo esc_attr( (string) $c_pct ); ?>%;"></div></div>
					<div style="font-size:12px;color:#475569;margin-bottom:10px;">
						<i class="imgz-ic-dot"></i>
						<?php echo esc_html( number_format_i18n( (int) $acc['monthly_rem'] ) . ' monthly' . ( (int) $acc['extra'] > 0 ? ( ' + ' . number_format_i18n( (int) $acc['extra'] ) . ' extra' ) : '' ) ); ?>
					</div>
					<a href="https://imgz.io/en/studio/api" target="_blank" rel="noopener noreferrer" style="font-weight:700;text-decoration:none;font-size:13px;"><?php esc_html_e( 'ImgZ Studio Dashboard ↗', 'imgz-image-compress' ); ?></a>
				<?php else : ?>
					<div style="margin:6px 0 10px;">
						<strong style="font-size:26px;font-weight:800;color:#0f172a;">∞</strong>
						<span style="font-size:13px;color:#64748b;margin-left:4px;"><?php esc_html_e( 'local compressions (Free)', 'imgz-image-compress' ); ?></span>
					</div>
					<p style="font-size:12.5px;color:#475569;margin:0 0 10px;"><?php esc_html_e( 'Connect your free ImgZ.io account to track cloud quota, extra credits & sync stats to Studio.', 'imgz-image-compress' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ); ?>" class="button button-primary button-small"><?php esc_html_e( 'Connect ImgZ Account →', 'imgz-image-compress' ); ?></a>
				<?php endif; ?>
			</div>

			<div class="imgz-ic-card">
				<h3><?php esc_html_e( 'Get more credits', 'imgz-image-compress' ); ?></h3>
				<div style="margin-bottom:12px;padding-bottom:12px;border-bottom:1px solid #f1f5f9;">
					<strong style="display:block;font-size:13.5px;"><?php esc_html_e( 'Credit bundle', 'imgz-image-compress' ); ?></strong>
					<p style="font-size:12.5px;color:#64748b;margin:2px 0 5px;"><?php esc_html_e( 'Pay-as-you-go packs from $9 / 10,000 uploads. Never expire.', 'imgz-image-compress' ); ?></p>
					<a href="https://imgz.io/en/studio/api" target="_blank" rel="noopener noreferrer" style="font-weight:700;text-decoration:none;font-size:12.5px;"><?php esc_html_e( 'Buy a credit bundle ↗', 'imgz-image-compress' ); ?></a>
				</div>
				<div>
					<strong style="display:block;font-size:13.5px;"><?php esc_html_e( 'ImgZ Pro ($39/yr)', 'imgz-image-compress' ); ?></strong>
					<p style="font-size:12.5px;color:#64748b;margin:2px 0 5px;"><?php esc_html_e( '10,000 uploads/mo · 5 WP sites · 50 GB Cloud CDN · Custom Domains.', 'imgz-image-compress' ); ?></p>
					<a href="https://imgz.io/en/pro" target="_blank" rel="noopener noreferrer" style="font-weight:700;text-decoration:none;font-size:12.5px;"><?php esc_html_e( 'Upgrade to Pro ↗', 'imgz-image-compress' ); ?></a>
				</div>
			</div>

			<div class="imgz-ic-card">
				<h3><?php esc_html_e( 'Statistics', 'imgz-image-compress' ); ?></h3>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Encoder', 'imgz-image-compress' ); ?></span><strong><?php echo esc_html( self::encoder_label() ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Images in library', 'imgz-image-compress' ); ?></span><strong id="imgzIcStatTot"><?php echo esc_html( number_format_i18n( $st['total'] ) ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Optimized', 'imgz-image-compress' ); ?></span><strong id="imgzIcStatDone"><?php echo esc_html( number_format_i18n( $st['done'] ) ); ?></strong></div>
				<div class="imgz-ic-kv"><span><?php esc_html_e( 'Space saved', 'imgz-image-compress' ); ?></span><strong id="imgzIcStatSaved" style="color:#059669;"><?php echo esc_html( $st['saved_fmt'] ); ?></strong></div>
			</div>
		</aside>
		<?php
	}

	/**
	 * Shared header nav tabs between Bulk Optimizer & Settings.
	 */
	private static function render_header( $active ) {
		?>
		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:6px;">
			<h1 class="imgz-ic-title"><img src="<?php echo esc_url( self::icon_url() ); ?>" alt="ImgZ" style="width:28px;height:28px;border-radius:7px;display:inline-block;"> <?php esc_html_e( 'ImgZ Image Compress', 'imgz-image-compress' ); ?> <span class="imgz-ic-ver">v<?php echo esc_html( IMGZ_IC_VERSION ); ?></span></h1>
			<div style="display:flex;gap:8px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_PAGE_SLUG ) ); ?>" class="button <?php echo 'bulk' === $active ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Overview & Bulk', 'imgz-image-compress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IMGZ_IC_SETTINGS_SLUG ) ); ?>" class="button <?php echo 'settings' === $active ? 'button-primary' : ''; ?>"><?php esc_html_e( 'Settings & Account', 'imgz-image-compress' ); ?></a>
			</div>
		</div>
		<?php
	}

	public static function render_bulk_page() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'imgz-image-compress' ) );
		}
		$st       = self::get_stats();
		$acc      = self::fetch_account();
		$prof     = self::preset_profile();
		$all_done = ( 0 === $st['pending'] );
		?>
		<div class="wrap imgz-ic-wrap">
			<?php self::render_header( 'bulk' ); ?>
			<p class="imgz-ic-lead"><?php echo esc_html( sprintf( __( 'Visually lossless local compression for JPEG, PNG & WebP (%s). Runs directly on your server.', 'imgz-image-compress' ), $prof['label'] ) ); ?></p>

			<div class="imgz-ic-grid">
				<div>
					<div class="imgz-ic-card imgz-ic-hero">
						<span class="imgz-ic-pill <?php echo $all_done ? '' : 'is-pending'; ?>" id="imgzIcBadge">
							<?php echo $all_done ? esc_html__( 'All done', 'imgz-image-compress' ) : esc_html__( 'Ready to optimize', 'imgz-image-compress' ); ?>
						</span>
						<h2 id="imgzIcHead">
							<?php
							echo $all_done
								? esc_html( sprintf( __( 'All %s images are compressed', 'imgz-image-compress' ), number_format_i18n( $st['total'] ) ) )
								: esc_html( sprintf( __( '%s images ready to compress', 'imgz-image-compress' ), number_format_i18n( $st['pending'] ) ) );
							?>
						</h2>
						<p id="imgzIcSub" style="color:#64748b;margin:0 0 16px;font-size:14px;"><?php echo esc_html( sprintf( __( 'Your library is %s smaller.', 'imgz-image-compress' ), $st['saved_fmt'] ) ); ?></p>
						<button type="button" id="imgzIcStart" class="button button-primary button-hero" <?php echo $all_done ? 'style="display:none;"' : ''; ?>>
							<?php esc_html_e( 'Compress All Images', 'imgz-image-compress' ); ?>
						</button>
					</div>

					<div class="imgz-ic-card">
						<div class="imgz-ic-row">
							<strong><?php esc_html_e( 'Media Library', 'imgz-image-compress' ); ?></strong>
							<span id="imgzIcPctLbl"><?php echo esc_html( $st['pct'] . '% compressed' ); ?></span>
						</div>
						<div class="imgz-ic-track lg"><div class="imgz-ic-fill" id="imgzIcBar" style="width:<?php echo esc_attr( (string) $st['pct'] ); ?>%;"></div></div>
						<div class="imgz-ic-row" style="font-size:12.5px;color:#475569;">
							<span><i class="imgz-ic-dot"></i><span id="imgzIcDoneLbl"><?php echo esc_html( $st['done'] . ' of ' . $st['total'] . ' compressed' ); ?></span></span>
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
										<div><strong><?php echo esc_html( $it['after'] ); ?></strong><?php echo $it['pct'] > 0 ? ', <span style="color:#059669;font-weight:700;">' . esc_html( $it['pct'] . '% smaller' ) . '</span>' : ''; ?></div>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<?php self::render_sidebar_cards( $st, $acc ); ?>
			</div>
		</div>
		<?php
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'imgz-image-compress' ) );
		}
		$st  = self::get_stats();
		$s   = self::get_settings();
		$acc = self::fetch_account();
		?>
		<div class="wrap imgz-ic-wrap">
			<?php self::render_header( 'settings' ); ?>
			<p class="imgz-ic-lead"><?php esc_html_e( 'Configure automatic compression rules, quality presets, and optionally connect your ImgZ.io account to track cloud quotas & credits.', 'imgz-image-compress' ); ?></p>

			<div class="imgz-ic-grid">
				<div>
					<div class="imgz-ic-card">
						<h3><?php esc_html_e( 'ImgZ.io Account Connection (Optional)', 'imgz-image-compress' ); ?></h3>
						<?php if ( self::is_connected() ) : ?>
							<div style="padding:12px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
								<div>
									<strong style="color:#15803d;">✓ <?php esc_html_e( 'Connected', 'imgz-image-compress' ); ?></strong>
									<div style="font-size:12.5px;color:#334155;">
										<?php echo esc_html( ( $acc['email'] ?? $s['connected_user'] ?? '' ) . ( ! empty( $acc['plan'] ) ? ( ' · ' . $acc['plan'] ) : '' ) ); ?>
									</div>
								</div>
								<div style="display:flex;gap:6px;">
									<button type="button" class="button" id="imgzIcRefreshAcc"><?php esc_html_e( 'Refresh & Sync Stats', 'imgz-image-compress' ); ?></button>
									<button type="button" class="button" id="imgzIcDisconnect" style="color:#dc2626;"><?php esc_html_e( 'Disconnect', 'imgz-image-compress' ); ?></button>
								</div>
							</div>
						<?php else : ?>
							<p style="font-size:13px;color:#475569;margin:0 0 10px;">
								<?php esc_html_e( 'Paste your personal ImgZ API key (starts with imgz_) to view live monthly quota, non-expiring credits, and sync compression totals to Studio.', 'imgz-image-compress' ); ?>
								<a href="https://imgz.io/en/studio/api" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get API Key →', 'imgz-image-compress' ); ?></a>
							</p>
							<form id="imgzIcConnectForm" style="display:flex;gap:8px;flex-wrap:wrap;">
								<input type="password" id="imgzIcApiKey" placeholder="imgz_..." style="flex:1;min-width:240px;" autocomplete="off" />
								<button type="submit" class="button button-primary" id="imgzIcConnectBtn"><?php esc_html_e( 'Connect Account', 'imgz-image-compress' ); ?></button>
							</form>
							<div id="imgzIcConnectMsg" style="margin-top:8px;font-size:12.5px;font-weight:600;"></div>
						<?php endif; ?>
					</div>

					<div class="imgz-ic-card">
						<h3><?php esc_html_e( 'Automatic compression', 'imgz-image-compress' ); ?></h3>
						<form id="imgzIcForm">
							<div style="display:flex;flex-direction:column;gap:10px;margin-bottom:14px;">
								<label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer;">
									<input type="radio" name="auto_compress_mode" value="background" <?php checked( 'background', $s['auto_compress_mode'] ); ?> style="margin-top:3px;" />
									<span><strong><?php esc_html_e( 'Compress new images in the background (Recommended)', 'imgz-image-compress' ); ?></strong><br><small style="color:#64748b;"><?php esc_html_e( 'Fastest uploads — queues compression via WP-Cron.', 'imgz-image-compress' ); ?></small></span>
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
							<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;padding-top:12px;border-top:1px solid #f1f5f9;">
								<div>
									<label style="display:block;font-weight:700;font-size:12.5px;margin-bottom:4px;"><?php esc_html_e( 'Quality preset', 'imgz-image-compress' ); ?></label>
									<select name="compression_preset" style="width:100%;">
										<option value="lossless" <?php selected( 'lossless', $s['compression_preset'] ); ?>><?php esc_html_e( 'Lossless (Q=95 · Sharpest)', 'imgz-image-compress' ); ?></option>
										<option value="balanced" <?php selected( 'balanced', $s['compression_preset'] ); ?>><?php esc_html_e( 'Smart Balanced (Q=88 · Recommended)', 'imgz-image-compress' ); ?></option>
										<option value="aggressive" <?php selected( 'aggressive', $s['compression_preset'] ); ?>><?php esc_html_e( 'Compact (Q=78 · Smallest)', 'imgz-image-compress' ); ?></option>
									</select>
								</div>
								<div style="display:flex;flex-direction:column;justify-content:center;gap:6px;font-size:12.5px;">
									<label><input type="checkbox" name="keep_icc" value="1" <?php checked( 1, (int) $s['keep_icc'] ); ?> /> <?php esc_html_e( 'Preserve ICC color profile', 'imgz-image-compress' ); ?></label>
									<label><input type="checkbox" name="strip_exif" value="1" <?php checked( 1, (int) $s['strip_exif'] ); ?> /> <?php esc_html_e( 'Strip EXIF & GPS bloat', 'imgz-image-compress' ); ?></label>
								</div>
							</div>
							<div style="margin-top:14px;display:flex;align-items:center;gap:10px;">
								<button type="submit" class="button button-primary" id="imgzIcSave"><?php esc_html_e( 'Save Settings', 'imgz-image-compress' ); ?></button>
								<span id="imgzIcSaveMsg" style="font-size:12.5px;color:#059669;font-weight:700;"></span>
							</div>
						</form>
					</div>
				</div>

				<?php self::render_sidebar_cards( $st, $acc ); ?>
			</div>
		</div>
		<?php
	}

	public static function ajax_connect() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
		}
		$key = trim( sanitize_text_field( (string) ( $_POST['api_key'] ?? '' ) ) );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your ImgZ API key.', 'imgz-image-compress' ) ) );
		}
		$check = self::fetch_account( true, $key );
		if ( empty( $check['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) ( $check['error'] ?? __( 'Invalid API key.', 'imgz-image-compress' ) ) ) );
		}
		$s                   = self::get_settings();
		$s['api_key']        = $key;
		$s['connected_user'] = (string) ( $check['email'] ?: $check['username'] );
		$s['connected_plan'] = (string) $check['plan'];
		update_option( IMGZ_IC_OPTION, $s, false );
		set_transient( IMGZ_IC_CACHE_KEY, $check, 300 );
		self::maybe_sync_stats( true );
		wp_send_json_success( $check );
	}

	public static function ajax_disconnect() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$s                   = self::get_settings();
		$s['api_key']        = '';
		$s['connected_user'] = '';
		$s['connected_plan'] = '';
		update_option( IMGZ_IC_OPTION, $s, false );
		delete_transient( IMGZ_IC_CACHE_KEY );
		wp_send_json_success();
	}

	public static function ajax_refresh_account() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		self::maybe_sync_stats( true );
		$acc = self::fetch_account( true );
		wp_send_json_success( $acc );
	}

	public static function ajax_compress_single() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$res = self::compress_attachment( absint( $_POST['id'] ?? 0 ), null, ! empty( $_POST['force'] ) );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => $res['error'] ?? 'Failed' ) );
		}
		$d = $res['data'];
		wp_send_json_success(
			array(
				'sizes'     => (int) ( $d['sizes_count'] ?? 1 ),
				'pct'       => (float) ( $d['pct'] ?? 0 ),
				'saved_fmt' => size_format( (int) ( $d['saved'] ?? 0 ), 1 ),
			)
		);
	}

	public static function ajax_mark() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$id   = absint( $_POST['id'] ?? 0 );
		$undo = ! empty( $_POST['undo'] );
		if ( $undo ) {
			delete_post_meta( $id, IMGZ_IC_META_STATUS );
			delete_post_meta( $id, IMGZ_IC_META_DATA );
		} else {
			update_post_meta( $id, IMGZ_IC_META_STATUS, 'marked_skipped' );
		}
		wp_send_json_success( array( 'count' => count( self::get_size_files( $id ) ) ) );
	}

	public static function ajax_next_ids() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		global $wpdb;
		$mimes = "'image/jpeg','image/pjpeg','image/png','image/webp'";
		$raw   = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '" . IMGZ_IC_META_STATUS . "'
			 WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
			   AND p.post_mime_type IN ({$mimes}) AND pm.meta_id IS NULL
			 ORDER BY p.ID DESC LIMIT 500"
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		$ids = array();
		foreach ( (array) $raw as $rid ) {
			$rid = (int) $rid;
			if ( ! empty( self::get_size_files( $rid ) ) ) {
				$ids[] = $rid;
				if ( count( $ids ) >= 200 ) {
					break;
				}
			}
		}
		wp_send_json_success( array( 'ids' => $ids ) );
	}

	public static function ajax_stats() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array(), 403 );
		}
		wp_send_json_success( self::get_stats() );
	}

	public static function ajax_save_settings() {
		check_ajax_referer( IMGZ_IC_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$prev   = self::get_settings();
		$mode   = sanitize_key( (string) ( $_POST['auto_compress_mode'] ?? 'background' ) );
		$preset = sanitize_key( (string) ( $_POST['compression_preset'] ?? 'balanced' ) );
		$clean  = array_merge(
			$prev,
			array(
				'auto_compress_mode' => in_array( $mode, array( 'background', 'upload', 'manual' ), true ) ? $mode : 'background',
				'compression_preset' => in_array( $preset, array( 'lossless', 'balanced', 'aggressive' ), true ) ? $preset : 'balanced',
				'keep_icc'           => ! empty( $_POST['keep_icc'] ) ? 1 : 0,
				'strip_exif'         => ! empty( $_POST['strip_exif'] ) ? 1 : 0,
			)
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
			. '.imgz-ic-badge-ico{width:52px;height:52px;border-radius:14px;background:#eff6ff;color:#2563eb;font-weight:800;display:flex;align-items:center;justify-content:center;font-size:12px;}'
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
  function post(d){
    var fd = new FormData();
    Object.keys(d).forEach(function(k){ fd.append(k, d[k]); });
    fd.append('nonce', cfg.nonce);
    return fetch(cfg.ajaxUrl, { method:'POST', credentials:'same-origin', body:fd }).then(function(r){ return r.json(); });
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
        if(!res || !res.success){ run.disabled = false; run.textContent = 'Retry'; return; }
        var d = res.data;
        cell.innerHTML = '<div><strong>' + d.sizes + ' sizes compressed</strong></div><div style="color:#059669;font-weight:600;">' + (d.pct > 0 ? (d.pct + '% smaller (' + d.saved_fmt + ' saved)') : 'Already optimal') + '</div>';
      }).catch(function(){ run.disabled = false; run.textContent = 'Retry'; });
      return;
    }
    var mk = ev.target.closest('.imgz-ic-mark, .imgz-ic-unmark');
    if(mk){
      ev.preventDefault();
      var c = mk.closest('.imgz-ic-cell'), undo = mk.classList.contains('imgz-ic-unmark');
      post({ action:'imgz_ic_mark', id:c.getAttribute('data-id'), undo:undo ? '1' : '' }).then(function(res){
        if(res && res.success){
          c.innerHTML = undo
            ? '<div>' + res.data.count + ' sizes to be compressed</div><div style="margin-top:5px;display:flex;gap:4px;"><button type="button" class="button button-primary button-small imgz-ic-run">Compress</button><button type="button" class="button button-small imgz-ic-mark">Mark as Compressed</button></div>'
            : '<div style="color:#64748b;">Marked as compressed</div><div style="font-size:12px;margin-top:3px;"><a href="#" class="imgz-ic-unmark">Undo</a></div>';
        }
      });
      return;
    }
    var ref = ev.target.closest('#imgzIcRefreshAcc');
    if(ref){
      ref.disabled = true; ref.textContent = 'Syncing...';
      post({ action:'imgz_ic_refresh_account' }).then(function(){ location.reload(); });
      return;
    }
    var dis = ev.target.closest('#imgzIcDisconnect');
    if(dis){
      if(!confirm('Disconnect ImgZ.io account from this site?')) return;
      dis.disabled = true;
      post({ action:'imgz_ic_disconnect' }).then(function(){ location.reload(); });
    }
  });
  var cForm = document.getElementById('imgzIcConnectForm');
  if(cForm){
    cForm.addEventListener('submit', function(ev){
      ev.preventDefault();
      var btn = document.getElementById('imgzIcConnectBtn'), msg = document.getElementById('imgzIcConnectMsg');
      var key = (document.getElementById('imgzIcApiKey')||{}).value||'';
      btn.disabled = true; msg.textContent = 'Connecting...'; msg.style.color = '#475569';
      post({ action:'imgz_ic_connect', api_key:key }).then(function(res){
        if(res && res.success){ msg.style.color = '#15803d'; msg.textContent = '✓ Connected! Reloading...'; setTimeout(function(){ location.reload(); }, 500); }
        else { btn.disabled = false; msg.style.color = '#dc2626'; msg.textContent = (res && res.data && res.data.message) ? res.data.message : 'Connection failed.'; }
      }).catch(function(){ btn.disabled = false; msg.style.color = '#dc2626'; msg.textContent = 'Network error.'; });
    });
  }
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
        strip_exif:form.querySelector('input[name="strip_exif"]').checked ? '1' : ''
      }).then(function(r){ btn.disabled = false; msg.textContent = (r && r.success) ? '✓ Saved' : 'Error'; setTimeout(function(){ msg.textContent = ''; }, 2400); });
    });
  }
  var startBtn = document.getElementById('imgzIcStart');
  if(!startBtn) return;
  var running = false, stop = false;
  function refresh(){
    return post({ action:'imgz_ic_stats' }).then(function(res){
      if(!res || !res.success) return;
      var s = res.data;
      document.getElementById('imgzIcBar').style.width = s.pct + '%';
      document.getElementById('imgzIcPctLbl').textContent = s.pct + '% compressed';
      document.getElementById('imgzIcDoneLbl').textContent = s.done + ' of ' + s.total + ' compressed';
      document.getElementById('imgzIcPendLbl').textContent = s.pending + ' to compress';
      document.getElementById('imgzIcStatTot').textContent = s.total;
      document.getElementById('imgzIcStatDone').textContent = s.done;
      document.getElementById('imgzIcStatSaved').textContent = s.saved_fmt;
      document.getElementById('imgzIcSub').textContent = 'Your library is ' + s.saved_fmt + ' smaller.';
      if(s.pending === 0){
        document.getElementById('imgzIcHead').textContent = 'All ' + s.total + ' images are compressed';
        var b = document.getElementById('imgzIcBadge'); b.textContent = 'All done'; b.classList.remove('is-pending');
        startBtn.style.display = 'none';
      }
      if(s.recent && s.recent.length){
        document.getElementById('imgzIcRecent').innerHTML = s.recent.map(function(it){
          return '<div class="imgz-ic-recent-row"><div><strong>' + it.title.replace(/</g,'&lt;') + '</strong><div style="font-size:12px;color:#64748b;">' + it.file.replace(/</g,'&lt;') + ' · ' + it.sizes + ' sizes</div></div><div><strong>' + it.after + '</strong>' + (it.pct > 0 ? ', <span style="color:#059669;font-weight:700;">' + it.pct + '% smaller</span>' : '') + '</div></div>';
        }).join('');
      }
    });
  }
  startBtn.addEventListener('click', function(){
    if(running){ stop = true; startBtn.disabled = true; return; }
    running = true; stop = false; startBtn.textContent = 'Stop';
    post({ action:'imgz_ic_next_ids' }).then(function(res){
      var ids = (res && res.success && res.data.ids) ? res.data.ids : [], i = 0;
      function step(){
        if(stop || i >= ids.length){ running = false; startBtn.disabled = false; startBtn.textContent = 'Compress All Images'; refresh(); return; }
        post({ action:'imgz_ic_single', id:ids[i++] }).then(function(){ refresh().then(step); }).catch(step);
      }
      step();
    });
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
} );

ImgZ_Image_Compress::init();

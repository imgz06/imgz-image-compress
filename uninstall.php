<?php
/**
 * Uninstall handler for ImgZ Image Compress.
 * Cleans up plugin options, transients, and scheduled hooks only.
 * Never deletes user Media Library images or original backups.
 *
 * @package ImgZ_Image_Compress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$imgz_ic_cleanup = static function () {
	delete_option( 'imgz_ic_settings' );
	delete_option( 'imgz_ic_last_sync_sig' );
	delete_transient( 'imgz_ic_account_cache' );
	delete_transient( 'imgz_ic_account_err' );
	delete_transient( 'imgz_ic_stats_cache' );
	delete_transient( 'imgz_ic_sync_lock' );
	wp_clear_scheduled_hook( 'imgz_ic_compress_single' );
};

if ( is_multisite() ) {
	$imgz_ic_sites = get_sites( array( 'fields' => 'ids', 'number' => 500 ) );
	foreach ( $imgz_ic_sites as $imgz_ic_blog_id ) {
		switch_to_blog( (int) $imgz_ic_blog_id );
		$imgz_ic_cleanup();
		restore_current_blog();
	}
} else {
	$imgz_ic_cleanup();
}

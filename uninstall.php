<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'gub_rows' );
delete_option( 'gub_meta' );
delete_option( 'gub_updated' );
delete_option( 'gub_pending' );
delete_option( 'gub_yt_done' );
delete_option( 'gub_spec_sources' );
delete_option( 'gub_yt_job' );
delete_option( 'gub_bg_key' );
wp_clear_scheduled_hook( 'gub_yt_worker' );

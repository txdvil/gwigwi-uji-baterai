<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'gub_rows' );
delete_option( 'gub_meta' );
delete_option( 'gub_updated' );
delete_option( 'gub_pending' );
delete_option( 'gub_yt_done' );
delete_option( 'gub_spec_sources' );

<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'gub_rows' );
delete_option( 'gub_meta' );
delete_option( 'gub_updated' );

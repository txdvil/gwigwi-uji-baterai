<?php
/**
 * Plugin Name:       GwiGwi Uji Baterai
 * Description:       Tabel data uji baterai (bisa diambil otomatis dari video YouTube GwiGwi) (screen-on-time) HP yang bisa diurutkan & difilter, lengkap dengan metodologi, temuan utama, schema Dataset, dan unduhan CSV. Pasang dengan shortcode [uji_baterai].
 * Version:           1.3.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            txdvil
 * License:           GPL-2.0-or-later
 * Text Domain:       gwigwi-uji-baterai
 */

defined( 'ABSPATH' ) || exit;

define( 'GUB_VERSION', '1.3.0' );
define( 'GUB_FILE', __FILE__ );
define( 'GUB_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/class-gub-data.php';
require_once __DIR__ . '/includes/class-gub-front.php';
require_once __DIR__ . '/includes/class-gub-youtube.php';
require_once __DIR__ . '/includes/class-gub-specs.php';
if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-gub-admin.php';
	GUB_Admin::init();
}
GUB_Front::init();
GUB_YouTube::init();
GUB_Specs::init();

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'gub_yt_worker' );
} );
